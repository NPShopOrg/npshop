<?php

namespace App\Services\Nsp;

/**
 * Extrai o ícone REAL do jogo de dentro do NSP (a arte definitiva): o Control
 * NCA contém, no seu RomFS, os arquivos icon_<Idioma>.dat (JPEGs). Usado como
 * ÚLTIMO fallback de arte, quando nem o tinfoil nem a eShop têm o título.
 *
 * Reusa o V3InstallMapExtractor pra achar o Control NCA (via CNMT) por range
 * reads, decripta ele com a lib \lib\NCA (prod.keys) e lê $romfs->gameIcon.
 */
class NspIconExtractor
{
    private array $keys;

    public function __construct(private V3InstallMapExtractor $mapExtractor)
    {
        $base = base_path('public/libs/nsp/lib');
        foreach (['AES', 'IVFC', 'ROMFS', 'PFS0', 'NCA'] as $f) {
            require_once "{$base}/{$f}.php";
        }
        $this->keys = parse_ini_file(base_path('prod.keys')) ?: [];
    }

    /**
     * Extrai o ícone (bytes JPEG) do NSP na URL dada. null em qualquer falha.
     */
    public function extractIconJpeg(string $sourceUrl): ?string
    {
        $romfs = $this->loadControlRomfs($sourceUrl);
        $b64 = $romfs->gameIcon ?? '';
        if (is_string($b64) && $b64 !== '') {
            $jpeg = base64_decode($b64, true);
            if ($jpeg !== false && strlen($jpeg) > 512) {
                return $jpeg;
            }
        }
        return null;
    }

    /**
     * Extrai o NOME do jogo de dentro do NSP (Control NCA → RomFS → control.nacp
     * → ApplicationTitle). null se não achar. Usado pra não gravar o titleid como
     * título de jogos novos que nenhuma base de metadados conhece.
     */
    public function extractTitle(string $sourceUrl): ?string
    {
        $romfs = $this->loadControlRomfs($sourceUrl);
        $title = $romfs->nacp->title ?? null;
        if (!is_string($title)) {
            return null;
        }
        // o campo do NACP é null-padded; remove nulos/controle e normaliza espaço
        $title = trim((string) preg_replace('/[\x00-\x1F]+/', ' ', $title));
        $title = trim((string) preg_replace('/\s+/', ' ', $title));
        return $title !== '' ? $title : null;
    }

    /**
     * Decripta o Control NCA do NSP e retorna o RomFS (com gameIcon + nacp
     * populados). Compartilhado por extractIconJpeg e extractTitle.
     */
    private function loadControlRomfs(string $sourceUrl): ?object
    {
        if ($this->keys === []) {
            return null;
        }
        $read = $this->urlReader($sourceUrl);
        $size = $this->contentLength($sourceUrl);
        if ($size <= 0) {
            return null;
        }

        try {
            $map = $this->mapExtractor->extract($read, $size);
        } catch (\Throwable $e) {
            return null; // NSP truncado/corrompido ou sem meta
        }

        $control = null;
        foreach (($map['contents'] ?? []) as $c) {
            if (strtolower((string) ($c['ncm_type_name'] ?? '')) === 'control') {
                $control = $c;
                break;
            }
        }
        if ($control === null) {
            return null;
        }

        $ctrlBytes = $read((int) $control['nsp_offset'], (int) $control['size']);
        if (strlen($ctrlBytes) < 1024) {
            return null;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'ctrlnca_');
        file_put_contents($tmp, $ctrlBytes);
        $prevErr = error_reporting(error_reporting() & ~E_DEPRECATED); // a lib usa props dinâmicas
        try {
            $fh = fopen($tmp, 'rb');
            $nca = new \lib\NCA($fh, 0, (int) $control['size'], $this->keys);
            $nca->readHeader();
            $nca->getFs();
            fclose($fh);

            // O Control NCA tem 1 seção RomFS (normalmente idx 0). getRomfs popula
            // $nca->romfs->gameIcon (icon_*) e $nca->romfs->nacp (control.nacp).
            for ($i = 0; $i < 4; $i++) {
                try {
                    $nca->getRomfs($i);
                    if (!empty($nca->romfs->gameIcon) || !empty($nca->romfs->nacp)) {
                        return $nca->romfs;
                    }
                } catch (\Throwable $e) {
                    // seção não-RomFS / vazia → tenta a próxima
                }
            }
            return $nca->romfs ?? null;
        } catch (\Throwable $e) {
            return null;
        } finally {
            error_reporting($prevErr);
            @unlink($tmp);
        }
    }

    /** Range reader com retry (resiliente a throttle do CDN). */
    private function urlReader(string $url): callable
    {
        return function (int $offset, int $length) use ($url): string {
            if ($length <= 0) {
                return '';
            }
            $end = $offset + $length - 1;
            for ($attempt = 0; $attempt < 4; $attempt++) {
                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_RANGE => "{$offset}-{$end}",
                    CURLOPT_RETURNTRANSFER => true, CURLOPT_FAILONERROR => true,
                    CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 120,
                ]);
                $data = curl_exec($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                $ok = $data !== false && ($code === 206 || $code === 200);
                if ($ok && strlen($data) === $length) {
                    return $data;
                }
                if ($ok && $data !== '' && $attempt === 3) {
                    return $data;
                }
                usleep((int) (200000 * (2 ** $attempt)));
            }
            return '';
        };
    }

    private function contentLength(string $url): int
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 15,
        ]);
        curl_exec($ch);
        $len = (float) curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ($code >= 200 && $code < 300) ? (int) $len : 0;
    }
}
