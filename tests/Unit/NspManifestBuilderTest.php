<?php

namespace Tests\Unit;

use App\Services\Nsp\NspManifestBuilder;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class NspManifestBuilderTest extends TestCase
{
    public function test_resolves_supported_b2_package_paths(): void
    {
        $builder = new NspManifestBuilder('nps-v1', 'https://cdn.example/file/bucket');

        $this->assertSame(
            ['titleid' => '0100000011D90000', 'content_type' => 'base'],
            $builder->resolvePackage('games/0100000011D90000/base/game.nsp')
        );
        $this->assertSame(
            ['titleid' => '0100032016AF6800', 'content_type' => 'update'],
            $builder->resolvePackage('games/0100032016AF6000/updates/0100032016AF6800/v1.nsp')
        );
        $this->assertSame(
            ['titleid' => '01000320190E9001', 'content_type' => 'dlc'],
            $builder->resolvePackage('games/01000320190E8000/dlcs/01000320190E9001/dlc.nsp')
        );
        $this->assertSame(
            ['titleid' => '0100092021C80800', 'content_type' => 'update'],
            $builder->resolvePackage('games/0100092021C80000/updates/0100092021C80800.nsp')
        );
        $this->assertSame(
            ['titleid' => '010011000EA7B00A', 'content_type' => 'dlc'],
            $builder->resolvePackage('games/010011000EA7A000/010011000EA7B00A.nsp')
        );
        $this->assertSame(
            ['titleid' => '010012C0060F0000', 'content_type' => 'base'],
            $builder->resolvePackage('games/010012C0060F0000/base.nsp')
        );
    }

    public function test_builds_deterministic_manifest_with_encoded_urls_and_priorities(): void
    {
        $builder = new NspManifestBuilder('nps-v1', 'https://cdn.example/file/bucket/');
        $manifest = $builder->build('games/0100000011D90000/base/My Game.nsp', [
            [
                'basename' => 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb.cnmt.nca',
                'size' => 4096,
                'sha256' => str_repeat('b', 64),
                'type' => 'Meta',
            ],
            [
                'basename' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.nca',
                'size' => 209408,
                'sha256' => str_repeat('a', 64),
                'type' => 'Program',
            ],
        ]);

        $this->assertSame('nps-v1', $manifest['schema']);
        $this->assertSame('0100000011D90000', $manifest['titleid']);
        $this->assertSame('base', $manifest['content_type']);
        $this->assertSame('program_0.nca', $manifest['ncas'][0]['file']);
        $this->assertSame(2, $manifest['ncas'][0]['priority']);
        $this->assertSame(
            'https://cdn.example/file/bucket/games/0100000011D90000/base/aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.nca',
            $manifest['ncas'][0]['url']
        );
        $this->assertSame('meta_0.nca', $manifest['ncas'][1]['file']);
        $this->assertSame(1, $manifest['ncas'][1]['priority']);
        $this->assertSame(
            'games/0100000011D90000/base/My Game.manifest.json',
            $builder->manifestKey('games/0100000011D90000/base/My Game.nsp')
        );
    }

    public function test_rejects_unsupported_storage_layout(): void
    {
        $builder = new NspManifestBuilder('nps-v1', 'https://cdn.example');

        $this->expectException(InvalidArgumentException::class);
        $builder->resolvePackage('incoming/random.nsp');
    }

    public function test_allows_missing_hash_only_for_explicit_lenient_proxy_manifest(): void
    {
        $builder = new NspManifestBuilder('nps-v1', 'https://cdn.example');
        $nca = [[
            'basename' => str_repeat('a', 32) . '.nca',
            'size' => 1234,
            'sha256' => '',
            'type' => 'program',
            'url' => 'https://npshop.example/api/nsp-nca-proxy/' . str_repeat('a', 32),
        ]];

        $manifest = $builder->build('games/0100000011D90000/base/game.nsp', $nca, true);
        $this->assertSame('', $manifest['ncas'][0]['sha256']);

        $this->expectException(InvalidArgumentException::class);
        $builder->build('games/0100000011D90000/base/game.nsp', $nca);
    }
}
