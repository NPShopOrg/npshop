<?php

namespace App\Services\Nsp;

/**
 * Extracts the v3 "install map" from an NSP using ONLY cheap range reads + the
 * server's keys (no nsz, no full local copy). The heavy NCA crypto stays here;
 * the sysmodule consumes the plain map.
 *
 * Reads needed: the PFS0 header, the (tiny) meta NCA, and the .tik — a few KB
 * total, regardless of the NSP size.
 *
 * Output:
 *   title_id, content_meta_type (application|patch|addoncontent), version,
 *   rights_id, ticket {nsp_offset,size}|null, meta_content_id,
 *   cnmt_b64 (decrypted CNMT bytes, for ncmContentMetaDatabaseSet on-device),
 *   contents: [ {content_id, ncm_type, nsp_offset, size} ... ]  // every NCA
 */
class V3InstallMapExtractor
{
    /** @var array<string,string> */
    private array $keys;

    public function __construct(?string $keysPath = null)
    {
        $base = base_path('public/libs/nsp/lib');
        foreach (['AES', 'IVFC', 'ROMFS', 'PFS0', 'NCA'] as $f) {
            require_once "{$base}/{$f}.php";
        }
        $path = $keysPath ?: base_path('prod.keys');
        $this->keys = parse_ini_file($path) ?: [];
        if ($this->keys === []) {
            throw new \RuntimeException("prod.keys vazio/ausente: {$path}");
        }
    }

    /**
     * @param callable(int,int):string $read  read($offset,$length) -> bytes
     * @return array<string,mixed>
     */
    public function extract(callable $read, int $nspSize, ?string $preferType = null): array
    {
        [$entries, $dataOffset] = $this->parsePfs0($read, $nspSize);

        $metaEntries = [];
        $tikEntry = null;
        $certEntry = null;
        $ncas = [];
        foreach ($entries as $e) {
            $lname = strtolower($e['name']);
            if (str_ends_with($lname, '.cnmt.nca')) {
                $metaEntries[] = $e;
            }
            if (str_ends_with($lname, '.nca')) {
                $ncas[] = $e;
            } elseif (str_ends_with($lname, '.tik')) {
                $tikEntry = $e;
            } elseif (str_ends_with($lname, '.cert')) {
                $certEntry = $e;
            }
        }
        if ($metaEntries === []) {
            throw new \RuntimeException('NSP sem meta NCA (.cnmt.nca)');
        }

        // NSP multi-conteúdo (base+update, às vezes +DLCs, empacotados juntos) tem
        // MAIS DE UM .cnmt.nca. Pegar "o último do loop" produz um mapa que descreve
        // o conteúdo errado — e o console então pede um NCA que não está no manifesto
        // e o install morre. Escolhe o CNMT cujo meta type bate com o que está sendo
        // publicado ($preferType); sem preferência, mantém o primeiro (determinístico).
        [$metaEntry, $cnmtRaw, $cnmt] = $this->selectMetaEntry($read, $metaEntries, $preferType);
        $sha256s = $cnmt['sha256s'];

        // Em NSP multi-conteúdo os NCAs dos OUTROS CNMTs também estão no PFS0. Só os
        // do CNMT escolhido (+ o próprio meta) entram no mapa; senão o install.json
        // lista NCAs que o CNMT publicado não referencia (ncm_type "Unknown").
        if (count($metaEntries) > 1) {
            $selectedMetaId = $this->contentIdFromName($metaEntry['name']);
            $ncas = array_values(array_filter($ncas, function ($e) use ($cnmt, $selectedMetaId) {
                $cid = $this->contentIdFromName($e['name']);
                return $cid !== '' && ($cid === $selectedMetaId || isset($cnmt['types'][$cid]));
            }));
        }

        // Ticket + cert (title-key titles only).
        $ticket = $tikEntry ? $this->readTicket($read, $tikEntry) : null;
        $certB64 = $certEntry ? base64_encode($read((int) $certEntry['offset'], (int) $certEntry['size'])) : null;

        // Every NCA -> content_id + absolute NSP byte range + type.
        $metaContentId = $this->contentIdFromName($metaEntry['name']);
        $contents = [];
        foreach ($ncas as $e) {
            $cid = $this->contentIdFromName($e['name']);
            if ($cid === '') {
                continue;
            }
            $ncmType = ($cid === $metaContentId)
                ? 0 // Meta
                : ($cnmt['types'][$cid] ?? null);
            $contents[] = [
                'content_id'   => $cid,
                'ncm_type'     => $ncmType,
                'ncm_type_name' => $this->ncmTypeName($ncmType),
                'nsp_offset'   => (int) $e['offset'],
                'size'         => (int) $e['size'],
                'sha256'       => $sha256s[$cid] ?? null,
            ];
        }
        usort($contents, static fn ($a, $b) => $a['nsp_offset'] <=> $b['nsp_offset']);

        return [
            'title_id' => $cnmt['title_id'],
            'content_meta_type' => $this->metaTypeName($cnmt['meta_type']),
            'meta_type_raw' => $cnmt['meta_type'],
            'version' => $cnmt['version'],
            'required_system_version' => $cnmt['required_system_version'],
            'rights_id' => $ticket['rights_id'] ?? str_repeat('0', 32),
            'ticket' => $ticket ? [
                'nsp_offset' => $ticket['nsp_offset'],
                'size'       => $ticket['size'],
                'tik_b64'    => $ticket['tik_b64'],
                'cert_b64'   => $certB64,
            ] : null,
            'meta_content_id' => $metaContentId,
            'cnmt_b64' => base64_encode($cnmtRaw),
            'nsp_size' => $nspSize,
            'contents' => $contents,
        ];
    }

    /**
     * @param callable(int,int):string $read
     * @return array{0:list<array{name:string,offset:int,size:int}>,1:int}
     */
    private function parsePfs0(callable $read, int $nspSize): array
    {
        $buf = $read(0, min(0x10, $nspSize));
        if (substr($buf, 0, 4) !== 'PFS0') {
            throw new \RuntimeException('NSP não começa com PFS0');
        }
        $count = $this->u32(substr($buf, 4, 4));
        $strTabSize = $this->u32(substr($buf, 8, 4));
        if ($count <= 0 || $count > 200000) {
            throw new \RuntimeException('PFS0 file count inválido');
        }
        $strTabOffset = 0x10 + 0x18 * $count;
        $dataOffset = $strTabOffset + $strTabSize;
        $header = $read(0, $dataOffset); // header + entry table + string table

        $strTable = substr($header, $strTabOffset, $strTabSize);
        $entries = [];
        for ($i = 0; $i < $count; $i++) {
            $eo = 0x10 + $i * 0x18;
            $rel = $this->u64(substr($header, $eo, 8));
            $size = $this->u64(substr($header, $eo + 8, 8));
            $nameOff = $this->u32(substr($header, $eo + 0x10, 4));
            $entries[] = [
                'name' => $this->cstr($strTable, $nameOff),
                'offset' => $dataOffset + $rel,
                'size' => $size,
            ];
        }
        return [$entries, $dataOffset];
    }

    /**
     * @param callable(int,int):string $read
     * @param array{name:string,offset:int,size:int} $metaEntry
     */
    private function decryptMetaNcaCnmt(callable $read, array $metaEntry): string
    {
        $bytes = $read((int) $metaEntry['offset'], (int) $metaEntry['size']);
        $tmp = tempnam(sys_get_temp_dir(), 'metanca_');
        file_put_contents($tmp, $bytes);
        $prevErr = error_reporting(error_reporting() & ~E_DEPRECATED); // old lib uses dynamic props
        try {
            $fh = fopen($tmp, 'rb');
            $nca = new \lib\NCA($fh, 0, (int) $metaEntry['size'], $this->keys);
            $nca->readHeader();
            $nca->getFs();
            fclose($fh);
            $cnmt = $nca->pfs0->cnmt ?? null;
            if ($cnmt === null || !isset($cnmt->raw)) {
                throw new \RuntimeException('Falha ao decriptar/parsear CNMT do meta NCA');
            }
            return (string) $cnmt->raw;
        } finally {
            error_reporting($prevErr);
            @unlink($tmp);
        }
    }

    /**
     * @return array{title_id:string,version:int,meta_type:int,required_system_version:int,types:array<string,int>,sha256s:array<string,string>}
     */
    private function parseCnmt(string $cnmt): array
    {
        $titleId = strtoupper(bin2hex(strrev(substr($cnmt, 0, 8))));
        $version = $this->u32(substr($cnmt, 0x08, 4));
        $metaType = ord($cnmt[0x0C] ?? "\0");
        $extHdrSize = $this->u16(substr($cnmt, 0x0E, 2));
        $contentCount = $this->u16(substr($cnmt, 0x10, 2));
        $reqSys = $extHdrSize >= 4 ? $this->u32(substr($cnmt, 0x20, 4)) : 0;

        $recordsOffset = 0x20 + $extHdrSize;
        $types = [];
        $sha256s = [];
        for ($i = 0; $i < $contentCount; $i++) {
            $o = $recordsOffset + $i * 0x38;
            if (strlen($cnmt) < $o + 0x38) {
                break;
            }
            // Content entry layout: [0x00] SHA256 (32 B) | [0x20] content_id (16 B) | [0x36] type
            $sha256 = strtolower(bin2hex(substr($cnmt, $o, 0x20)));
            $cid    = strtolower(bin2hex(substr($cnmt, $o + 0x20, 0x10)));
            $type   = ord($cnmt[$o + 0x36] ?? "\0");
            if ($cid !== str_repeat('0', 32)) {
                $types[$cid]   = $type;
                $sha256s[$cid] = $sha256;
            }
        }

        return [
            'title_id' => preg_match('/^[A-F0-9]{16}$/', $titleId) ? $titleId : '',
            'version' => $version,
            'meta_type' => $metaType,
            'required_system_version' => $reqSys,
            'types' => $types,
            'sha256s' => $sha256s,
        ];
    }

    /**
     * @param callable(int,int):string $read
     * @param array{name:string,offset:int,size:int} $tik
     * @return array{nsp_offset:int,size:int,rights_id:string}
     */
    private function readTicket(callable $read, array $tik): array
    {
        $bytes = $read((int) $tik['offset'], (int) $tik['size']);
        $rights = strlen($bytes) >= 0x2b0 ? bin2hex(substr($bytes, 0x2a0, 0x10)) : str_repeat('0', 32);
        return [
            'nsp_offset' => (int) $tik['offset'],
            'size'       => (int) $tik['size'],
            'rights_id'  => $rights,
            'tik_b64'    => base64_encode($bytes),
        ];
    }

    /**
     * Escolhe qual CNMT descreve o conteúdo sendo publicado, num NSP que pode ter
     * vários. Decifra cada candidato (são poucos KB) e casa o meta type com
     * $preferType (base|update|dlc). Sem match, cai no primeiro — determinístico,
     * ao contrário do "último do loop" que havia antes.
     *
     * @param list<array{name:string,offset:int,size:int}> $metaEntries
     * @return array{0:array{name:string,offset:int,size:int},1:string,2:array<string,mixed>}
     */
    private function selectMetaEntry(callable $read, array $metaEntries, ?string $preferType): array
    {
        $wanted = match (strtolower((string) $preferType)) {
            'base'   => 0x80,
            'update' => 0x81,
            'dlc'    => 0x82,
            default  => null,
        };

        $first = null;
        foreach ($metaEntries as $e) {
            try {
                $raw = $this->decryptMetaNcaCnmt($read, $e);
                $parsed = $this->parseCnmt($raw);
            } catch (\Throwable) {
                continue;
            }
            $first ??= [$e, $raw, $parsed];
            if ($wanted !== null && (int) $parsed['meta_type'] === $wanted) {
                return [$e, $raw, $parsed];
            }
        }

        if ($first === null) {
            throw new \RuntimeException('nenhum .cnmt.nca decifrável no NSP');
        }
        return $first;
    }

    private function contentIdFromName(string $name): string
    {
        $base = strtolower(basename($name));
        return preg_match('/^([0-9a-f]{32})(?:\.cnmt)?\.nca$/i', $base, $m) ? strtolower($m[1]) : '';
    }

    private function metaTypeName(int $t): string
    {
        return match ($t) {
            0x80 => 'application',
            0x81 => 'patch',
            0x82 => 'addoncontent',
            0x83 => 'delta',
            default => 'unknown',
        };
    }

    private function ncmTypeName(?int $t): string
    {
        return match ($t) {
            0 => 'Meta', 1 => 'Program', 2 => 'Data', 3 => 'Control',
            4 => 'HtmlDocument', 5 => 'LegalInformation', 6 => 'DeltaFragment',
            default => 'Unknown',
        };
    }

    private function cstr(string $table, int $offset): string
    {
        if ($offset < 0 || $offset >= strlen($table)) {
            return '';
        }
        $end = strpos($table, "\0", $offset);
        return $end === false ? substr($table, $offset) : substr($table, $offset, $end - $offset);
    }

    private function u16(string $b): int
    {
        return (int) (unpack('v', str_pad($b, 2, "\0"))[1] ?? 0);
    }

    private function u32(string $b): int
    {
        return (int) (unpack('V', str_pad($b, 4, "\0"))[1] ?? 0);
    }

    private function u64(string $b): int
    {
        $p = unpack('Vlo/Vhi', str_pad($b, 8, "\0"));
        return (int) ((((int) $p['hi']) << 32) | ((int) $p['lo']));
    }
}
