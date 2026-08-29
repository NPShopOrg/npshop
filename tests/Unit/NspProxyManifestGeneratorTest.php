<?php

namespace Tests\Unit;

use App\Services\Nsp\NspManifestBuilder;
use App\Services\Nsp\NspProxyManifestGenerator;
use App\Services\Storage\B2StorageProvider;
use PHPUnit\Framework\TestCase;

class NspProxyManifestGeneratorTest extends TestCase
{
    public function test_parses_nca_offsets_from_pfs0_header(): void
    {
        $names = "aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.nca\0bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.cnmt.nca\0";
        $entries = pack('V2', 0, 0) . pack('V2', 4096, 0) . pack('V2', 0, 0)
            . pack('V2', 4096, 0) . pack('V2', 5120, 0) . pack('V2', 37, 0);
        $header = 'PFS0' . pack('V3', 2, strlen($names), 0) . $entries . $names;

        $builder = new NspManifestBuilder('nps-v1', 'https://cdn.example');
        $provider = $this->createMock(B2StorageProvider::class);
        $generator = new NspProxyManifestGenerator($builder, $provider);
        $parsed = $generator->parsePfs0Header($header);

        $this->assertCount(2, $parsed);
        $this->assertSame(strlen($header), $parsed[0]['offset']);
        $this->assertSame(4096, $parsed[0]['size']);
        $this->assertSame(strlen($header) + 4096, $parsed[1]['offset']);
        $this->assertSame('meta', $parsed[1]['type']);
    }
}
