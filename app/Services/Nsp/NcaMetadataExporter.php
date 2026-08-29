<?php

namespace App\Services\Nsp;

use App\Contracts\FileProviderInterface;
use App\Models\User;

class NcaMetadataExporter
{
    private const HEADER_READ_MAX = 8_388_608;
    private const NCA_HEADER_READ = 0xC00;
    private const CNMT_READ_MAX = 262_144;
    private const HASH_CHUNK = 4_194_304;

    /**
     * @return array<string,mixed>
     */
    public function exportLocal(string $path, bool $hashContents = true): array
    {
        $handle = @fopen($path, 'rb');
        if (!is_resource($handle)) {
            throw new \RuntimeException("Unable to open NSP: {$path}");
        }

        try {
            $size = (int) filesize($path);
            $meta = $this->export(
                static function (int $offset, int $length) use ($handle): string {
                    if ($length <= 0) {
                        return '';
                    }
                    if (fseek($handle, $offset) !== 0) {
                        throw new \RuntimeException("Unable to seek to {$offset}");
                    }

                    $data = '';
                    while (strlen($data) < $length && !feof($handle)) {
                        $chunk = fread($handle, $length - strlen($data));
                        if ($chunk === false) {
                            throw new \RuntimeException('Unable to read NSP bytes');
                        }
                        if ($chunk === '') {
                            break;
                        }
                        $data .= $chunk;
                    }

                    return $data;
                },
                $size,
                basename($path),
                $hashContents
            );

            return $this->enrichLocalWithNszInfo($path, $meta);
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return array<string,mixed>
     */
    public function exportProvider(FileProviderInterface $provider, User $user, string $fileId, int $size, bool $hashContents = true): array
    {
        return $this->export(
            static fn (int $offset, int $length): string => $provider->downloadRange($user, $fileId, $offset, $length),
            $size,
            basename($fileId),
            $hashContents
        );
    }

    /**
     * @param callable(int,int):string $read
     * @return array<string,mixed>
     */
    private function export(callable $read, int $nspSize, string $sourceName, bool $hashContents = true): array
    {
        $head = $read(0, min(self::HEADER_READ_MAX, max(16, $nspSize)));
        $pfs0 = $this->parsePfs0($head);
        if (!$pfs0['complete']) {
            $need = (int) ($pfs0['need_bytes'] ?? 0);
            if ($need <= 0 || $need > self::HEADER_READ_MAX) {
                throw new \RuntimeException('PFS0 header is invalid or too large');
            }
            $head = $read(0, $need);
            $pfs0 = $this->parsePfs0($head);
        }
        if (!$pfs0['complete']) {
            throw new \RuntimeException('Unable to parse complete PFS0 header');
        }

        /** @var list<array{name:string,offset:int,size:int}> $entries */
        $entries = $pfs0['entries'];
        $cnmtMap = $this->buildCnmtTypeMap($entries, $read);

        $contents = [];
        foreach ($entries as $entry) {
            $filename = (string) $entry['name'];
            if (!str_ends_with(strtolower($filename), '.nca')) {
                continue;
            }

            $contentId = $this->contentIdFromFilename($filename);
            $type = $cnmtMap['contents'][$contentId] ?? null;
            if (!is_string($type) || $type === '') {
                $type = str_ends_with(strtolower($filename), '.cnmt.nca') ? 'Meta' : 'Unknown';
            }

            $contents[] = [
                'filename' => $filename,
                'content_id' => $contentId,
                'offset' => (int) $entry['offset'],
                'size' => (int) $entry['size'],
                'sha256' => $hashContents
                    ? $this->hashRange($read, (int) $entry['offset'], (int) $entry['size'])
                    : '',
                'type' => $type,
                'order' => $cnmtMap['order'][$contentId] ?? null,
            ];
        }

        usort($contents, static fn (array $a, array $b): int => ((int) $a['offset']) <=> ((int) $b['offset']));

        return [
            'schema_version' => 1,
            'source_file' => $sourceName,
            'title_id' => $cnmtMap['title_id'],
            'version' => $cnmtMap['version'],
            'nsp_size' => $nspSize,
            'contents' => $contents,
            'generated_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @return array{complete:bool,need_bytes?:int,entries?:list<array{name:string,offset:int,size:int}>}
     */
    private function parsePfs0(string $buf): array
    {
        if (strlen($buf) < 0x10) {
            return ['complete' => false, 'need_bytes' => 0x10];
        }
        if (substr($buf, 0, 4) !== 'PFS0') {
            throw new \RuntimeException('NSP does not start with PFS0');
        }

        $count = $this->u32le(substr($buf, 0x04, 4));
        $stringTableSize = $this->u32le(substr($buf, 0x08, 4));
        if ($count <= 0 || $count > 200000) {
            throw new \RuntimeException('Invalid PFS0 file count');
        }

        $tableSize = $count * 0x18;
        $stringTableOffset = 0x10 + $tableSize;
        $dataOffset = ($stringTableOffset + $stringTableSize + 0xF) & ~0xF;
        if (strlen($buf) < $dataOffset) {
            return ['complete' => false, 'need_bytes' => $dataOffset];
        }

        $stringTable = substr($buf, $stringTableOffset, $stringTableSize);
        $entries = [];
        for ($i = 0; $i < $count; $i++) {
            $entryOffset = 0x10 + ($i * 0x18);
            $relativeOffset = $this->u64le(substr($buf, $entryOffset, 8));
            $size = $this->u64le(substr($buf, $entryOffset + 0x08, 8));
            $nameOffset = $this->u32le(substr($buf, $entryOffset + 0x10, 4));

            $entries[] = [
                'name' => $this->readCString($stringTable, $nameOffset),
                'offset' => (int) ($dataOffset + $relativeOffset),
                'size' => (int) $size,
            ];
        }

        return ['complete' => true, 'entries' => $entries];
    }

    /**
     * @param list<array{name:string,offset:int,size:int}> $entries
     * @param callable(int,int):string $read
     * @return array{title_id:?string,version:?int,contents:array<string,string>,order:array<string,int>}
     */
    private function buildCnmtTypeMap(array $entries, callable $read): array
    {
        $result = ['title_id' => null, 'version' => null, 'contents' => [], 'order' => []];

        foreach ($entries as $entry) {
            $name = strtolower((string) $entry['name']);
            if (!str_ends_with($name, '.cnmt.nca')) {
                continue;
            }

            $result['contents'][$this->contentIdFromFilename((string) $entry['name'])] = 'Meta';
            $header = $read((int) $entry['offset'], min(self::NCA_HEADER_READ, (int) $entry['size']));
            $cnmt = $this->readCnmtFromMetaNca($read, (int) $entry['offset'], (int) $entry['size'], $header);
            if ($cnmt === null) {
                continue;
            }

            $parsed = $this->parseCnmt($cnmt);
            if ($parsed['title_id'] !== null) {
                $result['title_id'] = $parsed['title_id'];
            }
            if ($parsed['version'] !== null) {
                $result['version'] = $parsed['version'];
            }
            foreach ($parsed['contents'] as $contentId => $type) {
                $result['contents'][$contentId] = $type;
            }
            foreach ($parsed['order'] as $contentId => $order) {
                $result['order'][$contentId] = $order;
            }
        }

        return $result;
    }

    /**
     * @param callable(int,int):string $read
     */
    private function readCnmtFromMetaNca(callable $read, int $ncaOffset, int $ncaSize, string $ncaHeader): ?string
    {
        if (strlen($ncaHeader) < 0x280 || !in_array(substr($ncaHeader, 0x200, 4), ['NCA2', 'NCA3'], true)) {
            return null;
        }

        $sectionStart = $this->u32le(substr($ncaHeader, 0x240, 4)) * 0x200;
        $sectionEnd = $this->u32le(substr($ncaHeader, 0x244, 4)) * 0x200;
        if ($sectionStart <= 0 || $sectionEnd <= $sectionStart || $sectionStart >= $ncaSize) {
            return null;
        }

        $sectionSize = min($sectionEnd - $sectionStart, $ncaSize - $sectionStart);
        $blob = $read($ncaOffset + $sectionStart, min(self::CNMT_READ_MAX, $sectionSize));
        if (strlen($blob) < 0x40) {
            return null;
        }

        if (substr($blob, 0, 4) === 'PFS0') {
            $pfs0 = $this->parsePfs0($blob);
            if (!$pfs0['complete']) {
                $need = min((int) ($pfs0['need_bytes'] ?? 0), self::CNMT_READ_MAX, $sectionSize);
                if ($need > strlen($blob)) {
                    $blob = $read($ncaOffset + $sectionStart, $need);
                    $pfs0 = $this->parsePfs0($blob);
                }
            }
            if ($pfs0['complete']) {
                foreach ($pfs0['entries'] as $entry) {
                    if (str_ends_with(strtolower((string) $entry['name']), '.cnmt')) {
                        return $read($ncaOffset + $sectionStart + (int) $entry['offset'], min((int) $entry['size'], self::CNMT_READ_MAX));
                    }
                }
            }
        }

        return $blob;
    }

    /**
     * @return array{title_id:?string,version:?int,contents:array<string,string>,order:array<string,int>}
     */
    private function parseCnmt(string $cnmt): array
    {
        if (strlen($cnmt) < 0x20) {
            return ['title_id' => null, 'version' => null, 'contents' => [], 'order' => []];
        }

        $titleId = strtoupper(bin2hex(strrev(substr($cnmt, 0x00, 8))));
        $version = $this->u32le(substr($cnmt, 0x08, 4));
        $extendedHeaderSize = $this->u16le(substr($cnmt, 0x0E, 2));
        $contentCount = $this->u16le(substr($cnmt, 0x10, 2));
        $recordsOffset = 0x20 + $extendedHeaderSize;

        $contents = [];
        $order = [];
        for ($i = 0; $i < $contentCount; $i++) {
            $offset = $recordsOffset + ($i * 0x38);
            if (strlen($cnmt) < $offset + 0x38) {
                break;
            }

            $contentId = strtolower(bin2hex(substr($cnmt, $offset + 0x20, 0x10)));
            $typeByte = ord($cnmt[$offset + 0x36] ?? "\0");
            if ($contentId !== str_repeat('0', 32)) {
                $contents[$contentId] = $this->contentTypeName($typeByte);
                $order[$contentId] = $i;
            }
        }

        return [
            'title_id' => preg_match('/^[A-F0-9]{16}$/', $titleId) === 1 ? $titleId : null,
            'version' => $version,
            'contents' => $contents,
            'order' => $order,
        ];
    }

    /**
     * @param callable(int,int):string $read
     */
    private function hashRange(callable $read, int $offset, int $size): string
    {
        $ctx = hash_init('sha256');
        $done = 0;
        while ($done < $size) {
            $length = min(self::HASH_CHUNK, $size - $done);
            $chunk = $read($offset + $done, $length);
            if (strlen($chunk) !== $length) {
                throw new \RuntimeException("Short read while hashing range {$offset}+{$size}");
            }
            hash_update($ctx, $chunk);
            $done += $length;
        }

        return hash_final($ctx);
    }

    private function contentIdFromFilename(string $filename): string
    {
        $base = strtolower(basename($filename));
        if (preg_match('/^([0-9a-f]{32})(?:\\.cnmt)?\\.nca$/i', $base, $m) === 1) {
            return strtolower((string) $m[1]);
        }

        return '';
    }

    private function contentTypeName(int $type): string
    {
        return match ($type) {
            0 => 'Program',
            1 => 'Meta',
            2 => 'Control',
            3 => 'Manual',
            4 => 'Data',
            5 => 'PublicData',
            default => 'Unknown',
        };
    }

    /**
     * @param array<string,mixed> $meta
     * @return array<string,mixed>
     */
    private function enrichLocalWithNszInfo(string $path, array $meta): array
    {
        $nsz = trim((string) shell_exec('command -v nsz 2>/dev/null'));
        if ($nsz === '') {
            return $meta;
        }

        $output = shell_exec(escapeshellarg($nsz) . ' -i -P ' . escapeshellarg($path) . ' 2>&1');
        if (!is_string($output) || $output === '') {
            return $meta;
        }

        $byName = $this->parseNszNcaInfo($output);
        if ($byName === []) {
            return $meta;
        }

        $titleId = is_string($meta['title_id'] ?? null) ? (string) $meta['title_id'] : null;
        foreach ($meta['contents'] as $index => $content) {
            if (!is_array($content)) {
                continue;
            }

            $filename = (string) ($content['filename'] ?? '');
            $info = $byName[$filename] ?? null;
            if (!is_array($info)) {
                continue;
            }

            if (($content['type'] ?? 'Unknown') === 'Unknown' && isset($info['type'])) {
                $meta['contents'][$index]['type'] = $info['type'];
            }

            $candidateTitleId = strtoupper((string) ($info['title_id'] ?? ''));
            if (
                $titleId === null
                && preg_match('/^[A-F0-9]{16}$/', $candidateTitleId) === 1
                && $candidateTitleId !== '0000000000000000'
            ) {
                $titleId = $candidateTitleId;
            }
        }

        if ($titleId !== null) {
            $meta['title_id'] = $titleId;
        }

        return $meta;
    }

    /**
     * @return array<string,array{type?:string,title_id?:string}>
     */
    private function parseNszNcaInfo(string $output): array
    {
        $result = [];
        $current = null;

        foreach (preg_split('/\R/', $output) ?: [] as $line) {
            if (preg_match('/File Path:\s*(.+\.nca)\s*$/i', $line, $m) === 1) {
                $current = trim((string) $m[1]);
                $result[$current] = $result[$current] ?? [];
                continue;
            }

            if ($current === null) {
                continue;
            }

            if (preg_match('/titleId\s*=\s*([0-9A-Fa-f]{16})/i', $line, $m) === 1) {
                $result[$current]['title_id'] = strtoupper((string) $m[1]);
                continue;
            }

            if (preg_match('/contentType\s*=\s*(\d+)/i', $line, $m) === 1) {
                $result[$current]['type'] = $this->contentTypeName((int) $m[1]);
                continue;
            }
        }

        return $result;
    }

    private function readCString(string $table, int $offset): string
    {
        if ($offset < 0 || $offset >= strlen($table)) {
            return '';
        }

        $end = strpos($table, "\0", $offset);
        return $end === false ? substr($table, $offset) : substr($table, $offset, $end - $offset);
    }

    private function u16le(string $bytes): int
    {
        return (int) (unpack('v', str_pad($bytes, 2, "\0"))[1] ?? 0);
    }

    private function u32le(string $bytes): int
    {
        return (int) (unpack('V', str_pad($bytes, 4, "\0"))[1] ?? 0);
    }

    private function u64le(string $bytes): int
    {
        $parts = unpack('Vlo/Vhi', str_pad($bytes, 8, "\0"));
        $lo = (int) ($parts['lo'] ?? 0);
        $hi = (int) ($parts['hi'] ?? 0);

        return (int) (($hi << 32) | $lo);
    }
}
