<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HbModPack;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class HbModPackAdminController extends Controller
{
    public function index(Request $request): View
    {
        $titleIdFilter = nps_normalize_titleid((string) $request->query('titleid'));
        $bidFilter = $this->normalizeBuildId((string) $request->query('bid'));

        $query = HbModPack::query()->orderByDesc('published_at')->orderByDesc('id');

        if ($titleIdFilter !== null) {
            $query->where('base_title_id', $titleIdFilter);
        }

        if ($bidFilter !== null) {
            $query->where(function ($inner) use ($bidFilter) {
                $inner->whereJsonContains('target_build_ids', $bidFilter)
                    ->orWhereNull('target_build_ids');
            });
        }

        $packs = $query->paginate(30)->withQueryString();

        return view('admin.mod-packs.index', [
            'packs' => $packs,
            'titleIdFilter' => $titleIdFilter,
            'bidFilter' => $bidFilter,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'base_title_id' => ['required', 'string', 'size:16'],
            'version' => ['required', 'string', 'max:64'],
            'description' => ['nullable', 'string'],
            'target_build_ids' => ['nullable', 'string', 'max:4000'],
            'archive' => ['required', 'file', 'max:512000', 'mimes:zip', 'mimetypes:application/zip,application/x-zip-compressed,application/octet-stream'],
            'published_at' => ['nullable', 'date'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'archive.mimes' => 'Envie um arquivo .zip válido.',
        ]);

        $titleId = nps_normalize_titleid((string) $data['base_title_id']);
        if ($titleId === null) {
            return back()->withErrors([
                'base_title_id' => 'TitleID inválido. Use 16 caracteres hexadecimais.',
            ])->withInput();
        }

        $archive = $request->file('archive');
        if (!$archive || !$archive->isValid()) {
            return back()->withErrors([
                'archive' => 'Falha no upload do arquivo .zip.',
            ])->withInput();
        }

        $buildIds = $this->parseBuildIds((string) ($data['target_build_ids'] ?? ''));
        $slug = $this->generateUniqueSlug($titleId, (string) $data['version'], (string) $data['name']);

        $filename = strtolower($titleId) . '-' . Str::uuid()->toString() . '.zip';
        $directory = 'site/mods/' . strtolower($titleId);
        $storedPath = $directory . '/' . $filename;

        // Calcula o hash antes de enviar para o cloud storage
        $absoluteLocalPath = $archive->getRealPath();
        $hash = hash_file('sha256', $absoluteLocalPath) ?: null;

        $success = Storage::disk('b2')->putFileAs(
            $directory,
            $archive,
            $filename
        );

        if (!$success) {
            return back()->withErrors([
                'archive' => 'Não foi possível salvar o arquivo no B2.',
            ])->withInput();
        }

        HbModPack::query()->create([
            'slug' => $slug,
            'name' => trim((string) $data['name']),
            'base_title_id' => $titleId,
            'version' => trim((string) $data['version']),
            'description' => trim((string) ($data['description'] ?? '')) ?: null,
            'target_build_ids' => $buildIds === [] ? null : $buildIds,
            'files' => [[
                'name' => (string) $archive->getClientOriginalName(),
                'url' => $storedPath,
                'path' => $storedPath,
                'size_bytes' => (int) ($archive->getSize() ?? 0),
                'sha256' => $hash,
                'type' => 'zip',
            ]],
            'install_instructions' => [
                'Extrair o .zip na raiz do microSD.',
                'O pacote já deve vir no formato final (ex.: atmosphere/exefs_patches ou atmosphere/contents/<titleid>).',
            ],
            'manifest_sha256' => $hash,
            'is_active' => (bool) ($data['is_active'] ?? true),
            'published_at' => $data['published_at'] ?? now(),
            'created_by' => (int) optional($request->user())->id,
            'updated_by' => (int) optional($request->user())->id,
        ]);

        return redirect()
            ->route('admin.mod-packs.index')
            ->with('success', 'Mod pack cadastrado com sucesso.');
    }

    public function toggle(HbModPack $pack): RedirectResponse
    {
        $pack->update([
            'is_active' => !$pack->is_active,
            'updated_by' => (int) optional(request()->user())->id,
        ]);

        return redirect()
            ->route('admin.mod-packs.index')
            ->with('success', 'Status do mod pack atualizado.');
    }

    public function sync(Request $request): RedirectResponse
    {
        $disk = Storage::disk('b2');
        
        try {
            $files = $disk->allFiles('site/mods');
        } catch (\Throwable $e) {
            return back()->withErrors(['sync' => 'Erro ao conectar ao B2: ' . $e->getMessage()]);
        }

        $importedCount = 0;

        foreach ($files as $filePath) {
            if (!Str::endsWith(strtolower($filePath), '.zip')) {
                continue;
            }

            // Path esperado: site/mods/{titleid}/{filename}.zip
            $parts = explode('/', ltrim($filePath, '/'));
            if (count($parts) < 3) {
                continue;
            }

            // O TitleID deve estar na pasta logo após site/mods
            $titleId = strtoupper($parts[2]);
            if (preg_match('/^[0-9A-F]{16}$/', $titleId) !== 1) {
                continue;
            }

            $filename = basename($filePath);
            
            // Verifica se já existe um registro com este caminho exato nos files
            $exists = HbModPack::query()
                ->where('base_title_id', $titleId)
                ->where('files', 'LIKE', '%' . $filePath . '%')
                ->exists();

            if ($exists) {
                continue;
            }

            $version = '1.0.0';
            $name = str_replace('.zip', '', $filename);

            HbModPack::query()->create([
                'slug' => $this->generateUniqueSlug($titleId, $version, $name),
                'name' => $name,
                'base_title_id' => $titleId,
                'version' => $version,
                'description' => 'Importado via sincronização B2.',
                'files' => [[
                    'name' => $filename,
                    'url' => $filePath,
                    'path' => $filePath,
                    'size_bytes' => $disk->size($filePath),
                    'sha256' => null,
                    'type' => 'zip',
                ]],
                'install_instructions' => [
                    'Extrair o .zip na raiz do microSD.',
                ],
                'is_active' => true,
                'published_at' => now(),
                'created_by' => (int) optional($request->user())->id,
                'updated_by' => (int) optional($request->user())->id,
            ]);

            $importedCount++;
        }

        return redirect()
            ->route('admin.mod-packs.index')
            ->with('success', "Sincronização concluída. {$importedCount} novos pacotes importados.");
    }

    public function destroy(HbModPack $pack): RedirectResponse
    {
        $files = is_array($pack->files) ? $pack->files : [];
        foreach ($files as $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $path = ltrim((string) ($entry['path'] ?? ''), '/');
            if ($path !== '') {
                if (Storage::disk('b2')->exists($path)) {
                    Storage::disk('b2')->delete($path);
                } elseif (Storage::disk('public')->exists($path)) {
                    Storage::disk('public')->delete($path);
                }
            }
        }

        $pack->delete();

        return redirect()
            ->route('admin.mod-packs.index')
            ->with('success', 'Mod pack removido com sucesso.');
    }

    private function parseBuildIds(string $raw): array
    {
        return collect(preg_split('/[^A-Fa-f0-9]+/', strtoupper($raw)) ?: [])
            ->map(fn (string $item) => trim($item))
            ->filter(fn (string $item) => preg_match('/^[A-F0-9]{16}$/', $item) === 1)
            ->unique()
            ->values()
            ->all();
    }

    private function normalizeBuildId(string $value): ?string
    {
        $raw = strtoupper(trim($value));
        if ($raw === '') {
            return null;
        }

        if (preg_match('/([A-F0-9]{16})/', $raw, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }

    private function generateUniqueSlug(string $titleId, string $version, string $name): string
    {
        $base = Str::slug($name !== '' ? $name : $titleId);
        if ($base === '') {
            $base = strtolower($titleId);
        }

        $base = Str::limit($base, 80, '');
        $versionPart = Str::slug($version);
        $candidate = trim($base . '-' . ($versionPart !== '' ? $versionPart : 'v1'), '-');
        $candidate = Str::limit($candidate, 110, '');

        if (!HbModPack::query()->where('slug', $candidate)->exists()) {
            return $candidate;
        }

        do {
            $withSuffix = Str::limit($candidate, 100, '') . '-' . Str::lower(Str::random(8));
        } while (HbModPack::query()->where('slug', $withSuffix)->exists());

        return $withSuffix;
    }
}
