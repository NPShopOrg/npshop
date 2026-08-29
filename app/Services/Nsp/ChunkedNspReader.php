<?php

namespace App\Services\Nsp;

use Illuminate\Support\Facades\Http;

/**
 * Lê um NSP chunkado v3 como se fosse um arquivo contíguo, sem baixá-lo.
 *
 * Os chunks publicados (games/<TID>/<type>/NNNNNN.bin) são fatias sequenciais de
 * 64 MiB do NSP original. Um read(offset,len) vira um ou mais Range requests nos
 * chunks que cobrem esse intervalo. O V3InstallMapExtractor só precisa do header
 * PFS0, do meta NCA (~5 KB) e do .tik — poucos KB no total, independente do
 * tamanho do NSP. Isso permite reextrair o mapa de install de um título já
 * chunkado mesmo depois do NSP fonte ter sido deletado do B2.
 */
class ChunkedNspReader
{
    /** @var list<array{index:int,name:string,size:int,start:int}> */
    private array $chunks = [];
    private int $nspSize = 0;

    private function __construct(private string $baseUrl)
    {
    }

    /**
     * Monta o leitor a partir do manifest.json publicado. Devolve null se o
     * título não tem manifest v3 (não chunkado) ou se o manifest é inválido.
     */
    public static function fromPublishedManifest(string $baseUrl): ?self
    {
        $baseUrl = rtrim($baseUrl, '/');
        try {
            $resp = Http::timeout(15)->get("{$baseUrl}/manifest.json");
        } catch (\Throwable) {
            return null;
        }
        if (!$resp->successful()) {
            return null;
        }

        $m = $resp->json();
        if (!is_array($m) || !isset($m['chunks']) || !is_array($m['chunks']) || $m['chunks'] === []) {
            return null;
        }

        $reader = new self($baseUrl);
        $start = 0;
        foreach ($m['chunks'] as $c) {
            $size = (int) ($c['size'] ?? 0);
            $name = (string) ($c['name'] ?? '');
            if ($size <= 0 || $name === '') {
                return null;
            }
            $reader->chunks[] = [
                'index' => (int) ($c['index'] ?? count($reader->chunks)),
                'name'  => $name,
                'size'  => $size,
                'start' => $start,
            ];
            $start += $size;
        }

        // file_size é a autoridade; se divergir da soma, o manifest está furado.
        $declared = (int) ($m['file_size'] ?? 0);
        if ($declared > 0 && $declared !== $start) {
            return null;
        }
        $reader->nspSize = $start;

        return $reader;
    }

    public function nspSize(): int
    {
        return $this->nspSize;
    }

    /** @return callable(int,int):string reader no formato que o extractor espera */
    public function reader(): callable
    {
        return fn (int $offset, int $length): string => $this->read($offset, $length);
    }

    public function read(int $offset, int $length): string
    {
        if ($length <= 0 || $offset < 0 || $offset >= $this->nspSize) {
            return '';
        }
        $length = min($length, $this->nspSize - $offset);

        $out = '';
        foreach ($this->chunks as $c) {
            $chunkEnd = $c['start'] + $c['size'];
            if ($chunkEnd <= $offset) {
                continue;               // chunk inteiro antes do intervalo
            }
            if ($c['start'] >= $offset + $length) {
                break;                  // chunks daqui pra frente estão depois
            }

            $from = max($offset, $c['start']) - $c['start'];
            $to   = min($offset + $length, $chunkEnd) - $c['start'] - 1;

            $resp = Http::timeout(30)
                ->withHeaders(['Range' => "bytes={$from}-{$to}"])
                ->get("{$this->baseUrl}/{$c['name']}");

            if (!$resp->successful()) {
                throw new \RuntimeException(
                    "Range read falhou em {$c['name']} [{$from}-{$to}]: HTTP " . $resp->status()
                );
            }
            $out .= $resp->body();
        }

        return $out;
    }
}
