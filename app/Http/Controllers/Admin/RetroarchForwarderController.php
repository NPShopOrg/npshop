<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Forwarder;
use App\Models\Game;
use App\Models\RetroGameMetadata;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

class RetroarchForwarderController extends Controller
{
    public function index()
    {
        $consoles = (array) config('retroarch-forwarder.consoles', []);
        $extensionMap = (array) config('retroarch-forwarder.extension_map', []);
        $coreStatus = [];

        foreach ($consoles as $slug => $item) {
            $resolved = $this->resolveInstalledCoreForConsole($slug);
            $path = $resolved['path'] ?? null;
            $coreStatus[$slug] = [
                'exists' => is_string($path) && is_file($path),
                'path' => $path,
                'filename' => is_string($path) ? basename($path) : null,
                'size' => (is_string($path) && is_file($path)) ? ((int) @filesize($path)) : 0,
            ];
        }

        return view('admin.infra.retroarch-forwarder', [
            'consoles' => $consoles,
            'extensionMap' => $extensionMap,
            'coreStatus' => $coreStatus,
            'ntonInstalled' => $this->isNtonInstalled(),
        ]);
    }

    public function suggestMetadata(Request $request): JsonResponse
    {
        $console = strtolower(trim((string) $request->query('console', '')));
        $romPath = $this->normalizeSdmcPath((string) $request->query('rom_sdmc_path', ''));
        if ($console === '' || $romPath === '/') {
            return response()->json(['ok' => false, 'message' => 'console e rom_sdmc_path são obrigatórios'], 422);
        }

        $romBaseName = pathinfo(basename($romPath), PATHINFO_FILENAME) ?: '';
        $serialCode = $this->extractDiscSerialCode($romBaseName);
        $candidates = $this->buildRomNameCandidates($romBaseName);
        $name = $candidates[0] ?? $this->normalizeRomDisplayName($romBaseName);
        $coverUrl = null;
        $publisher = null;
        $source = 'heuristic';

        if ($serialCode && $this->isPsxConsole($console)) {
            $serialMeta = $this->lookupPsxDatacenterBySerial($serialCode);
            if (is_array($serialMeta)) {
                if (!empty($serialMeta['name'])) {
                    $name = (string) $serialMeta['name'];
                }
                if (!empty($serialMeta['publisher'])) {
                    $publisher = (string) $serialMeta['publisher'];
                }
                if (!empty($serialMeta['cover_url'])) {
                    $coverUrl = (string) $serialMeta['cover_url'];
                }
                $source = 'psxdatacenter_serial';
            }
        }

        $cached = Forwarder::query()
            ->whereRaw('UPPER(TRIM(name)) = ?', [Str::upper($name)])
            ->whereRaw('UPPER(TRIM(console)) = ?', [Str::upper((string) (config("retroarch-forwarder.consoles.{$console}.label") ?? $console))])
            ->whereNotNull('icon_url')
            ->whereRaw("TRIM(icon_url) <> ''")
            ->orderByDesc('updated_at')
            ->first(['id', 'name', 'icon_url']);
        if ($cached) {
            $coverUrl = (string) $cached->icon_url;
            $source = 'forwarder_cache';
        }

        $retroLocal = $this->searchLocalRetroMetadata($candidates, $console);
        if (is_array($retroLocal)) {
            if (!empty($retroLocal['name'])) {
                $name = (string) $retroLocal['name'];
            }
            if (!empty($retroLocal['cover_url'])) {
                $coverUrl = (string) $retroLocal['cover_url'];
            }
            if (!empty($retroLocal['publisher'])) {
                $publisher = (string) $retroLocal['publisher'];
            }
            $source = 'retro_metadata_local';
        }

        if (!$coverUrl || !$publisher) {
            foreach ($candidates as $candidateName) {
                if ($this->isMostlyIdentifierString($candidateName)) {
                    continue;
                }
                $igdb = $this->searchIgdbByName($candidateName, $console);
                if (!is_array($igdb)) {
                    continue;
                }
                if (!$coverUrl && !empty($igdb['cover_url'])) {
                    $coverUrl = (string) $igdb['cover_url'];
                }
                if (!$publisher && !empty($igdb['publisher'])) {
                    $publisher = (string) $igdb['publisher'];
                }
                if (!empty($igdb['name'])) {
                    $name = (string) $igdb['name'];
                }
                $source = 'igdb';
                if ($coverUrl && $publisher) {
                    break;
                }
            }
        }

        return response()->json([
            'ok' => true,
            'name' => $name,
            'publisher' => $publisher,
            'cover_url' => $coverUrl,
            'serial_code' => $serialCode,
            'identifiers' => $this->extractRomIdentifiers($romBaseName),
            'source' => $source,
            'rom_sdmc_path' => $romPath,
        ]);
    }

    public function uploadCore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'core_bundle_zip' => ['required', 'file', 'max:2097152'], // 2GB
        ]);

        $zipPath = $request->file('core_bundle_zip')->getRealPath();
        if (!$zipPath || !is_file($zipPath)) {
            return back()->with('error', 'Arquivo ZIP inválido.');
        }
        if (!class_exists(\ZipArchive::class)) {
            return back()->with('error', 'Extensão ZIP não disponível no servidor.');
        }

        $coreDir = $this->coreStorageDir();
        @mkdir($coreDir, 0755, true);
        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return back()->with('error', 'Não foi possível abrir o ZIP enviado.');
        }

        $count = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if (!is_array($stat)) {
                continue;
            }
            $name = (string) ($stat['name'] ?? '');
            if ($name === '' || str_ends_with($name, '/')) {
                continue;
            }
            if (!str_ends_with(strtolower($name), '.nro')) {
                continue;
            }
            $base = basename($name);
            $stream = $zip->getStream($name);
            if (!is_resource($stream)) {
                continue;
            }
            $target = $coreDir . '/' . $base;
            $out = @fopen($target, 'wb');
            if (!is_resource($out)) {
                fclose($stream);
                continue;
            }
            stream_copy_to_stream($stream, $out);
            fclose($stream);
            fclose($out);
            @chmod($target, 0644);
            $count++;
        }
        $zip->close();

        return back()->with('success', "Bundle processado. {$count} core(s) .nro importados para biblioteca.");
    }

    public function build(Request $request): RedirectResponse
    {
        $consoles = (array) config('retroarch-forwarder.consoles', []);
        $data = $request->validate([
            'console' => ['required', 'string'],
            'rom_sdmc_path' => ['nullable', 'string', 'max:255'],
            'rom_file' => ['required', 'file', 'max:2097152'],
            'icon_url' => ['nullable', 'url', 'max:1024'],
            'icon_file' => ['nullable', 'file', 'max:10240', 'mimes:png,jpg,jpeg,webp,bmp,gif'],
            'forwarder_name' => ['nullable', 'string', 'max:80'],
            'forwarder_publisher' => ['nullable', 'string', 'max:80'],
        ]);

        if (!$this->isNtonInstalled()) {
            return back()->withInput()->with('error', 'NTON não está instalado no servidor. Instale com: pip install nton');
        }

        $tmpRoot = storage_path('app/tmp_retroarch_forwarder/' . uniqid('fw_', true));
        @mkdir($tmpRoot, 0755, true);

        try {
            $console = strtolower(trim((string) $data['console']));
            $cfg = $consoles[$console] ?? null;
            if (!is_array($cfg)) {
                return back()->withInput()->with('error', 'Console inválido.');
            }

            $resolvedCore = $this->resolveInstalledCoreForConsole($console);
            $coreStoredPath = (string) ($resolvedCore['path'] ?? '');
            if (!is_file($coreStoredPath)) {
                return back()->withInput()->with('error', 'Core não encontrado para ' . ((string) ($cfg['label'] ?? strtoupper($console))) . '. Faça upload uma vez na seção "Biblioteca de Cores".');
            }

            $coreLocal = $tmpRoot . '/core.nro';
            if (!@copy($coreStoredPath, $coreLocal)) {
                return back()->withInput()->with('error', 'Falha ao preparar core local para build.');
            }

            $iconLocal = null;
            if ($request->hasFile('icon_file') && $request->file('icon_file')->isValid()) {
                $iconExt = strtolower((string) $request->file('icon_file')->getClientOriginalExtension());
                $iconLocal = $tmpRoot . '/icon.' . ($iconExt !== '' ? $iconExt : 'png');
                $request->file('icon_file')->move(dirname($iconLocal), basename($iconLocal));
            } else {
                $iconUrl = trim((string) ($data['icon_url'] ?? ''));
                if ($iconUrl !== '') {
                    try {
                        $resp = Http::timeout(15)->get($iconUrl);
                        if ($resp->successful()) {
                            $bytes = $resp->body();
                            if (is_string($bytes) && $bytes !== '') {
                                $iconLocal = $tmpRoot . '/icon.jpg';
                                file_put_contents($iconLocal, $bytes);
                            }
                        }
                    } catch (\Throwable) {
                        // optional icon fallback, ignore failures
                    }
                }
            }
            $coreSdmcPath = '/retroarch/cores/' . basename($coreStoredPath);
            if ($coreSdmcPath === '/') {
                return back()->withInput()->with('error', 'Configuração de core_sdmc_path inválida para o console selecionado.');
            }
            $romSdmcPath = trim((string) ($data['rom_sdmc_path'] ?? ''));
            if ($romSdmcPath === '' && $request->hasFile('rom_file') && $request->file('rom_file')->isValid()) {
                $romFileName = $this->sanitizeFilename((string) $request->file('rom_file')->getClientOriginalName());
                $romDir = $this->normalizeSdmcPath((string) ($cfg['rom_dir'] ?? '/roms/' . $console));
                $romSdmcPath = rtrim($romDir, '/') . '/' . $romFileName;
            }
            $romSdmcPath = $this->normalizeSdmcPath($romSdmcPath);
            if ($romSdmcPath === '/') {
                return back()->withInput()->with('error', 'Informe o caminho da ROM no SD ou envie um arquivo ROM.');
            }
            if (!$request->hasFile('rom_file') || !$request->file('rom_file')->isValid()) {
                return back()->withInput()->with('error', 'Envio da ROM é obrigatório para o fluxo injector.');
            }

            $command = [
                'nton',
                'build',
                $coreLocal,
                '--sdmc',
                $coreSdmcPath,
                '--rom',
                $romSdmcPath,
            ];

            $name = trim((string) ($data['forwarder_name'] ?? ''));
            if ($name !== '') {
                $command[] = '--name';
                $command[] = $name;
            }

            $publisher = trim((string) ($data['forwarder_publisher'] ?? ''));
            if ($publisher !== '') {
                $command[] = '--publisher';
                $command[] = $publisher;
            }

            $titleId = $this->resolveOrGenerateForwarderTitleId(
                consoleSlug: $console,
                consoleLabel: (string) ($cfg['label'] ?? strtoupper($console)),
                forwarderName: trim((string) ($data['forwarder_name'] ?? '')),
                romSdmcPath: $romSdmcPath
            );
            $command[] = '--id';
            $command[] = $titleId;

            if ($iconLocal) {
                $command[] = '--icon';
                $command[] = $iconLocal;
            }

            $process = new Process($command, $tmpRoot, null, null, 300);
            $process->run();

            if (!$process->isSuccessful()) {
                $error = trim($process->getErrorOutput() . "\n" . $process->getOutput());
                return back()->withInput()->with('error', 'Falha ao gerar forwarder: ' . ($error !== '' ? $error : 'erro desconhecido'));
            }

            $generated = glob($tmpRoot . '/*.nsp') ?: [];
            if ($generated === []) {
                return back()->withInput()->with('error', 'NTON finalizou, mas não gerou arquivo .nsp.');
            }

            usort($generated, static fn (string $a, string $b): int => ((int) @filesize($b)) <=> ((int) @filesize($a)));
            $nspPath = $generated[0];

            $b2Key = "games/{$titleId}/base/{$titleId}.nsp";
            $romFilename = $this->sanitizeFilename((string) $request->file('rom_file')->getClientOriginalName());
            $romB2Key = "games/{$titleId}/roms/{$romFilename}";

            $stream = @fopen($nspPath, 'rb');
            if (!is_resource($stream)) {
                return back()->withInput()->with('error', 'Não foi possível abrir o NSP gerado para enviar ao B2.');
            }

            try {
                Storage::disk('b2')->put($b2Key, $stream, [
                    'visibility' => 'private',
                    'ContentType' => 'application/octet-stream',
                ]);
            } finally {
                fclose($stream);
            }
            $romStream = @fopen($request->file('rom_file')->getRealPath(), 'rb');
            if (!is_resource($romStream)) {
                return back()->withInput()->with('error', 'Não foi possível abrir ROM enviada para publicar no B2.');
            }
            try {
                Storage::disk('b2')->put($romB2Key, $romStream, [
                    'visibility' => 'private',
                    'ContentType' => 'application/octet-stream',
                ]);
            } finally {
                fclose($romStream);
            }

            $resolvedName = trim((string) ($data['forwarder_name'] ?? ''));
            if ($resolvedName === '') {
                $resolvedName = pathinfo(basename($romSdmcPath), PATHINFO_FILENAME) ?: ('Forwarder ' . $titleId);
            }
            $nspSize = (int) (@filesize($nspPath) ?: 0);
            $forwarderDescription = sprintf(
                'auto:npshop-retroarch-forwarder;rom=%s;core=%s;rom_b2=%s',
                $romSdmcPath,
                $coreSdmcPath,
                $romB2Key
            );
            Forwarder::query()->updateOrCreate(
                ['id' => $titleId],
                [
                    'name' => $resolvedName,
                    'console' => (string) ($cfg['label'] ?? strtoupper($console)),
                    'description' => $forwarderDescription,
                    'size_bytes' => $nspSize,
                ]
            );

            $ownerUserId = (int) (nps_resolve_backend_owner_user([], false)?->id ?? 0);
            if ($ownerUserId <= 0) {
                throw new \RuntimeException('Nenhum usuário disponível para persistir o forwarder.');
            }
            $consoleLabel = (string) ($cfg['label'] ?? strtoupper($console));
            $defaultBanner = "site/images/{$titleId}.jpg";
            $defaultIcon = "site/images/{$titleId}_icon.jpg";

            /** @var Game|null $gameRow */
            $gameRow = Game::withTrashed()
                ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleId])
                ->first();

            if ($gameRow) {
                $gameRow->fill([
                    'titleid' => $titleId,
                    'title' => $resolvedName,
                    'console' => $consoleLabel,
                    'fileSize' => (string) $nspSize,
                    'shared' => 1,
                    'status' => 'active',
                    'user_id' => $ownerUserId,
                    'storage_provider' => 'b2',
                    'image' => $gameRow->image ?: $defaultIcon,
                    'banner' => $gameRow->banner ?: $defaultBanner,
                ]);
                $gameRow->url = $b2Key;
                $gameRow->filename = basename($b2Key);
                $gameRow->deleted_at = null;
                $gameRow->save();
            } else {
                $newGame = new Game();
                $newGame->fill([
                    'titleid' => $titleId,
                    'title' => $resolvedName,
                    'console' => $consoleLabel,
                    'fileSize' => (string) $nspSize,
                    'shared' => 1,
                    'status' => 'active',
                    'user_id' => $ownerUserId,
                    'storage_provider' => 'b2',
                    'image' => $defaultIcon,
                    'banner' => $defaultBanner,
                ]);
                $newGame->url = $b2Key;
                $newGame->filename = basename($b2Key);
                $newGame->save();
            }

            return back()->with('success', 'Injector + Forwarder gerado. NSP: ' . $b2Key . ' | ROM: ' . $romB2Key);
        } finally {
            $this->deletePath($tmpRoot);
        }
    }

    private function coreStorageDir(): string
    {
        return storage_path('app/retroarch_forwarder/cores');
    }

    private function resolveInstalledCoreForConsole(string $consoleSlug): array
    {
        $cfg = (array) (config("retroarch-forwarder.consoles.{$consoleSlug}") ?? []);
        $match = strtolower(trim((string) ($cfg['core_match'] ?? '')));
        $coreDir = $this->coreStorageDir();
        if (!is_dir($coreDir) || $match === '') {
            return ['path' => null];
        }

        $exact = $coreDir . '/' . $match;
        if (is_file($exact)) {
            return ['path' => $exact];
        }

        $files = glob($coreDir . '/*.nro') ?: [];
        foreach ($files as $f) {
            if (str_contains(strtolower(basename($f)), $match)) {
                return ['path' => $f];
            }
        }

        return ['path' => null];
    }

    private function resolveOrGenerateForwarderTitleId(
        string $consoleSlug,
        string $consoleLabel,
        string $forwarderName,
        string $romSdmcPath
    ): string {
        $normalizedRomPath = $this->normalizeSdmcPath($romSdmcPath);
        $normalizedName = trim($forwarderName);

        $matchByDescription = Forwarder::query()
            ->where('description', 'like', '%;rom=' . $normalizedRomPath . ';%')
            ->orWhere('description', 'like', '%;rom=' . $normalizedRomPath)
            ->orderByDesc('updated_at')
            ->value('id');
        if (is_string($matchByDescription) && preg_match('/^05[A-F0-9]{14}$/', strtoupper($matchByDescription)) === 1) {
            return strtoupper($matchByDescription);
        }

        if ($normalizedName !== '') {
            $gameTitleId = Game::query()
                ->whereRaw('UPPER(TRIM(title)) = ?', [Str::upper($normalizedName)])
                ->whereRaw("UPPER(TRIM(titleid)) LIKE '05%'")
                ->orderByDesc('updated_at')
                ->value('titleid');
            if (is_string($gameTitleId) && preg_match('/^05[A-F0-9]{14}$/', strtoupper($gameTitleId)) === 1) {
                return strtoupper($gameTitleId);
            }

            $forwarderByName = Forwarder::query()
                ->whereRaw('UPPER(TRIM(name)) = ?', [Str::upper($normalizedName)])
                ->whereRaw('UPPER(TRIM(console)) = ?', [Str::upper($consoleLabel)])
                ->orderByDesc('updated_at')
                ->value('id');
            if (is_string($forwarderByName) && preg_match('/^05[A-F0-9]{14}$/', strtoupper($forwarderByName)) === 1) {
                return strtoupper($forwarderByName);
            }
        }

        for ($i = 0; $i < 100; $i++) {
            $candidate = '05' . strtoupper(bin2hex(random_bytes(7)));
            $existsInForwarders = Forwarder::query()->where('id', $candidate)->exists();
            $existsInGames = Game::query()->whereRaw('UPPER(TRIM(titleid)) = ?', [$candidate])->exists();
            if (!$existsInForwarders && !$existsInGames) {
                return $candidate;
            }
        }

        throw new \RuntimeException('Não foi possível gerar TitleID único para forwarder.');
    }

    private function normalizeSdmcPath(string $path): string
    {
        $path = '/' . ltrim(trim(str_replace('\\', '/', $path)), '/');
        return preg_replace('#/+#', '/', $path) ?: $path;
    }

    private function normalizeRomDisplayName(string $value): string
    {
        $name = preg_replace('/[_\.]+/', ' ', trim($value)) ?? trim($value);
        $name = preg_replace('/\[[^\]]+\]|\([^\)]*?\d{4}[^\)]*?\)/', ' ', $name) ?? $name;
        $name = preg_replace('/\((USA|EUR|JPN|Europe|Japan|World|Rev[^)]*|Proto[^)]*|Beta[^)]*|En|Fr|De|Es|It|Pt-BR)[^)]*\)/i', ' ', $name) ?? $name;
        $name = preg_replace('/\bS[A-Z]{3}[-_ ]?\d{3,5}\b/i', ' ', $name) ?? $name;
        $name = preg_replace('/\b(v?\d+(\.\d+)?|Rev\s?[A-Z0-9]+)\b/i', ' ', $name) ?? $name;
        $name = preg_replace('/\s+/', ' ', $name) ?? $name;
        $name = trim($name);
        return $name !== '' ? $name : 'Unknown';
    }

    private function buildRomNameCandidates(string $romBaseName): array
    {
        $raw = trim($romBaseName);
        $normalized = $this->normalizeRomDisplayName($raw);
        $withoutTags = preg_replace('/\[[^\]]+\]|\([^\)]*\)/', ' ', $raw) ?? $raw;
        $withoutTags = preg_replace('/\bS[A-Z]{3}[-_ ]?\d{3,5}\b/i', ' ', $withoutTags) ?? $withoutTags;
        $withoutTags = preg_replace('/\b(v?\d+(\.\d+)?|Rev\s?[A-Z0-9]+)\b/i', ' ', $withoutTags) ?? $withoutTags;
        $withoutTags = preg_replace('/[_\.]+/', ' ', $withoutTags) ?? $withoutTags;
        $withoutTags = trim(preg_replace('/\s+/', ' ', $withoutTags) ?? $withoutTags);

        $dashToSpace = str_replace('-', ' ', $withoutTags);
        $dashToSpace = trim(preg_replace('/\s+/', ' ', $dashToSpace) ?? $dashToSpace);

        $items = array_values(array_filter([
            $normalized,
            $withoutTags,
            $dashToSpace,
            $raw,
        ], static fn ($v) => is_string($v) && trim($v) !== ''));

        $uniq = [];
        foreach ($items as $item) {
            $k = Str::upper(trim($item));
            if (!isset($uniq[$k])) {
                $uniq[$k] = trim($item);
            }
        }

        return array_values($uniq);
    }

    private function extractDiscSerialCode(string $value): ?string
    {
        if (preg_match('/\b((?:S|P)[A-Z]{3})[-_ ]?(\d{3,5})\b/i', $value, $m) !== 1) {
            return null;
        }
        return Str::upper($m[1]) . '-' . $m[2];
    }

    private function extractRomIdentifiers(string $value): array
    {
        $patterns = [
            '/\bS[A-Z]{3}[-_ ]?\d{3,5}\b/i',     // SLUS-01165
            '/\bNUS[-_ ]?[A-Z0-9]{3,8}\b/i',     // NUS-NSME-USA
            '/\bCUSA[-_ ]?\d{4,6}\b/i',          // PS4 style (caso exista em dumps)
            '/\bBLES[-_ ]?\d{4,6}\b/i',
            '/\bBLUS[-_ ]?\d{4,6}\b/i',
            '/\bT[-_ ]?\d{3,6}[A-Z]?\b/i',       // Sega catalog style
        ];
        $found = [];
        foreach ($patterns as $pattern) {
            $m = [];
            $matched = preg_match_all($pattern, $value, $m);
            if (!is_int($matched) || $matched <= 0) {
                continue;
            }
            foreach ((array) ($m[0] ?? []) as $raw) {
                $id = Str::upper(trim((string) $raw));
                $id = preg_replace('/[_ ]+/', '-', $id) ?: $id;
                if ($id !== '') {
                    $found[$id] = true;
                }
            }
        }

        return array_keys($found);
    }

    private function searchLocalRetroMetadata(array $candidateNames, string $consoleCode): ?array
    {
        $consoleAliases = $this->consoleAliasCodes($consoleCode);
        foreach ($candidateNames as $candidate) {
            $needle = trim((string) $candidate);
            if ($needle === '') {
                continue;
            }

            $row = RetroGameMetadata::query()
                ->whereRaw('LOWER(TRIM(normalized_name)) = ?', [Str::lower($needle)])
                ->where(function ($q) use ($consoleAliases) {
                    foreach ($consoleAliases as $alias) {
                        $q->orWhereRaw('LOWER(TRIM(console_code)) = ?', [$alias]);
                    }
                })
                ->orderByDesc('updated_at')
                ->first(['normalized_name', 'cover_url', 'publisher']);

            if (!$row) {
                $row = RetroGameMetadata::query()
                    ->where('normalized_name', 'like', '%' . $needle . '%')
                    ->where(function ($q) use ($consoleAliases) {
                        foreach ($consoleAliases as $alias) {
                            $q->orWhereRaw('LOWER(TRIM(console_code)) = ?', [$alias]);
                        }
                    })
                    ->orderByDesc('updated_at')
                    ->first(['normalized_name', 'cover_url', 'publisher']);
            }

            if ($row) {
                return [
                    'name' => (string) ($row->normalized_name ?? $needle),
                    'cover_url' => (string) ($row->cover_url ?? ''),
                    'publisher' => (string) ($row->publisher ?? ''),
                ];
            }
        }

        return null;
    }

    private function consoleAliasCodes(string $consoleCode): array
    {
        $code = Str::lower(trim($consoleCode));
        $map = [
            'gbc' => ['gbc', 'gb'],
            'gb' => ['gb', 'gbc'],
            'md' => ['md', 'megadrive', 'genesis'],
            'sms' => ['sms', 'gg'],
            'psx' => ['psx', 'ps1'],
            'ws' => ['ws', 'wsc'],
            'ngp' => ['ngp', 'ngpc', 'ngc'],
            'pce' => ['pce', 'tg16'],
            'atari2600' => ['atari2600', 'a26'],
            'atari5200' => ['atari5200', 'a52'],
        ];
        $aliases = $map[$code] ?? [$code];
        return array_values(array_unique(array_map(static fn ($v) => Str::lower(trim((string) $v)), $aliases)));
    }

    private function sanitizeFilename(string $filename): string
    {
        $base = trim(basename(str_replace('\\', '/', $filename)));
        $base = preg_replace('/[^A-Za-z0-9\\-_.()\\[\\] ]+/', '_', $base) ?: $base;
        $base = trim(preg_replace('/\\s+/', ' ', $base) ?: $base);
        if ($base === '' || $base === '.' || $base === '..') {
            $base = 'rom.bin';
        }
        return mb_substr($base, 0, 180);
    }

    private function searchIgdbByName(string $name, string $consoleCode): ?array
    {
        $clientId = trim((string) config('services.igdb.client_id'));
        $clientSecret = trim((string) config('services.igdb.client_secret'));
        if ($clientId === '' || $clientSecret === '' || trim($name) === '') {
            return null;
        }

        $token = Cache::remember('igdb_access_token', now()->addMinutes(50), function () use ($clientId, $clientSecret) {
            try {
                $resp = Http::asForm()->timeout(12)->post('https://id.twitch.tv/oauth2/token', [
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                    'grant_type' => 'client_credentials',
                ]);
                if (!$resp->successful()) {
                    return null;
                }
                return (string) ($resp->json('access_token') ?? '');
            } catch (\Throwable) {
                return null;
            }
        });
        if (!is_string($token) || $token === '') {
            return null;
        }

        $platformFilter = $this->igdbPlatformIdFilter($consoleCode);

        $query = "fields name,cover.image_id,involved_companies.company.name,involved_companies.publisher; search \"" . addslashes($name) . "\"; ";
        if ($platformFilter !== '') {
            $query .= "where platforms = ({$platformFilter}); ";
        }
        $query .= 'limit 1;';

        try {
            $resp = Http::withHeaders([
                'Client-ID' => $clientId,
                'Authorization' => 'Bearer ' . $token,
                'Accept' => 'application/json',
            ])->timeout(15)->post('https://api.igdb.com/v4/games', $query);
            if (!$resp->successful()) {
                return null;
            }
            $arr = $resp->json();
            if (!is_array($arr) || empty($arr[0]) || !is_array($arr[0])) {
                return null;
            }
            $g = $arr[0];
            $cover = null;
            $coverId = (string) data_get($g, 'cover.image_id', '');
            if ($coverId !== '') {
                $cover = "https://images.igdb.com/igdb/image/upload/t_cover_big/{$coverId}.jpg";
            }
            $publisher = null;
            $companies = data_get($g, 'involved_companies', []);
            if (is_array($companies)) {
                foreach ($companies as $company) {
                    if (!is_array($company)) {
                        continue;
                    }
                    if (($company['publisher'] ?? false) === true) {
                        $publisherName = trim((string) data_get($company, 'company.name', ''));
                        if ($publisherName !== '') {
                            $publisher = $publisherName;
                            break;
                        }
                    }
                }
            }
            return [
                'name' => (string) ($g['name'] ?? $name),
                'cover_url' => $cover,
                'publisher' => $publisher,
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    private function isNtonInstalled(): bool
    {
        $process = new Process(['sh', '-lc', 'command -v nton >/dev/null 2>&1']);
        $process->run();

        return $process->isSuccessful();
    }

    private function igdbPlatformIdFilter(string $consoleCode): string
    {
        $code = Str::lower(trim($consoleCode));
        $map = [
            'nes' => [18],
            'snes' => [19],
            'n64' => [4],
            'gb' => [33],
            'gbc' => [22],
            'gba' => [24],
            'nds' => [20],
            '3ds' => [37],
            'psx' => [7],
            'psp' => [38],
            'md' => [29],
            'sms' => [64],
            'gg' => [35],
            'saturn' => [32],
            'dreamcast' => [23],
            'atari2600' => [59],
            'atari5200' => [66],
            'lynx' => [61],
            'vb' => [87],
            'ws' => [123],
            'ngp' => [119],
            'pce' => [86],
            'arcade' => [6],
            'neogeo' => [12],
        ];
        $ids = $map[$code] ?? [];
        if ($ids === []) {
            return '';
        }
        return implode(',', array_map(static fn ($v) => (string) ((int) $v), $ids));
    }

    private function isPsxConsole(string $consoleCode): bool
    {
        $v = Str::lower(trim($consoleCode));
        return in_array($v, ['psx', 'ps1'], true);
    }

    private function isMostlyIdentifierString(string $value): bool
    {
        $v = trim($value);
        if ($v === '') {
            return true;
        }
        if (preg_match('/^[A-Z]{3,6}[-_ ]?\d{3,6}$/i', $v) === 1) {
            return true;
        }
        return strlen(preg_replace('/[^A-Za-z]/', '', $v) ?? '') < 4;
    }

    private function lookupPsxDatacenterBySerial(string $serial): ?array
    {
        $serial = Str::upper(trim($serial));
        if ($serial === '') {
            return null;
        }

        return Cache::remember('psxdc_serial_' . $serial, now()->addDays(7), function () use ($serial) {
            $listUrl = $this->psxDatacenterListUrlForSerial($serial);
            if ($listUrl === null) {
                return null;
            }

            try {
                $resp = Http::timeout(20)->get($listUrl);
                if (!$resp->successful()) {
                    return null;
                }
                $html = (string) $resp->body();
                $serialQuoted = preg_quote($serial, '/');
                $pattern = '/href="([^"]+)"[^>]*>INFO<\/a><\/td>\s*<td[^>]*>\s*' . $serialQuoted . '\s*<\/td>\s*<td[^>]*>\s*&nbsp;([^<]+)/is';
                if (preg_match($pattern, $html, $m) !== 1) {
                    return null;
                }

                $relativeInfoHref = trim((string) ($m[1] ?? ''));
                $title = trim(html_entity_decode((string) ($m[2] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($title === '') {
                    $title = $serial;
                }

                $publisher = null;
                $coverUrl = null;
                if ($relativeInfoHref !== '') {
                    $infoUrl = 'https://psxdatacenter.com/' . ltrim($relativeInfoHref, '/');
                    $detail = Http::timeout(20)->get($infoUrl);
                    if ($detail->successful()) {
                        $detailHtml = (string) $detail->body();
                        if (preg_match('/Publisher\s*<\/[^>]+>\s*([^<]+)/i', $detailHtml, $pm) === 1) {
                            $publisher = trim(html_entity_decode((string) ($pm[1] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                        }
                        if (preg_match('/<meta[^>]+property="og:image"[^>]+content="([^"]+)"/i', $detailHtml, $im) === 1) {
                            $coverUrl = trim((string) ($im[1] ?? ''));
                        }
                    }
                }

                return [
                    'name' => $title,
                    'publisher' => $publisher,
                    'cover_url' => $coverUrl,
                ];
            } catch (\Throwable) {
                return null;
            }
        });
    }

    private function psxDatacenterListUrlForSerial(string $serial): ?string
    {
        $prefix = Str::upper(substr($serial, 0, 4));
        $map = [
            'SLUS' => 'https://psxdatacenter.com/ulist.html',
            'SCUS' => 'https://psxdatacenter.com/ulist.html',
            'SLES' => 'https://psxdatacenter.com/elist.html',
            'SCES' => 'https://psxdatacenter.com/elist.html',
            'SLPS' => 'https://psxdatacenter.com/jlist.html',
            'SCPS' => 'https://psxdatacenter.com/jlist.html',
            'SLPM' => 'https://psxdatacenter.com/jlist.html',
            'PAPX' => 'https://psxdatacenter.com/plist.html',
        ];

        return $map[$prefix] ?? null;
    }

    private function deletePath(?string $path): void
    {
        if (!$path || !file_exists($path)) {
            return;
        }

        if (is_file($path) || is_link($path)) {
            @unlink($path);
            return;
        }

        $items = @scandir($path);
        if (!is_array($items)) {
            @rmdir($path);
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $this->deletePath($path . DIRECTORY_SEPARATOR . $item);
        }

        @rmdir($path);
    }
}
