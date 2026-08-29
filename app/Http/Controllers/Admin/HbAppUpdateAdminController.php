<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SyncDiscordRolesJob;
use App\Models\HbAppBetaAccess;
use App\Models\HbAppRelease;
use App\Models\User;
use App\Services\DeviceAuth;
use App\Services\HbAppUpdateService;
use App\Services\HomebrewReleaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

class HbAppUpdateAdminController extends Controller
{
    public function __construct(
        private readonly HbAppUpdateService $updateService,
        private readonly HomebrewReleaseService $homebrewReleaseService
    ) {
    }

    public function index(Request $request): View
    {
        $betaUserSearch = trim((string) $request->query('beta_user_search', ''));
        $showAllReleases = $request->query('releases_view') === 'all';
        $showAllBetaAccesses = $request->query('beta_view') === 'all';
        $visibleReleaseIds = $this->updateService
            ->visibleActiveReleases(['stable', 'beta'])
            ->pluck('id')
            ->all();

        $releasesQuery = HbAppRelease::query()
            ->orderByDesc('published_at')
            ->orderByDesc('id');

        if (!$showAllReleases) {
            $releasesQuery->whereIn('id', $visibleReleaseIds);
        }

        $releases = $releasesQuery->paginate($showAllReleases ? 25 : 2, ['*'], 'releases_page');

        $betaAccessesQuery = HbAppBetaAccess::query()
            ->leftJoin('users', 'users.id', '=', 'hb_app_beta_accesses.user_id')
            ->select('hb_app_beta_accesses.*', 'users.email as user_email', 'users.name as user_name')
            ->orderByDesc('hb_app_beta_accesses.id');

        if (!$showAllBetaAccesses) {
            $betaAccessesQuery->where('hb_app_beta_accesses.is_active', true)
                ->where(function ($query) {
                    $query->whereNull('hb_app_beta_accesses.expires_at')
                        ->orWhere('hb_app_beta_accesses.expires_at', '>=', now())
                        ->orWhereRaw("YEAR(hb_app_beta_accesses.expires_at) <= 0");
                });
        }

        if ($betaUserSearch !== '') {
            $normalizedLike = '%' . Str::lower($betaUserSearch) . '%';
            $numericCandidate = ltrim($betaUserSearch, '#');
            $betaAccessesQuery->where(function ($query) use ($normalizedLike, $numericCandidate) {
                $query->whereRaw("LOWER(TRIM(COALESCE(users.name, ''))) LIKE ?", [$normalizedLike])
                    ->orWhereRaw("LOWER(TRIM(COALESCE(users.email, ''))) LIKE ?", [$normalizedLike]);

                if (ctype_digit($numericCandidate)) {
                    $userId = (int) $numericCandidate;
                    $query->orWhere('hb_app_beta_accesses.user_id', $userId)
                        ->orWhere('users.id', $userId);
                }
            });
        }

        $betaAccesses = $betaAccessesQuery->paginate(25, ['*'], 'beta_page');
        $betaAccessUserIds = $betaAccesses->getCollection()
            ->pluck('user_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $betaAccessUsersById = User::withTrashed()
            ->whereIn('id', $betaAccessUserIds)
            ->get([
                'id',
                'name',
                'email',
                'avatar',
                'social_avatar',
                'use_social_avatar',
                'avatar_source',
                'google_avatar',
                'github_avatar',
                'microsoft_avatar',
                'twitch_avatar',
                'discord_id',
                'discord_username',
            ])
            ->keyBy('id');


        $effectiveStable = $this->updateService->pickLatestRelease(['stable']);
        $effectiveBeta = $this->updateService->pickLatestRelease(['stable', 'beta']);
        $activeBetaRelease = $this->updateService->pickLatestRelease(['beta']);
        $nextVersionOptions = $this->buildIncrementalVersionOptions($effectiveBeta);

        return view('admin.app-updates.index', compact(
            'releases',
            'betaAccesses',
            'betaAccessUsersById',

            'effectiveStable',
            'effectiveBeta',
            'activeBetaRelease',
            'nextVersionOptions',
            'betaUserSearch',
            'showAllReleases',
            'showAllBetaAccesses'
        ));
    }

    public function updateActiveBetaMinVersion(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:set,clear'],
            'min_supported_version' => ['nullable', 'string', 'max:64'],
            'is_forced' => ['nullable', 'boolean'],
        ]);

        $release = HbAppRelease::query()
            ->where('channel', 'beta')
            ->where('is_active', true)
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->first();

        if (!$release) {
            return redirect()
                ->route('admin.app-updates.index')
                ->with('error', 'Nenhuma release beta ativa encontrada.');
        }

        if ((string) $data['action'] === 'clear') {
            $release->fill([
                'min_supported_version' => null,
                'is_forced' => (bool) ($data['is_forced'] ?? $release->is_forced),
                'updated_by' => (int) optional($request->user())->id,
            ])->save();

            return redirect()
                ->route('admin.app-updates.index')
                ->with('success', "Trava mínima removida da beta ativa {$release->version}.");
        }

        $minVersion = trim((string) ($data['min_supported_version'] ?? ''));
        if ($minVersion === '') {
            return redirect()
                ->route('admin.app-updates.index')
                ->with('error', 'Informe a versão mínima para ativar a trava.');
        }

        if (!preg_match('/^[0-9A-Za-z][0-9A-Za-z\.\-\+_]*$/', $minVersion)) {
            return redirect()
                ->route('admin.app-updates.index')
                ->with('error', 'Versão mínima inválida.');
        }

        $release->fill([
            'min_supported_version' => $minVersion,
            'is_forced' => (bool) ($data['is_forced'] ?? true),
            'updated_by' => (int) optional($request->user())->id,
        ])->save();

        return redirect()
            ->route('admin.app-updates.index')
            ->with('success', "Trava mínima da beta ativa {$release->version} definida para {$minVersion}.");
    }

    public function searchUsers(Request $request)
    {
        $queryStr = trim((string) $request->query('q', ''));
        if (strlen($queryStr) < 2) {
            return response()->json([]);
        }

        $normalizedLike = '%' . Str::lower($queryStr) . '%';
        $numericCandidate = ltrim($queryStr, '#');

        $users = User::query()
            ->select([
                'id',
                'name',
                'email',
                'avatar',
                'social_avatar',
                'use_social_avatar',
                'avatar_source',
                'google_avatar',
                'github_avatar',
                'microsoft_avatar',
                'twitch_avatar',
            ])
            ->where(function ($q) use ($normalizedLike, $numericCandidate) {
                $q->whereRaw("LOWER(TRIM(COALESCE(name, ''))) LIKE ?", [$normalizedLike])
                    ->orWhereRaw("LOWER(TRIM(COALESCE(email, ''))) LIKE ?", [$normalizedLike]);

                if (ctype_digit($numericCandidate)) {
                    $q->orWhere('id', (int) $numericCandidate);
                }
            })
            ->limit(30)
            ->get()
            ->map(function ($user) {
                $label = trim((string) ($user->name ?: ('User #' . $user->id)));
                $email = trim((string) ($user->email ?: 'sem-email'));
                return [
                    'value' => (string) $user->id,
                    'label' => "{$label} - {$email} - #{$user->id}",
                    'name' => $label,
                    'email' => $email,
                    'avatar_url' => (string) $user->avatar_url,
                ];
            });

        return response()->json($users);
    }

    public function storeRelease(Request $request): RedirectResponse
    {
        $effectiveBeta = $this->updateService->pickLatestRelease(['stable', 'beta']);
        $nextOptions = $this->buildIncrementalVersionOptions($effectiveBeta);
        $allowedKeys = collect($nextOptions)->pluck('key')->all();

        $data = $request->validate([
            'version_key' => ['required', 'string', 'in:' . implode(',', $allowedKeys)],
            'version' => ['required', 'string', 'max:64'],
            'channel' => ['required', 'in:stable,beta'],
            'download_url' => ['nullable', 'required_without:nro_file', 'url', 'max:2000'],
            'nro_file' => ['nullable', 'required_without:download_url', 'file', 'max:102400'], // max 100MB
            'changelog' => ['nullable', 'string'],
            'min_supported_version' => ['nullable', 'string', 'max:64'],
            'is_active' => ['nullable', 'boolean'],
            'is_forced' => ['nullable', 'boolean'],
            'published_at' => ['nullable', 'date'],
        ]);

        $selected = collect($nextOptions)->firstWhere('key', (string) ($data['version_key'] ?? ''));
        if (!$selected) {
            return redirect()
                ->route('admin.app-updates.index')
                ->with('error', 'Opcao de versao invalida para esta sequencia.');
        }

        $expectedVersion = (string) ($selected['version'] ?? '');
        $expectedChannel = (string) ($selected['channel'] ?? '');
        if (
            trim((string) $data['version']) !== $expectedVersion ||
            trim((string) $data['channel']) !== $expectedChannel
        ) {
            return redirect()
                ->route('admin.app-updates.index')
                ->with('error', 'Versao/canal invalido para esta sequencia incremental.');
        }

        $downloadUrl = trim((string) ($data['download_url'] ?? ''));

        if ($request->hasFile('nro_file') && $request->file('nro_file')->isValid()) {
            $versionSlug = $this->releaseVersionSlug(trim((string) $data['version']));
            $fileName = 'NPShopSwitch.nro';
            $path = "beta/{$versionSlug}";
            $targetDir = public_path($path);
            $this->ensureReleaseDirectory($targetDir);
            $request->file('nro_file')->move($targetDir, $fileName);
            $this->writeReleaseSidecarFiles(
                $targetDir,
                trim((string) $data['version']),
                (string) $data['channel'],
                url("/{$path}/{$fileName}"),
                trim((string) ($data['changelog'] ?? '')) ?: null,
                trim((string) ($data['min_supported_version'] ?? '')) ?: null,
                (bool) ($data['is_forced'] ?? false)
            );
            $this->applyReleasePermissions($targetDir);
            $downloadUrl = url("/{$path}/{$fileName}");
        }

        HbAppRelease::query()->create([
            'version' => trim((string) $data['version']),
            'channel' => (string) $data['channel'],
            'download_url' => $downloadUrl,
            'changelog' => trim((string) ($data['changelog'] ?? '')) ?: null,
            'min_supported_version' => trim((string) ($data['min_supported_version'] ?? '')) ?: null,
            'is_active' => (bool) ($data['is_active'] ?? true),
            'is_forced' => (bool) ($data['is_forced'] ?? false),
            'published_at' => $data['published_at'] ?? now(),
            'source' => 'admin',
            'created_by' => (int) optional($request->user())->id,
            'updated_by' => (int) optional($request->user())->id,
        ]);

        return redirect()
            ->route('admin.app-updates.index')
            ->with('success', 'Release cadastrada com sucesso.');
    }

    public function homebrewUpdateBuild(Request $request): RedirectResponse
    {
        Log::info('hb_app_update.build.start', [
            'user_id' => (int) optional($request->user())->id,
            'ip' => (string) $request->ip(),
            'version_key' => (string) $request->input('version_key', ''),
            'run_pull' => (bool) $request->boolean('run_pull', true),
            'is_active' => (bool) $request->boolean('is_active', true),
            'publish_now' => (bool) $request->boolean('publish_now', true),
            'is_forced' => (bool) $request->boolean('is_forced', false),
        ]);

        $effectiveBeta = $this->updateService->pickLatestRelease(['stable', 'beta']);
        $options = $this->buildIncrementalVersionOptions($effectiveBeta);
        $allowedKeys = collect($options)->pluck('key')->all();

        $data = $request->validate([
            'version_key' => ['required', 'string', 'in:' . implode(',', $allowedKeys)],
            'is_forced' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'publish_now' => ['nullable', 'boolean'],
            'run_pull' => ['nullable', 'boolean'],
        ]);

        $selected = collect($options)->firstWhere('key', (string) $data['version_key']);
        if (!$selected) {
            Log::warning('hb_app_update.build.invalid_option', [
                'user_id' => (int) optional($request->user())->id,
                'version_key' => (string) ($data['version_key'] ?? ''),
                'allowed_keys' => $allowedKeys,
            ]);
            return redirect()
                ->route('admin.app-updates.index')
                ->with('error', 'Opcao de versao invalida.');
        }

        $version = (string) ($selected['version'] ?? '');
        $channel = (string) ($selected['channel'] ?? 'beta');
        if ($version === '' || !in_array($channel, ['stable', 'beta'], true)) {
            Log::warning('hb_app_update.build.invalid_version_channel', [
                'user_id' => (int) optional($request->user())->id,
                'selected' => $selected,
            ]);
            return redirect()
                ->route('admin.app-updates.index')
                ->with('error', 'Configuracao de versao/canal invalida.');
        }

        $projectDir = '/var/www/NPShopSwitch';
        $scriptPath = $projectDir . '/build.sh';
        if (!is_dir($projectDir) || !is_file($scriptPath)) {
            Log::error('hb_app_update.build.project_not_found', [
                'user_id' => (int) optional($request->user())->id,
                'project_dir_exists' => is_dir($projectDir),
                'script_exists' => is_file($scriptPath),
                'project_dir' => $projectDir,
                'script_path' => $scriptPath,
            ]);
            return redirect()
                ->route('admin.app-updates.index')
                ->with('error', 'Projeto NPShopSwitch/build.sh nao encontrado no servidor.');
        }

        $versionSlug = $this->releaseVersionSlug($version);
        $buildOutputDir = public_path('beta/' . $versionSlug);
        $this->ensureReleaseDirectory($buildOutputDir);

        $steps = [];
        if ((bool) ($data['run_pull'] ?? true)) {
            $steps[] = sprintf(
                'cd %s && git pull --rebase --autostash',
                escapeshellarg($projectDir)
            );
        }

        $fullOutput = [];
        $exitCode = 0;
        foreach ($steps as $command) {
            $chunk = [];
            $cmd = $command . ' 2>&1';
            exec($cmd, $chunk, $code);
            $fullOutput[] = '$ ' . $command;
            $fullOutput = array_merge($fullOutput, $chunk);
            if ($code !== 0) {
                $exitCode = $code;
                Log::error('hb_app_update.build.step_failed', [
                    'user_id' => (int) optional($request->user())->id,
                    'version' => $version,
                    'channel' => $channel,
                    'exit_code' => $code,
                    'command' => $command,
                    'output_tail' => implode("\n", array_slice($chunk, -20)),
                ]);
                break;
            }
        }

        $normalizedScriptPath = null;
        if ($exitCode === 0) {
            $normalizedScriptPath = $this->prepareNormalizedBuildScript($scriptPath);
            if ($normalizedScriptPath === null) {
                $exitCode = 127;
                $fullOutput[] = 'Falha ao preparar build.sh normalizado para execucao.';
                Log::error('hb_app_update.build.normalize_failed', [
                    'user_id' => (int) optional($request->user())->id,
                    'script_path' => $scriptPath,
                ]);
            }
        }

        if ($exitCode === 0) {
            $command = sprintf(
                'cd %s && bash %s --version %s --channel %s --output-dir %s',
                escapeshellarg($projectDir),
                escapeshellarg($normalizedScriptPath),
                escapeshellarg($version),
                escapeshellarg($channel),
                escapeshellarg($buildOutputDir)
            );
            $chunk = [];
            exec($command . ' 2>&1', $chunk, $code);
            $fullOutput[] = '$ ' . $command;
            $fullOutput = array_merge($fullOutput, $chunk);
            if ($code !== 0) {
                $exitCode = $code;
                Log::error('hb_app_update.build.step_failed', [
                    'user_id' => (int) optional($request->user())->id,
                    'version' => $version,
                    'channel' => $channel,
                    'exit_code' => $code,
                    'command' => $command,
                    'output_tail' => implode("\n", array_slice($chunk, -20)),
                ]);
            }
        }

        if ($normalizedScriptPath !== null) {
            @unlink($normalizedScriptPath);
        }

        if ($exitCode !== 0) {
            $tail = implode("\n", array_slice($fullOutput, -30));
            return redirect()
                ->route('admin.app-updates.index')
                ->with('error', "Falha no build (exit {$exitCode}). Ultimas linhas:\n{$tail}");
        }

        $nroPath = $buildOutputDir . '/NPShopSwitch.nro';
        if (!is_file($nroPath)) {
            Log::error('hb_app_update.build.output_missing', [
                'user_id' => (int) optional($request->user())->id,
                'version' => $version,
                'channel' => $channel,
                'expected_path' => $nroPath,
            ]);
            return redirect()
                ->route('admin.app-updates.index')
                ->with('error', 'Build finalizado sem gerar NPShopSwitch.nro no destino.');
        }

        $downloadUrl = url('/beta/' . $versionSlug . '/NPShopSwitch.nro');
        $changelog = trim((string) ($selected['label'] ?? '')) ?: null;
        $this->writeReleaseSidecarFiles(
            $buildOutputDir,
            $version,
            $channel,
            $downloadUrl,
            $changelog,
            null,
            (bool) ($data['is_forced'] ?? false)
        );
        $this->applyReleasePermissions($buildOutputDir);

        HbAppRelease::query()->updateOrCreate(
            [
                'version' => $version,
                'channel' => $channel,
            ],
            [
                'download_url' => $downloadUrl,
                'asset_name' => 'NPShopSwitch.nro',
                'changelog' => $changelog,
                'is_forced' => (bool) ($data['is_forced'] ?? false),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'published_at' => ($data['publish_now'] ?? true) ? now() : null,
                'source' => 'homebrewupdate_build',
                'updated_by' => (int) optional($request->user())->id,
                'created_by' => (int) optional($request->user())->id,
            ]
        );

        Log::info('hb_app_update.build.success', [
            'user_id' => (int) optional($request->user())->id,
            'version' => $version,
            'channel' => $channel,
            'download_url' => $downloadUrl,
            'publish_now' => (bool) ($data['publish_now'] ?? true),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'is_forced' => (bool) ($data['is_forced'] ?? false),
        ]);

        return redirect()
            ->route('admin.app-updates.index')
            ->with('success', "HomebrewUpdate gerado: {$version} ({$channel})");
    }

    public function updateRelease(Request $request, HbAppRelease $release): RedirectResponse
    {
        $data = $request->validate([
            'version' => ['required', 'string', 'max:64'],
            'channel' => ['required', 'in:stable,beta'],
            'download_url' => ['required', 'url', 'max:2000'],
            'changelog' => ['nullable', 'string'],
            'min_supported_version' => ['nullable', 'string', 'max:64'],
            'is_active' => ['nullable', 'boolean'],
            'is_forced' => ['nullable', 'boolean'],
            'published_at' => ['nullable', 'date'],
        ]);

        $release->fill([
            'version' => trim((string) $data['version']),
            'channel' => (string) $data['channel'],
            'download_url' => trim((string) $data['download_url']),
            'changelog' => trim((string) ($data['changelog'] ?? '')) ?: null,
            'min_supported_version' => trim((string) ($data['min_supported_version'] ?? '')) ?: null,
            'is_active' => (bool) ($data['is_active'] ?? false),
            'is_forced' => (bool) ($data['is_forced'] ?? false),
            'published_at' => $data['published_at'] ?? null,
            'updated_by' => (int) optional($request->user())->id,
        ])->save();

        return redirect()
            ->route('admin.app-updates.index')
            ->with('success', 'Release atualizada com sucesso.');
    }

    public function importFromGithub(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'channel' => ['required', 'in:stable,beta'],
            'is_forced' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'publish_now' => ['nullable', 'boolean'],
        ]);

        $meta = $this->homebrewReleaseService->latestNroMetadata();
        $version = trim((string) ($meta['version'] ?? ''));
        $downloadUrl = trim((string) ($meta['download_url'] ?? ''));

        if ($version === '' || $version === 'latest' || $downloadUrl === '') {
            return redirect()
                ->route('admin.app-updates.index')
                ->with('error', 'Nao foi possivel importar release do GitHub neste momento.');
        }

        HbAppRelease::query()->updateOrCreate(
            [
                'version' => $version,
                'channel' => (string) $data['channel'],
            ],
            [
                'download_url' => $downloadUrl,
                'asset_name' => trim((string) ($meta['asset_name'] ?? '')) ?: null,
                'changelog' => null,
                'is_forced' => (bool) ($data['is_forced'] ?? false),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'published_at' => ($data['publish_now'] ?? true) ? now() : null,
                'source' => 'github_mirror',
                'updated_by' => (int) optional($request->user())->id,
                'created_by' => (int) optional($request->user())->id,
            ]
        );

        return redirect()
            ->route('admin.app-updates.index')
            ->with('success', "Release {$version} importada do GitHub para o canal {$data['channel']}.");
    }

    public function storeBetaAccess(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'device_id' => ['nullable', 'string', 'max:64'],
            'expires_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $userId = (int) ($data['user_id'] ?? 0);
        $deviceId = DeviceAuth::normalizeDeviceId((string) ($data['device_id'] ?? ''));
        if ($userId <= 0 && $deviceId === '') {
            return redirect()
                ->route('admin.app-updates.index')
                ->with('error', 'Informe user ou device para conceder beta.');
        }

        HbAppBetaAccess::query()->create([
            'user_id' => $userId > 0 ? $userId : null,
            'device_id' => $deviceId !== '' ? $deviceId : null,
            'expires_at' => $data['expires_at'] ?? null,
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
            'is_active' => (bool) ($data['is_active'] ?? true),
            'created_by' => (int) optional($request->user())->id,
        ]);

        if ($userId > 0) {
            SyncDiscordRolesJob::dispatch($userId);
        }

        return redirect()
            ->route('admin.app-updates.index')
            ->with('success', 'Acesso beta concedido com sucesso.');
    }

    public function destroyBetaAccess(HbAppBetaAccess $betaAccess): RedirectResponse
    {
        $userId = (int) ($betaAccess->user_id ?? 0);
        $betaAccess->delete();

        if ($userId > 0) {
            SyncDiscordRolesJob::dispatch($userId);
        }

        return redirect()
            ->route('admin.app-updates.index')
            ->with('success', 'Acesso beta removido com sucesso.');
    }

    public function updateBetaAccess(Request $request, HbAppBetaAccess $betaAccess): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'device_id' => ['nullable', 'string', 'max:64'],
            'expires_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $userId = (int) ($data['user_id'] ?? 0);
        $previousUserId = (int) ($betaAccess->user_id ?? 0);
        $deviceId = DeviceAuth::normalizeDeviceId((string) ($data['device_id'] ?? ''));
        if ($userId <= 0 && $deviceId === '') {
            return redirect()
                ->route('admin.app-updates.index')
                ->with('error', 'Informe user ou device para atualizar o acesso beta.');
        }

        $betaAccess->fill([
            'user_id' => $userId > 0 ? $userId : null,
            'device_id' => $deviceId !== '' ? $deviceId : null,
            'expires_at' => $data['expires_at'] ?? null,
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
            'is_active' => (bool) ($data['is_active'] ?? false),
        ])->save();

        foreach (array_unique(array_filter([$previousUserId, $userId])) as $syncUserId) {
            SyncDiscordRolesJob::dispatch((int) $syncUserId);
        }

        return redirect()
            ->route('admin.app-updates.index')
            ->with('success', 'Acesso beta atualizado com sucesso.');
    }

    /**
     * @return array<int, array{key:string,label:string,version:string,channel:string}>
     */
    private function releaseVersionSlug(string $version): string
    {
        $slug = preg_replace('/[^0-9A-Za-z]+/', '', trim($version)) ?: '';

        return $slug !== '' ? $slug : 'latest';
    }

    private function ensureReleaseDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            File::makeDirectory($directory, 0775, true);
        }

        @chmod($directory, 0775);
        $this->applyPublicGroup($directory);
    }

    private function prepareNormalizedBuildScript(string $scriptPath): ?string
    {
        $contents = @file_get_contents($scriptPath);
        if ($contents === false || $contents === '') {
            return null;
        }

        $normalized = str_replace(["\r\n", "\r"], "\n", $contents);
        $target = dirname($scriptPath) . '/.build-homebrewupdate.sh';

        if (@file_put_contents($target, $normalized) === false) {
            return null;
        }

        @chmod($target, 0755);
        $this->applyPublicGroup($target);

        return $target;
    }

    private function writeReleaseSidecarFiles(
        string $directory,
        string $version,
        string $channel,
        string $downloadUrl,
        ?string $changelog,
        ?string $minSupportedVersion,
        bool $isForced
    ): void {
        $nroPath = $directory . '/NPShopSwitch.nro';
        if (!is_file($nroPath)) {
            return;
        }

        $hash = hash_file('sha256', $nroPath) ?: '';
        if ($hash !== '') {
            file_put_contents($directory . '/NPShopSwitch.nro.sha256', "{$hash}  NPShopSwitch.nro\n");
        }

        $releaseJson = [
            'version' => $version,
            'channel' => $channel,
            'download_url' => $downloadUrl,
            'is_forced' => $isForced,
            'min_supported_version' => $minSupportedVersion,
            'changelog' => $changelog,
        ];

        file_put_contents(
            $directory . '/release.json',
            json_encode($releaseJson, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n"
        );
    }

    private function applyReleasePermissions(string $directory): void
    {
        $this->ensureReleaseDirectory($directory);

        foreach (['NPShopSwitch.nro', 'NPShopSwitch.nro.sha256', 'release.json'] as $fileName) {
            $path = $directory . '/' . $fileName;
            if (!is_file($path)) {
                continue;
            }

            @chmod($path, 0664);
            $this->applyPublicGroup($path);
        }
    }

    private function applyPublicGroup(string $path): void
    {
        $betaRoot = public_path('beta');
        $groupId = @filegroup($betaRoot);
        if ($groupId === false && function_exists('posix_getgrnam')) {
            $group = @posix_getgrnam('www-data');
            $groupId = is_array($group) ? (int) ($group['gid'] ?? -1) : false;
        }

        if ($groupId === false || $groupId < 0) {
            return;
        }

        if (function_exists('posix_getgrgid')) {
            $group = @posix_getgrgid((int) $groupId);
            if (is_array($group) && !empty($group['name'])) {
                @chgrp($path, (string) $group['name']);
                return;
            }
        }

        @chgrp($path, (int) $groupId);
    }

    private function buildIncrementalVersionOptions(?HbAppRelease $current): array
    {
        $currentVersion = DeviceAuth::normalizeAppVersion((string) ($current?->version ?? '0.0.0')) ?? '0.0.0';
        $currentChannel = trim((string) ($current?->channel ?? 'stable'));
        if (!preg_match('/^(\d+)\.(\d+)\.(\d+)(?:-(\d+))?$/', $currentVersion, $m)) {
            $currentVersion = '0.0.0';
            $currentChannel = 'stable';
            $m = ['0.0.0', '0', '0', '0', null];
        }

        $major = (int) $m[1];
        $minor = (int) $m[2];
        $patch = (int) $m[3];
        $betaBuild = isset($m[4]) && $m[4] !== '' ? (int) $m[4] : null;
        $nextPatch = $currentChannel === 'beta' && $betaBuild !== null
            ? "{$major}.{$minor}.{$patch}-" . ($betaBuild + 1)
            : "{$major}.{$minor}." . ($patch + 1) . "-1";
        $nextMinor = "{$major}." . ($minor + 1) . ".0-1";

        $options = [];
        if ($currentChannel === 'beta') {
            $options[] = [
                'key' => 'promote_same_stable',
                'label' => "{$major}.{$minor}.{$patch} stable",
                'version' => "{$major}.{$minor}.{$patch}",
                'channel' => 'stable',
            ];
        }

        $options[] = [
            'key' => 'next_patch_beta',
            'label' => "{$nextPatch} beta",
            'version' => $nextPatch,
            'channel' => 'beta',
        ];
        $options[] = [
            'key' => 'next_minor_beta',
            'label' => "{$nextMinor} beta",
            'version' => $nextMinor,
            'channel' => 'beta',
        ];

        return $options;
    }
}
