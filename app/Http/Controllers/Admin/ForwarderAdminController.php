<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Forwarder;
use App\Models\Game;
use App\Services\Storage\B2StorageProvider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ForwarderAdminController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $filter = strtolower(trim((string) $request->query('filter', '')));
        if (!in_array($filter, ['incomplete', 'complete', 'no_image'], true)) {
            $filter = '';
        }

        $query = Forwarder::query();
        if ($q !== '') {
            $like = '%' . str_replace('%', '\\%', $q) . '%';
            $query->where(function ($sub) use ($like) {
                $sub->where('id', 'like', $like)
                    ->orWhere('name', 'like', $like)
                    ->orWhere('console', 'like', $like)
                    ->orWhere('region', 'like', $like);
            });
        }

        if ($filter === 'incomplete') {
            $query->where(function ($sub) {
                $sub->whereRaw("TRIM(COALESCE(name, '')) = ''")
                    ->orWhereRaw("TRIM(COALESCE(console, '')) = ''")
                    ->orWhereRaw("TRIM(COALESCE(icon_url, '')) = ''")
                    ->orWhereRaw("TRIM(COALESCE(description, '')) = ''")
                    ->orWhereRaw("TRIM(COALESCE(region, '')) = ''")
                    ->orWhereRaw('COALESCE(size_bytes, 0) <= 0');
            });
        } elseif ($filter === 'complete') {
            $query->whereRaw("TRIM(COALESCE(name, '')) <> ''")
                ->whereRaw("TRIM(COALESCE(console, '')) <> ''")
                ->whereRaw("TRIM(COALESCE(icon_url, '')) <> ''")
                ->whereRaw("TRIM(COALESCE(description, '')) <> ''")
                ->whereRaw("TRIM(COALESCE(region, '')) <> ''")
                ->whereRaw('COALESCE(size_bytes, 0) > 0');
        } elseif ($filter === 'no_image') {
            $query->whereRaw("TRIM(COALESCE(icon_url, '')) = ''");
        }

        $forwarders = $query
            ->select('forwarders.*')
            ->selectRaw(
                '(' .
                "CASE WHEN TRIM(COALESCE(name, '')) = '' THEN 1 ELSE 0 END + " .
                "CASE WHEN TRIM(COALESCE(console, '')) = '' THEN 1 ELSE 0 END + " .
                "CASE WHEN TRIM(COALESCE(icon_url, '')) = '' THEN 1 ELSE 0 END + " .
                "CASE WHEN TRIM(COALESCE(description, '')) = '' THEN 1 ELSE 0 END + " .
                "CASE WHEN TRIM(COALESCE(region, '')) = '' THEN 1 ELSE 0 END + " .
                "CASE WHEN COALESCE(size_bytes, 0) <= 0 THEN 1 ELSE 0 END" .
                ') as missing_meta_score'
            )
            ->orderByDesc('missing_meta_score')
            ->orderByDesc('updated_at')
            ->orderBy('id')
            ->paginate(40)
            ->withQueryString();

        $titleIds = $forwarders->pluck('id')->filter()->unique()->values()->all();
        $gamesCountByTitleId = [];
        if ($titleIds !== []) {
            $gamesCountByTitleId = Game::query()
                ->whereIn(DB::raw('UPPER(TRIM(titleid))'), $titleIds)
                ->selectRaw('UPPER(TRIM(titleid)) as tid, COUNT(*) as aggregate')
                ->groupBy('tid')
                ->pluck('aggregate', 'tid')
                ->toArray();
        }

        return view('admin.catalog.forwarders.index', [
            'forwarders' => $forwarders,
            'q' => $q,
            'filter' => $filter,
            'gamesCountByTitleId' => $gamesCountByTitleId,
        ]);
    }

    public function create()
    {
        return view('admin.catalog.forwarders.form', [
            'forwarder' => new Forwarder(),
            'isEdit' => false,
        ]);
    }

    public function store(Request $request, B2StorageProvider $b2): RedirectResponse
    {
        $payload = $this->validatePayload($request, false);

        $forwarder = new Forwarder();
        $forwarder->id = strtoupper(trim((string) $payload['id']));
        $this->fillForwarder($forwarder, $payload);

        $uploadedImage = $this->handleImageUpload($request, $b2, $forwarder->id);
        if (is_array($uploadedImage) && !empty($uploadedImage['icon_url'])) {
            $forwarder->icon_url = (string) $uploadedImage['icon_url'];
        }

        $forwarder->save();
        $this->syncGameByTitleId($forwarder, $uploadedImage);

        return redirect()
            ->route('admin.catalog.forwarders.index')
            ->with('success', 'Forwarder criado com sucesso.');
    }

    public function edit(string $id)
    {
        $forwarder = Forwarder::query()->findOrFail(strtoupper(trim($id)));

        return view('admin.catalog.forwarders.form', [
            'forwarder' => $forwarder,
            'isEdit' => true,
        ]);
    }

    public function update(Request $request, string $id, B2StorageProvider $b2): RedirectResponse
    {
        $forwarder = Forwarder::query()->findOrFail(strtoupper(trim($id)));
        $payload = $this->validatePayload($request, true);

        $this->fillForwarder($forwarder, $payload);

        $uploadedImage = $this->handleImageUpload($request, $b2, $forwarder->id);
        if (is_array($uploadedImage) && !empty($uploadedImage['icon_url'])) {
            $forwarder->icon_url = (string) $uploadedImage['icon_url'];
        }

        $forwarder->save();
        $this->syncGameByTitleId($forwarder, $uploadedImage);

        return redirect()
            ->route('admin.catalog.forwarders.index')
            ->with('success', 'Forwarder atualizado com sucesso.');
    }

    public function destroy(string $id): RedirectResponse
    {
        $forwarder = Forwarder::query()->findOrFail(strtoupper(trim($id)));
        $forwarder->delete();

        return redirect()
            ->route('admin.catalog.forwarders.index')
            ->with('success', 'Forwarder removido com sucesso.');
    }

    public function reapply(string $id): RedirectResponse
    {
        $forwarder = Forwarder::query()->findOrFail(strtoupper(trim($id)));
        $updatedGames = $this->syncGameByTitleId($forwarder, null);

        return redirect()
            ->route('admin.catalog.forwarders.index')
            ->with('success', "Metadados reaplicados para {$updatedGames} jogo(s) vinculados ao TitleID {$forwarder->id}.");
    }

    private function validatePayload(Request $request, bool $isEdit): array
    {
        $idRules = $isEdit
            ? ['nullable', 'string', 'size:16', 'regex:/^[A-Fa-f0-9]{16}$/']
            : ['required', 'string', 'size:16', 'regex:/^[A-Fa-f0-9]{16}$/'];

        return $request->validate([
            'id' => $idRules,
            'name' => ['required', 'string', 'max:255'],
            'console' => ['nullable', 'string', 'max:120'],
            'region' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:4000'],
            'size_bytes' => ['nullable', 'integer', 'min:0'],
            'icon_url' => ['nullable', 'url', 'max:1024'],
            'icon_file' => ['nullable', 'image', 'max:10240'],
        ]);
    }

    private function fillForwarder(Forwarder $forwarder, array $payload): void
    {
        $forwarder->name = trim((string) ($payload['name'] ?? ''));
        $forwarder->console = trim((string) ($payload['console'] ?? '')) ?: null;
        $forwarder->region = trim((string) ($payload['region'] ?? '')) ?: null;
        $forwarder->description = trim((string) ($payload['description'] ?? '')) ?: null;
        $forwarder->size_bytes = array_key_exists('size_bytes', $payload) && $payload['size_bytes'] !== null
            ? (int) $payload['size_bytes']
            : null;

        $manualIconUrl = trim((string) ($payload['icon_url'] ?? ''));
        if ($manualIconUrl !== '') {
            $forwarder->icon_url = $manualIconUrl;
        }
    }

    private function handleImageUpload(Request $request, B2StorageProvider $b2, string $titleId): ?array
    {
        if (!$request->hasFile('icon_file')) {
            return null;
        }

        $file = $request->file('icon_file');
        if (!$file || !$file->isValid()) {
            return null;
        }

        $extension = strtolower((string) ($file->getClientOriginalExtension() ?: 'jpg'));
        if (!in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp'], true)) {
            $extension = 'jpg';
        }

        $tmpPath = (string) $file->getRealPath();
        if ($tmpPath === '' || !is_file($tmpPath)) {
            return null;
        }

        $coverPath = "site/images/{$titleId}.{$extension}";
        $iconPath = "site/images/{$titleId}_icon.{$extension}";

        if (!$b2->uploadLocalFile($tmpPath, $coverPath)) {
            throw new \RuntimeException('Falha ao enviar imagem de capa para B2.');
        }

        $b2->uploadLocalFile($tmpPath, $iconPath);

        return [
            'icon_url' => $b2->generateCdnUrl($iconPath, 157680000),
            'cover_url' => $b2->generateCdnUrl($coverPath, 157680000),
        ];
    }

    private function syncGameByTitleId(Forwarder $forwarder, ?array $uploadedImage = null): int
    {
        $titleId = strtoupper(trim((string) $forwarder->id));
        if ($titleId === '') {
            return 0;
        }

        $updates = [
            'title' => $forwarder->name,
            'console' => $this->normalizeGameConsole($forwarder->console),
        ];

        $coverUrl = null;
        if (is_array($uploadedImage) && !empty($uploadedImage['cover_url'])) {
            $coverUrl = (string) $uploadedImage['cover_url'];
        } else {
            $coverUrl = $this->resolveCoverUrlFromForwarderIcon((string) ($forwarder->icon_url ?? ''));
        }

        if ($coverUrl) {
            $updates['image'] = $coverUrl;
            $updates['banner'] = $coverUrl;
        }

        return (int) Game::query()
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleId])
            ->update($updates);
    }

    private function resolveCoverUrlFromForwarderIcon(string $iconUrl): ?string
    {
        $iconUrl = trim($iconUrl);
        if ($iconUrl === '') {
            return null;
        }

        $path = (string) parse_url($iconUrl, PHP_URL_PATH);
        if ($path === '') {
            return null;
        }

        $coverPath = preg_replace('/_icon(\.[a-z0-9]+)$/i', '$1', ltrim($path, '/'));
        $coverPath = is_string($coverPath) ? trim($coverPath) : '';
        if ($coverPath === '') {
            return null;
        }

        try {
            return app(B2StorageProvider::class)->generateCdnUrl($coverPath, 157680000);
        } catch (\Throwable) {
            return null;
        }
    }

    private function normalizeGameConsole(?string $forwarderConsole): string
    {
        $code = strtolower(trim((string) $forwarderConsole));
        if ($code === '') {
            return 'Retro';
        }

        $map = [
            'nes' => 'NES',
            'snes' => 'SNES',
            'n64' => 'Nintendo 64',
            'gb' => 'Game Boy',
            'gbc' => 'Game Boy Color',
            'gba' => 'Game Boy Advance',
            'nds' => 'Nintendo DS',
            '3ds' => 'Nintendo 3DS',
            'psx' => 'PlayStation',
            'ps1' => 'PlayStation',
            'psp' => 'PlayStation Portable',
            'saturn' => 'Sega Saturn',
            'dreamcast' => 'Dreamcast',
            'sms' => 'Master System',
            'megadrive' => 'Mega Drive',
            'genesis' => 'Mega Drive',
            'gg' => 'Game Gear',
            'ngeo' => 'Neo Geo',
            'tg16' => 'TurboGrafx-16',
            'c64' => 'Commodore 64',
        ];

        return $map[$code] ?? (Str::length($forwarderConsole ?? '') <= 40 ? (string) $forwarderConsole : 'Retro');
    }
}
