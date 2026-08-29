<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use ZipArchive;

class SyncSwitchCheatsDbCommandTest extends TestCase
{
    private string $localContentsPath;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');

        $this->localContentsPath = storage_path('framework/testing/switch-cheats-' . uniqid());

        config()->set('switch-cheats.versions_url', 'https://example.test/versions.json');
        config()->set('switch-cheats.cheats_base_url', 'https://example.test/cheats');
        config()->set('switch-cheats.seed_zip_url', 'https://example.test/contents_complete.zip');
        config()->set('switch-cheats.local_contents_path', $this->localContentsPath);

        $this->rebuildSchema();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->localContentsPath);
        parent::tearDown();
    }

    public function test_import_uses_archive_fallback_and_deduplicates_duplicate_build_ids(): void
    {
        DB::table('users')->insert([
            'id' => 1,
            'name' => 'System',
            'email' => 'system@example.com',
            'password' => bcrypt('secret'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $zipPath = storage_path('framework/testing/switch-cheats-test.zip');
        File::ensureDirectoryExists(dirname($zipPath));
        $this->createCheatArchive($zipPath, [
            'contents/0100000000010000/cheats/B424BE150A8E7D78.txt' => "[Coins]\n580F0000 00000000\n",
        ]);

        Http::fake([
            'https://example.test/versions.json' => Http::response([
                '0100000000010000' => [
                    262144 => 'B424BE150A8E7D78',
                    327680 => 'B424BE150A8E7D78',
                    'latest' => 327680,
                    'title' => 'Super Mario Odyssey',
                ],
            ], 200),
            'https://example.test/cheats/0100000000010000/B424BE150A8E7D78.txt' => Http::response('Not Found', 404),
            'https://example.test/contents_complete.zip' => Http::response(File::get($zipPath), 200),
        ]);

        $this->artisan('switch-cheats:sync')
            ->expectsOutput('Cheats locais hidratados a partir do archive oficial.')
            ->expectsOutput('Titulos processados: 1')
            ->expectsOutput('Builds importados/atualizados: 1')
            ->expectsOutput('Cheats criados: 1')
            ->expectsOutput('Builds pulados: 0')
            ->expectsOutput('Builds com falha: 0')
            ->assertExitCode(0);

        $this->assertDatabaseCount('module_builds', 1);
        $this->assertDatabaseCount('cheats', 1);
        $this->assertDatabaseCount('cheat_builds', 1);
        $this->assertDatabaseHas('module_builds', [
            'title_id' => '0100000000010000',
            'build_id' => 'B424BE150A8E7D78',
        ]);
        $this->assertDatabaseHas('cheats', [
            'titleid' => '0100000000010000',
            'pid' => 'B424BE150A8E7D78',
            'category' => 'switch-cheats-db',
            'is_active' => 1,
        ]);

        $this->assertTrue(File::exists($this->localContentsPath . '/0100000000010000/cheats/B424BE150A8E7D78.txt'));
        Http::assertSentCount(3);

        File::delete($zipPath);
    }

    private function createCheatArchive(string $zipPath, array $files): void
    {
        File::delete($zipPath);

        $zip = new ZipArchive();
        $opened = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $this->assertTrue($opened === true);

        foreach ($files as $path => $contents) {
            $zip->addFromString($path, $contents);
        }

        $zip->close();
    }

    private function rebuildSchema(): void
    {
        Schema::dropIfExists('cheat_builds');
        Schema::dropIfExists('cheats');
        Schema::dropIfExists('module_builds');
        Schema::dropIfExists('games');
        Schema::dropIfExists('users');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();
        });

        Schema::create('games', function (Blueprint $table) {
            $table->id();
            $table->string('titleid')->nullable();
            $table->string('type')->nullable();
            $table->timestamps();
        });

        Schema::create('module_builds', function (Blueprint $table) {
            $table->id();
            $table->string('title_id');
            $table->string('build_id');
            $table->string('name')->nullable();
            $table->text('notes')->nullable();
            $table->text('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('cheats', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('game_id')->nullable();
            $table->string('title');
            $table->string('titleid');
            $table->string('pid')->nullable();
            $table->string('category')->nullable();
            $table->text('description')->nullable();
            $table->longText('code_snippet')->nullable();
            $table->text('metadata')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('visibility')->default('public');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamps();
        });

        Schema::create('cheat_builds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cheat_id');
            $table->unsignedBigInteger('module_build_id');
            $table->string('build_label')->nullable();
            $table->string('compatibility_notes')->nullable();
            $table->timestamps();
        });
    }
}
