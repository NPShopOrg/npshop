<?php

namespace App\Services\Torrent;

/**
 * Lê a IDENTIDADE (title-ID + tipo) de um pacote NSP/NSZ olhando o CONTEÚDO, não o
 * nome do arquivo. É o "probe" para releases cujo nome não traz o [titleid] — o que
 * um humano faria abrindo o pacote.
 *
 * A fonte dos bytes é ABSTRATA: um callable `fn(int $offset, int $len): ?string`.
 * Assim o mesmo probe serve para um arquivo local, um range no B2, ou o começo/fim
 * que o qBittorrent baixou de um torrent — só o adaptador de leitura muda.
 *
 * Ordem de identificação (do mais barato ao mais caro):
 *   1. `.tik`      — o NOME do ticket é o rights_id (32 hex); os 16 primeiros são o
 *                    title-ID. Zero cripto, zero chave. É o caminho ideal.
 *   2. `.cnmt.xml` — repacks (tipo NSZ/“decrypted”) embutem o meta em claro. Parse
 *                    direto do XML: title-ID + tipo.
 *   3. `.cnmt.nca` — NSP cru: precisa do hactool + prod.keys para ler o CNMT.
 *
 * Um NSP é um container PFS0: header no offset 0 lista {nome, offset, tamanho} de
 * cada arquivo. Logo, com o header a gente sabe EXATAMENTE onde está o .tik/.cnmt —
 * dá pra baixar só aquela faixa, sem o pacote inteiro.
 */
class NspTitleProbe
{
    /** Teto do header PFS0: metainfo real não passa disso; acima é lixo/ataque. */
    private const MAX_HEADER = 8 * 1024 * 1024;

    /** Teto do CNMT/cnmt.xml: idem, o meta é minúsculo. */
    private const MAX_META = 8 * 1024 * 1024;

    /**
     * @param  callable(int,int):(?string)  $read  lê $len bytes a partir de $offset (null = falhou)
     * @return array{title_id:string, base_title_id:string, type:string, via:string}|null
     */
    public function probe(callable $read): ?array
    {
        $head = $read(0, 256 * 1024);
        if (!is_string($head) || substr($head, 0, 4) !== 'PFS0') {
            return null;
        }

        $hdr = $this->parsePfs0Header($head);
        if (!$hdr['complete']) {
            $need = (int) ($hdr['need_bytes'] ?? 0);
            if ($need <= 0 || $need > self::MAX_HEADER) {
                return null;
            }
            $head = $read(0, $need);
            if (!is_string($head)) {
                return null;
            }
            $hdr = $this->parsePfs0Header($head);
            if (!$hdr['complete']) {
                return null;
            }
        }

        $entries = $hdr['entries'];
        $headerSize = (int) $hdr['header_size'];

        // 1) .cnmt.xml — meta em CLARO, com o TIPO EXATO (base/patch/addoncontent). É a
        // fonte mais confiável e distingue DLC de base (que o .tik não consegue: ambos
        // terminam …000). Fica no FIM do arquivo — barato para update/DLC (arquivos
        // pequenos), caro para a base gigante (aí cai no .tik abaixo, que acerta a base).
        foreach ($entries as $e) {
            if (str_ends_with(strtolower((string) $e['name']), '.cnmt.xml')) {
                $size = (int) $e['size'];
                if ($size <= 0 || $size > self::MAX_META) {
                    continue;
                }
                $xml = $read($headerSize + (int) $e['ofs'], $size);
                if (is_string($xml)) {
                    $r = $this->fromCnmtXml($xml);
                    if ($r !== null) {
                        return $r;
                    }
                }
            }
        }

        // 2) .tik — title-ID de graça, no nome (rights_id), lá no COMEÇO do arquivo. O
        // sufixo do title-ID dá base (…000) e update (…800) certos; DLC (…000) sairia como
        // base, mas para DLC o .cnmt.xml acima (arquivo pequeno) já teria resolvido.
        foreach ($entries as $e) {
            if (str_ends_with(strtolower((string) $e['name']), '.tik')) {
                $tid = $this->titleIdFromTicketName((string) $e['name']);
                if ($tid !== null) {
                    return $this->result($tid, $this->typeFromTitleId($tid), 'ticket');
                }
            }
        }

        // 3) .cnmt.nca — precisa de hactool + prod.keys.
        foreach ($entries as $e) {
            if (str_ends_with(strtolower((string) $e['name']), '.cnmt.nca')) {
                $size = (int) $e['size'];
                if ($size <= 0 || $size > self::MAX_META) {
                    continue;
                }
                $nca = $read($headerSize + (int) $e['ofs'], $size);
                if (is_string($nca)) {
                    $r = $this->fromCnmtNca($nca);
                    if ($r !== null) {
                        return $r;
                    }
                }
            }
        }

        return null;
    }

    /**
     * As faixas de bytes que o probe PRECISA, a partir só do header — para um cliente
     * torrent priorizar exatamente essas peças em vez do arquivo inteiro.
     *
     * @param  callable(int,int):(?string)  $read
     * @return array<int,array{offset:int,length:int}>  ranges (inclui o header)
     */
    public function neededRanges(callable $read): array
    {
        $head = $read(0, 256 * 1024);
        if (!is_string($head) || substr($head, 0, 4) !== 'PFS0') {
            return [['offset' => 0, 'length' => 256 * 1024]];
        }
        $hdr = $this->parsePfs0Header($head);
        if (!$hdr['complete']) {
            $need = min((int) ($hdr['need_bytes'] ?? self::MAX_HEADER), self::MAX_HEADER);

            return [['offset' => 0, 'length' => max($need, 0x10000)]];
        }

        $ranges = [['offset' => 0, 'length' => (int) $hdr['header_size']]];
        $headerSize = (int) $hdr['header_size'];
        foreach ($hdr['entries'] as $e) {
            $n = strtolower((string) $e['name']);
            if (str_ends_with($n, '.tik') || str_ends_with($n, '.cnmt.xml') || str_ends_with($n, '.cnmt.nca')) {
                $ranges[] = ['offset' => $headerSize + (int) $e['ofs'], 'length' => (int) $e['size']];
            }
        }

        return $ranges;
    }

    /**
     * Tipo derivado do title-ID: base (…000), update (…800) ou DLC (qualquer outro
     * sufixo — o DLC herda a base menos o índice). É a mesma convenção do console.
     */
    private function typeFromTitleId(string $tid): string
    {
        $suffix = strtolower(substr($tid, -3));

        return match ($suffix) {
            '000' => 'application',
            '800' => 'patch',
            default => 'addoncontent',
        };
    }

    /** rights_id (nome do .tik, 32 hex) -> title-ID (16 primeiros). */
    private function titleIdFromTicketName(string $name): ?string
    {
        $base = strtoupper(preg_replace('/\.tik$/i', '', basename($name)));
        if (!preg_match('/^([0-9A-F]{16})[0-9A-F]{16}$/', $base, $m)) {
            return null;
        }

        return $m[1];
    }

    /** @return array{title_id:string,base_title_id:string,type:string,via:string}|null */
    private function fromCnmtXml(string $xml): ?array
    {
        $prev = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml);
        libxml_use_internal_errors($prev);
        if ($doc === false) {
            return null;
        }

        $tid = strtoupper((string) ($doc->Id ?? ''));
        $tid = ltrim($tid, '0X');
        if (!preg_match('/^[0-9A-F]{16}$/', str_pad($tid, 16, '0', STR_PAD_LEFT))) {
            // tenta o formato "0x0100..." limpo
            if (preg_match('/([0-9A-F]{16})/', strtoupper((string) $doc->Id), $m)) {
                $tid = $m[1];
            } else {
                return null;
            }
        }
        $tid = substr(str_pad($tid, 16, '0', STR_PAD_LEFT), -16);
        $type = strtolower((string) ($doc->Type ?? 'application'));

        return $this->result($tid, $type, 'cnmt_xml');
    }

    /** @return array{title_id:string,base_title_id:string,type:string,via:string}|null */
    private function fromCnmtNca(string $ncaBytes): ?array
    {
        $keys = base_path('prod.keys');
        if (!is_file($keys)) {
            return null;
        }
        $tmp = tempnam(sys_get_temp_dir(), 'cnmt_') . '.nca';
        file_put_contents($tmp, $ncaBytes);
        try {
            $out = [];
            @exec('hactool -k ' . escapeshellarg($keys) . ' --intype=nca ' . escapeshellarg($tmp) . ' 2>&1', $out);
            $text = implode("\n", $out);
            // hactool imprime "Title ID: 0100..." e "Title Type" / "Content Type".
            if (preg_match('/Title ID:\s*([0-9A-Fa-f]{16})/', $text, $m)) {
                $tid = strtoupper($m[1]);
                $type = 'application';
                if (preg_match('/(Patch|AddOnContent|Application)/i', $text, $mt)) {
                    $type = strtolower($mt[1]);
                }

                return $this->result($tid, $type, 'cnmt_nca');
            }
        } finally {
            @unlink($tmp);
        }

        return null;
    }

    /** @return array{title_id:string,base_title_id:string,type:string,via:string} */
    private function result(string $titleId, string $type, string $via): array
    {
        $tid = strtoupper($titleId);
        // tipo -> base title-ID: patch (…800) e a maioria dos DLC derivam da base …000.
        $t = strtolower($type);
        $base = match (true) {
            str_contains($t, 'patch') => substr_replace($tid, '000', -3),
            str_contains($t, 'addon'), str_contains($t, 'dlc') => substr_replace($tid, '000', -3),
            default => $tid,
        };

        return ['title_id' => $tid, 'base_title_id' => strtoupper($base), 'type' => $t, 'via' => $via];
    }

    /**
     * Parse do header PFS0 (mesma lógica de B2ExtractCnmtXmlCommand, standalone aqui).
     *
     * @return array{complete:bool,need_bytes?:int,entries?:array<int,array{name:string,ofs:int,size:int}>,header_size?:int}
     */
    private function parsePfs0Header(string $buf): array
    {
        if (strlen($buf) < 0x10 || substr($buf, 0, 4) !== 'PFS0') {
            return ['complete' => false, 'need_bytes' => 0x1000];
        }

        $u32 = static fn (string $b): int => (int) (unpack('Vv', $b)['v'] ?? 0);
        $u64 = static function (string $b): int {
            $a = unpack('Vlo/Vhi', $b);

            return (int) ((((int) ($a['hi'] ?? 0)) << 32) | ((int) ($a['lo'] ?? 0)));
        };

        $count = $u32(substr($buf, 0x4, 4));
        $strSz = $u32(substr($buf, 0x8, 4));
        if ($count <= 0 || $count > 100000) {
            return ['complete' => false, 'need_bytes' => 0];
        }

        $tblSz = $count * 0x18;
        $hdrSz = 0x10 + $tblSz + $strSz;
        if (strlen($buf) < $hdrSz) {
            return ['complete' => false, 'need_bytes' => $hdrSz];
        }

        $tbl = substr($buf, 0x10, $tblSz);
        $str = substr($buf, 0x10 + $tblSz, $strSz);
        $entries = [];
        for ($i = 0; $i < $count; $i++) {
            $off = $i * 0x18;
            $ofs = $u64(substr($tbl, $off, 8));
            $siz = $u64(substr($tbl, $off + 0x8, 8));
            $sOf = $u32(substr($tbl, $off + 0x10, 4));
            $end = strpos($str, "\0", $sOf);
            if ($end === false || $end < $sOf) {
                continue;
            }
            $entries[] = ['name' => substr($str, $sOf, $end - $sOf), 'ofs' => $ofs, 'size' => $siz];
        }

        return ['complete' => true, 'entries' => $entries, 'header_size' => $hdrSz];
    }
}
