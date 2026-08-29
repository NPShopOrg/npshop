<?php

namespace Tests\Unit;

use App\Services\TranslationArchiveInspector;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use ZipArchive;

class TranslationArchiveInspectorTest extends TestCase
{
    private array $cleanupPaths = [];

    protected function tearDown(): void
    {
        foreach ($this->cleanupPaths as $path) {
            if (is_dir($path)) {
                File::deleteDirectory($path);
                continue;
            }

            if (is_file($path)) {
                @unlink($path);
            }
        }

        parent::tearDown();
    }

    public function test_it_normalizes_zip_with_extra_root_folder(): void
    {
        $archivePath = $this->makeZip([
            'MeuPacote/atmosphere/contents/0100F2C0115B6000/romfs/LocalizedData/en.json' => '{"hello":"world"}',
        ]);

        $inspection = app(TranslationArchiveInspector::class)->inspect($archivePath);

        $this->assertTrue($inspection['ok'] ?? false);
        $this->assertSame('zip', $inspection['archive_type'] ?? null);
        $this->assertSame('0100F2C0115B6000', $inspection['title_id'] ?? null);
        $this->assertSame('atmosphere_contents', $inspection['source_root_type'] ?? null);
        $this->assertSame([
            'atmosphere/contents/0100F2C0115B6000/romfs/LocalizedData/en.json',
        ], $this->listZipEntries($inspection['normalized_archive_path']));

        $this->cleanupPaths[] = $inspection['cleanup_path'];
    }

    public function test_it_normalizes_archive_when_title_id_is_the_root_folder(): void
    {
        $archivePath = $this->makeZip([
            '0100F2C0115B6000/romfs/LocalizedData/pt-BR.json' => '{"ola":"mundo"}',
        ]);

        $inspection = app(TranslationArchiveInspector::class)->inspect($archivePath);

        $this->assertTrue($inspection['ok'] ?? false);
        $this->assertSame('0100F2C0115B6000', $inspection['title_id'] ?? null);
        $this->assertSame('titleid_only', $inspection['source_root_type'] ?? null);
        $this->assertSame([
            'atmosphere/contents/0100F2C0115B6000/romfs/LocalizedData/pt-BR.json',
        ], $this->listZipEntries($inspection['normalized_archive_path']));

        $this->cleanupPaths[] = $inspection['cleanup_path'];
    }

    public function test_it_normalizes_archive_when_contents_folder_exists_without_atmosphere(): void
    {
        $archivePath = $this->makeZip([
            'pack/contents/0100F2C0115B6000/romfs/LocalizedData/es.json' => '{"hola":"mundo"}',
        ]);

        $inspection = app(TranslationArchiveInspector::class)->inspect($archivePath);

        $this->assertTrue($inspection['ok'] ?? false);
        $this->assertSame('0100F2C0115B6000', $inspection['title_id'] ?? null);
        $this->assertSame('contents', $inspection['source_root_type'] ?? null);
        $this->assertSame([
            'atmosphere/contents/0100F2C0115B6000/romfs/LocalizedData/es.json',
        ], $this->listZipEntries($inspection['normalized_archive_path']));

        $this->cleanupPaths[] = $inspection['cleanup_path'];
    }

    public function test_it_ignores_exefs_when_contents_title_id_exists(): void
    {
        $archivePath = $this->makeZip([
            'atmosphere/contents/0100F2C0115B6000/romfs/LocalizedData/pt-BR.json' => '{"ola":"mundo"}',
            'atmosphere/exefs/0100F2C0115B6000/main.npdm' => 'binary-placeholder',
        ]);

        $inspection = app(TranslationArchiveInspector::class)->inspect($archivePath);

        $this->assertTrue($inspection['ok'] ?? false);
        $this->assertSame('0100F2C0115B6000', $inspection['title_id'] ?? null);
        $this->assertSame('atmosphere_contents', $inspection['source_root_type'] ?? null);
        $this->assertSame([
            'atmosphere/contents/0100F2C0115B6000/romfs/LocalizedData/pt-BR.json',
        ], $this->listZipEntries($inspection['normalized_archive_path']));

        $this->cleanupPaths[] = $inspection['cleanup_path'];
    }

    public function test_it_rejects_archives_with_multiple_title_ids(): void
    {
        $archivePath = $this->makeZip([
            'atmosphere/contents/0100F2C0115B6000/romfs/LocalizedData/pt-BR.json' => '{"ola":"mundo"}',
            'atmosphere/contents/010084A015FB2800/romfs/LocalizedData/en.json' => '{"hello":"world"}',
        ]);

        $inspection = app(TranslationArchiveInspector::class)->inspect($archivePath);

        $this->assertFalse($inspection['ok'] ?? true);
        $this->assertSame('multiple_title_ids', $inspection['error'] ?? null);
        $this->assertSame([
            '010084A015FB2800',
            '0100F2C0115B6000',
        ], $inspection['title_ids'] ?? []);
    }

    public function test_it_detects_valid_rar_and_reaches_structure_validation(): void
    {
        $archivePath = storage_path('framework/testing/translation-archive-' . uniqid('', true) . '.rar');
        File::put(
            $archivePath,
            base64_decode('UmFyIRoHAM+QcwAADQAAAAAAAAA4m3QggCwAGwAAAAwAAAAA/o/BbgAAISodNQwAIAAAAHRlc3RmaWxlLnR4dKcYVBNehL0MdSfwO2HcUnaQEg0Av4hn9qn/1MQ9ewBABwA=', true)
        );
        $this->cleanupPaths[] = $archivePath;

        $inspection = app(TranslationArchiveInspector::class)->inspect($archivePath);

        $this->assertFalse($inspection['ok'] ?? true);
        $this->assertSame('rar', $inspection['archive_type'] ?? null);
        $this->assertSame('missing_atmosphere_contents', $inspection['error'] ?? null);
    }

    public function test_it_normalizes_7z_archive_when_binary_is_available(): void
    {
        $binary = trim((string) shell_exec('command -v 7z || command -v 7zz || command -v 7za'));
        if ($binary === '') {
            $this->markTestSkipped('7z extractor is not available in this environment.');
        }

        $sourceDir = storage_path('framework/testing/translation-archive-src-' . uniqid('', true));
        File::ensureDirectoryExists($sourceDir . '/pack/contents/0100F2C0115B6000/romfs/LocalizedData');
        File::put($sourceDir . '/pack/contents/0100F2C0115B6000/romfs/LocalizedData/pt-BR.json', '{"ola":"mundo"}');
        $this->cleanupPaths[] = $sourceDir;

        $archivePath = storage_path('framework/testing/translation-archive-' . uniqid('', true) . '.7z');
        $process = new Process([$binary, 'a', $archivePath, '.'], $sourceDir);
        $process->setTimeout(30);
        $process->mustRun();
        $this->cleanupPaths[] = $archivePath;

        $inspection = app(TranslationArchiveInspector::class)->inspect($archivePath);

        $this->assertTrue($inspection['ok'] ?? false);
        $this->assertSame('7z', $inspection['archive_type'] ?? null);
        $this->assertSame('0100F2C0115B6000', $inspection['title_id'] ?? null);
        $this->assertSame([
            'atmosphere/contents/0100F2C0115B6000/romfs/LocalizedData/pt-BR.json',
        ], $this->listZipEntries($inspection['normalized_archive_path']));

        $this->cleanupPaths[] = $inspection['cleanup_path'];
    }

    private function makeZip(array $files): string
    {
        $path = storage_path('framework/testing/translation-archive-' . uniqid('', true) . '.zip');
        File::ensureDirectoryExists(dirname($path));
        File::delete($path);

        $zip = new ZipArchive();
        $opened = $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $this->assertTrue($opened === true);

        foreach ($files as $relativePath => $contents) {
            $zip->addFromString($relativePath, $contents);
        }

        $zip->close();
        $this->cleanupPaths[] = $path;

        return $path;
    }

    private function listZipEntries(string $archivePath): array
    {
        $zip = new ZipArchive();
        $opened = $zip->open($archivePath);
        $this->assertTrue($opened === true);

        $entries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if ($name !== false && !str_ends_with($name, '/')) {
                $entries[] = str_replace('\\', '/', $name);
            }
        }

        $zip->close();
        sort($entries);

        return $entries;
    }
}
