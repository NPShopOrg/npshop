<?php

namespace Tests\Feature;

use App\Models\Translation;
use App\Models\User;
use App\Models\Game;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use ZipArchive;

class TranslationUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ensureTranslationTables();
    }

    public function test_it_normalizes_and_persists_uploaded_translation_archive(): void
    {
        $this->withoutMiddleware();
        Storage::fake('local');

        $admin = $this->makeUser([
            'type' => 'super admin',
        ]);

        DB::table('games')->insert([
            'user_id' => $admin->id,
            'url' => 'https://example.com/game',
            'title' => 'Test Game',
            'titleid' => '0100F2C0115B6000',
            'type' => 'base',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $archivePath = $this->makeZip([
            'release/contents/0100F2C0115B6000/romfs/LocalizedData/en.json' => '{"hello":"world"}',
        ]);

        $upload = new UploadedFile(
            $archivePath,
            'translation-package.zip',
            'application/zip',
            null,
            true
        );

        $response = $this->actingAs($admin)->from('/translations/manage')->post(route('translations.store'), [
            'title' => 'Translation Package',
            'titleid' => '0100F2C0115B6000',
            'description' => 'Pacote de teste',
            'visibility' => 'public',
            'compatible_build_ids' => 'ABCDEF0123456789',
            'build_label' => 'v1.0.0',
            'compat_notes' => 'Compativel com build inicial',
            'archive_file' => $upload,
        ]);

        $response->assertRedirect(route('translations.manage'));

        $translation = Translation::query()->firstOrFail();

        $this->assertSame('0100F2C0115B6000', $translation->titleid);
        $this->assertSame('translation-package.zip', $translation->archive_name);
        $this->assertFalse($translation->has_dubbing);
        $this->assertSame('contents', data_get($translation->metadata, 'source_root_type'));
        $this->assertSame('zip', data_get($translation->metadata, 'source_archive_type'));
        $storedArchivePath = Storage::disk('local')->path($translation->archive_path);
        $this->assertTrue(is_file($storedArchivePath));

        $entries = $this->listZipEntries($storedArchivePath);
        $this->assertSame([
            'atmosphere/contents/0100F2C0115B6000/romfs/LocalizedData/en.json',
        ], $entries);

        $this->assertDatabaseHas('translation_builds', [
            'translation_id' => $translation->id,
            'build_id' => 'ABCDEF0123456789',
            'build_label' => 'v1.0.0',
        ]);

        $this->assertDatabaseHas('module_builds', [
            'title_id' => '0100F2C0115B6000',
            'build_id' => 'ABCDEF0123456789',
            'name' => 'Translation Package',
        ]);
    }

    public function test_it_analyzes_archive_and_prefills_create_screen(): void
    {
        $this->withoutMiddleware();
        Storage::fake('local');

        $admin = $this->makeUser([
            'type' => 'super admin',
        ]);

        DB::table('games')->insert([
            'user_id' => $admin->id,
            'url' => 'https://example.com/game',
            'title' => 'Analyzed Game',
            'titleid' => '0100F2C0115B6000',
            'type' => 'base',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('module_builds')->updateOrInsert(
            [
                'title_id' => '0100F2C0115B6000',
                'build_id' => 'ABCDEF0123456789',
            ],
            [
                'name' => 'Analyzed Game',
                'notes' => 'Known build',
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        $archivePath = $this->makeZip([
            'release/contents/0100F2C0115B6000/romfs/LocalizedData/en.json' => '{"hello":"world"}',
        ]);

        $upload = new UploadedFile(
            $archivePath,
            'translation-package.zip',
            'application/zip',
            null,
            true
        );

        $response = $this->actingAs($admin)->post(route('translations.analyze'), [
            'archive_file' => $upload,
        ]);

        $response->assertRedirect();
        $target = $response->headers->get('Location');
        $this->assertNotNull($target);
        $this->assertStringContainsString(route('translations.create', [], false), $target);

        $parts = parse_url((string) $target);
        parse_str($parts['query'] ?? '', $query);
        $token = (string) ($query['analysis'] ?? '');
        $this->assertNotSame('', $token);

        $analysis = Cache::get('translations:analysis:' . $token);
        $this->assertIsArray($analysis);
        $this->assertSame('0100F2C0115B6000', $analysis['title_id']);
        $this->assertSame(Game::resolveTitleByTitleId('0100F2C0115B6000', 'translation-package'), $analysis['suggested']['title']);
        $this->assertStringContainsString('ABCDEF0123456789', $analysis['suggested']['compatible_build_ids']);
        $this->assertTrue(Storage::disk('local')->exists($analysis['raw_archive_path']));
        $this->assertSame([], Storage::disk('local')->files('tmp/translation-failures'));
    }

    public function test_it_allows_publishing_translation_without_bid(): void
    {
        $this->withoutMiddleware();
        Storage::fake('local');

        $admin = $this->makeUser([
            'type' => 'super admin',
        ]);

        DB::table('games')->insert([
            'user_id' => $admin->id,
            'url' => 'https://example.com/game',
            'title' => 'TitleId Only Game',
            'titleid' => '0100F2C0115B6000',
            'type' => 'base',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $archivePath = $this->makeZip([
            'release/contents/0100F2C0115B6000/romfs/LocalizedData/en.json' => '{"hello":"world"}',
        ]);

        $upload = new UploadedFile(
            $archivePath,
            'titleid-only.zip',
            'application/zip',
            null,
            true
        );

        $response = $this->actingAs($admin)->from('/translations/create')->post(route('translations.store'), [
            'title' => 'TitleID Only Translation',
            'titleid' => '0100F2C0115B6000',
            'description' => 'Pacote sem BID',
            'visibility' => 'public',
            'compatible_build_ids' => '',
            'build_label' => '',
            'compat_notes' => 'Compatibilidade por TitleID',
            'archive_file' => $upload,
        ]);

        $response->assertRedirect(route('translations.manage'));

        $translation = Translation::query()->firstOrFail();
        $this->assertSame('0100F2C0115B6000', $translation->titleid);
        $this->assertDatabaseMissing('translation_builds', [
            'translation_id' => $translation->id,
        ]);
    }

    public function test_it_persists_translation_variant_with_dubbing_flag(): void
    {
        $this->withoutMiddleware();
        Storage::fake('local');

        $admin = $this->makeUser([
            'type' => 'super admin',
        ]);

        DB::table('games')->insert([
            'user_id' => $admin->id,
            'url' => 'https://example.com/game',
            'title' => 'Dubbed Game',
            'titleid' => '0100F2C0115B6000',
            'type' => 'base',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $archivePath = $this->makeZip([
            'release/contents/0100F2C0115B6000/romfs/LocalizedData/pt-BR.json' => '{"hello":"mundo"}',
        ]);

        $upload = new UploadedFile(
            $archivePath,
            'translation-dub.zip',
            'application/zip',
            null,
            true
        );

        $response = $this->actingAs($admin)->from('/translations/create')->post(route('translations.store'), [
            'title' => 'Translation Package + Dub',
            'titleid' => '0100F2C0115B6000',
            'description' => 'Pacote com dublagem',
            'visibility' => 'public',
            'has_dubbing' => '1',
            'compatible_build_ids' => '',
            'build_label' => '',
            'compat_notes' => '',
            'archive_file' => $upload,
        ]);

        $response->assertRedirect(route('translations.manage'));

        $translation = Translation::query()->firstOrFail();
        $this->assertTrue($translation->has_dubbing);
        $this->assertSame('translation_with_dubbing', data_get($translation->metadata, 'variant'));
    }

    public function test_it_deletes_translation_and_its_zip(): void
    {
        $this->withoutMiddleware();
        Storage::fake('local');

        $admin = $this->makeUser([
            'type' => 'super admin',
        ]);

        $archivePath = 'translations/0100f2c0115b6000/test-delete.zip';
        Storage::disk('local')->put($archivePath, 'zip-content');

        $translationId = DB::table('translations')->insertGetId([
            'game_id' => null,
            'title' => 'Delete Me',
            'titleid' => '0100F2C0115B6000',
            'description' => 'Excluir teste',
            'archive_path' => $archivePath,
            'archive_name' => 'test-delete.zip',
            'archive_size' => 11,
            'archive_sha256' => null,
            'has_dubbing' => false,
            'metadata' => json_encode(['source' => 'test']),
            'is_active' => true,
            'visibility' => 'public',
            'created_by' => $admin->id,
            'approved_by' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($admin)->delete(route('translations.destroy', $translationId));

        $response->assertRedirect(route('translations.manage'));
        $this->assertDatabaseMissing('translations', [
            'id' => $translationId,
        ]);
        Storage::disk('local')->assertMissing($archivePath);
    }

    public function test_it_updates_translation_visibility_and_builds_without_reupload(): void
    {
        $this->withoutMiddleware();
        Storage::fake('local');

        $admin = $this->makeUser([
            'type' => 'super admin',
        ]);

        $translationId = DB::table('translations')->insertGetId([
            'game_id' => null,
            'title' => 'Update Me',
            'titleid' => '0100F2C0115B6000',
            'description' => 'Antes',
            'archive_path' => 'translations/0100f2c0115b6000/update-me.zip',
            'archive_name' => 'update-me.zip',
            'archive_size' => 123,
            'archive_sha256' => null,
            'has_dubbing' => false,
            'metadata' => json_encode(['source' => 'test', 'variant' => 'translation_only']),
            'is_active' => true,
            'visibility' => 'private',
            'created_by' => $admin->id,
            'approved_by' => $admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($admin)->patch(route('translations.update', $translationId), [
            'title' => 'Update Me Better',
            'description' => 'Depois',
            'visibility' => 'public',
            'has_dubbing' => '1',
            'compatible_build_ids' => "ABCDEF0123456789\n0123456789ABCDEF",
            'build_label' => 'v2.0.0',
            'compat_notes' => 'Compatibilidade revisada',
        ]);

        $response->assertRedirect(route('translations.manage'));

        $translation = Translation::query()->findOrFail($translationId);
        $this->assertSame('Update Me Better', $translation->title);
        $this->assertSame('Depois', $translation->description);
        $this->assertSame('public', $translation->visibility);
        $this->assertTrue($translation->has_dubbing);
        $this->assertSame('translation_with_dubbing', data_get($translation->metadata, 'variant'));

        $this->assertDatabaseHas('translation_builds', [
            'translation_id' => $translationId,
            'build_id' => 'ABCDEF0123456789',
            'build_label' => 'v2.0.0',
            'compatibility_notes' => 'Compatibilidade revisada',
        ]);
        $this->assertDatabaseHas('translation_builds', [
            'translation_id' => $translationId,
            'build_id' => '0123456789ABCDEF',
            'build_label' => 'v2.0.0',
            'compatibility_notes' => 'Compatibilidade revisada',
        ]);
    }

    public function test_it_analyzes_7z_archive_without_server_error(): void
    {
        $this->withoutMiddleware();
        Storage::fake('local');

        $binary = trim((string) shell_exec('command -v 7z || command -v 7zz || command -v 7za'));
        if ($binary === '') {
            $this->markTestSkipped('7z extractor is not available in this environment.');
        }

        $admin = $this->makeUser([
            'type' => 'super admin',
        ]);

        $sourceDir = storage_path('framework/testing/translation-7z-src-' . uniqid('', true));
        @mkdir($sourceDir . '/release/contents/0100F2C0115B6000/romfs/LocalizedData', 0777, true);
        file_put_contents($sourceDir . '/release/contents/0100F2C0115B6000/romfs/LocalizedData/en.json', '{"hello":"world"}');

        $archivePath = storage_path('framework/testing/translation-upload-' . uniqid('', true) . '.7z');
        $process = new Process([$binary, 'a', $archivePath, '.'], $sourceDir);
        $process->mustRun();

        $upload = new UploadedFile(
            $archivePath,
            'translation-package.7z',
            'application/x-7z-compressed',
            null,
            true
        );

        $response = $this->actingAs($admin)->post(route('translations.analyze'), [
            'archive_file' => $upload,
        ]);

        @unlink($archivePath);
        if (is_dir($sourceDir)) {
            \Illuminate\Support\Facades\File::deleteDirectory($sourceDir);
        }

        $response->assertRedirect();
        $target = $response->headers->get('Location');
        $this->assertNotNull($target);
        $this->assertStringContainsString(route('translations.create', [], false), $target);
    }

    public function test_it_auto_imports_embedded_titleid_archive_without_server_error(): void
    {
        $this->withoutMiddleware();
        Storage::fake('local');

        $admin = $this->makeUser([
            'type' => 'super admin',
        ]);

        DB::table('games')->insert([
            'user_id' => $admin->id,
            'url' => 'https://example.com/game',
            'title' => 'Embedded TitleId Game',
            'titleid' => '0100F2C0115B6000',
            'type' => 'base',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $archivePath = $this->makeZip([
            'release/mods/0100F2C0115B6000/romfs/LocalizedData/en.json' => '{"hello":"world"}',
        ]);

        $upload = new UploadedFile(
            $archivePath,
            'embedded-titleid.zip',
            'application/zip',
            null,
            true
        );

        $response = $this->actingAs($admin)
            ->withHeader('Accept', 'application/json')
            ->post(route('translations.analyze'), [
                'archive_file' => $upload,
            ]);

        $response->assertOk()
            ->assertJson([
                'redirect_url' => route('translations.manage'),
            ]);

        $this->assertDatabaseHas('translations', [
            'titleid' => '0100F2C0115B6000',
        ]);
    }

    private function makeUser(array $overrides = []): User
    {
        $sequence = uniqid('', false);

        $payload = array_merge([
            'username' => 'translationupload' . $sequence,
            'name' => 'Translation Upload ' . $sequence,
            'email' => 'translationupload' . $sequence . '@example.com',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
            'type' => 'user',
            'lang' => 'pt',
            'remember_token' => Str::random(10),
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides);

        DB::table('users')->insert($payload);

        return User::query()->where('email', $payload['email'])->firstOrFail();
    }

    private function ensureTranslationTables(): void
    {
        Schema::dropIfExists('translation_builds');
        Schema::dropIfExists('translations');

        if (!Schema::hasTable('translations')) {
            Schema::create('translations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('game_id')->nullable()->constrained()->nullOnDelete();
                $table->string('title')->index();
                $table->string('titleid', 16)->index();
                $table->text('description')->nullable();
                $table->string('archive_path');
                $table->string('archive_name');
                $table->unsignedBigInteger('archive_size')->default(0);
                $table->string('archive_sha256', 64)->nullable()->index();
                $table->boolean('has_dubbing')->default(false)->index();
                $table->json('metadata')->nullable();
                $table->boolean('is_active')->default(true);
                $table->enum('visibility', ['public', 'private'])->default('public');
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('translation_builds')) {
            Schema::create('translation_builds', function (Blueprint $table) {
                $table->id();
                $table->foreignId('translation_id')->constrained()->cascadeOnDelete();
                $table->foreignId('module_build_id')->nullable()->constrained('module_builds')->nullOnDelete();
                $table->string('build_id', 32)->index();
                $table->string('build_label')->nullable();
                $table->text('compatibility_notes')->nullable();
                $table->timestamps();

                $table->unique(['translation_id', 'build_id']);
            });
        }
    }

    private function makeZip(array $files): string
    {
        $path = storage_path('framework/testing/translation-upload-' . uniqid('', true) . '.zip');

        $zip = new ZipArchive();
        $opened = $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $this->assertTrue($opened === true);

        foreach ($files as $relativePath => $contents) {
            $zip->addFromString($relativePath, $contents);
        }

        $zip->close();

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
