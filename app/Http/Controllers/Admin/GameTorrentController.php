<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GameTorrent;
use App\Services\Torrent\GameTorrentImporter;
use App\Services\Torrent\TorrentBatchImporter;
use App\Services\Torrent\TorrentCatalogPublisher;
use App\Services\Torrent\TorrentHealthChecker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Repositório de torrents do catálogo — o que o console baixa.
 *
 * Não confundir com Admin\TorrentController, que é o painel de INGESTÃO
 * (qBittorrent -> B2). Este aqui publica torrents para o console consumir.
 */
class GameTorrentController extends Controller
{
    public function index(Request $request)
    {
        $torrents = GameTorrent::query()
            ->with(['files' => fn ($q) => $q->orderBy('file_index')])
            ->withCount('files')
            ->when($request->query('q'), function ($query, $term) {
                $term = trim((string) $term);
                $query->where(function ($scope) use ($term) {
                    $scope->where('name', 'like', "%{$term}%")
                        ->orWhere('info_hash', 'like', "%{$term}%")
                        ->orWhereHas('files', fn ($f) => $f->where('title_id', 'like', "%{$term}%"));
                });
            })
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.game-torrents.index', compact('torrents'));
    }

    public function store(Request $request, GameTorrentImporter $importer, TorrentBatchImporter $batch)
    {
        // O teto real é o do PHP (upload_max_filesize / post_max_size), não um
        // número escolhido aqui: validar acima disso produziria "campo obrigatório"
        // em vez de "arquivo grande demais", porque o PHP descarta o upload antes
        // de o Laravel ver qualquer coisa.
        $maxKb = $this->effectiveUploadLimitKb();

        $request->validate([
            'torrent_file' => ['nullable', 'file', 'max:' . $maxKb],
            'magnet' => ['nullable', 'string', 'max:8000'],
            'publish' => ['nullable', 'boolean'],
        ], [
            'torrent_file.max' => sprintf(
                'O arquivo passa do limite de upload do servidor (%d MB). Divida o zip em partes.',
                intdiv($maxKb, 1024)
            ),
        ]);

        $magnet = trim((string) $request->input('magnet', ''));
        $hasFile = $request->hasFile('torrent_file');

        if (!$hasFile && $magnet === '') {
            return back()->withErrors(['torrent_file' => 'Envie um .torrent, um .zip de torrents, ou informe um magnet.'])->withInput();
        }
        if ($hasFile && $magnet !== '') {
            return back()->withErrors(['torrent_file' => 'Envie arquivo OU magnet, não os dois.'])->withInput();
        }

        try {
            if ($hasFile) {
                $upload = $request->file('torrent_file');

                // Um .torrent ou um zip com muitos: o lote processa cada um
                // isoladamente, então um arquivo ruim não derruba os outros.
                $rows = $batch->importUpload(
                    $upload->getRealPath(),
                    $upload->getClientOriginalName(),
                    $request->user()?->id,
                    $request->boolean('publish', true)
                );

                $ok = count(array_filter($rows, fn ($r) => $r['status'] === 'ok'));
                $erros = count(array_filter($rows, fn ($r) => $r['status'] === 'erro'));
                $ign = count(array_filter($rows, fn ($r) => $r['status'] === 'ignorado'));

                $resumo = sprintf(
                    '%d torrent(s) processado(s): %d publicado(s), %d ignorado(s), %d com erro. '
                    . 'Catálogo: %d jogo(s), %d update(s), %d DLC(s).',
                    count($rows), $ok, $ign, $erros,
                    array_sum(array_column($rows, 'games')),
                    array_sum(array_column($rows, 'updates')),
                    array_sum(array_column($rows, 'dlcs'))
                );

                return back()
                    ->with($erros > 0 || $ok === 0 ? 'warning' : 'success', $resumo)
                    ->with('import_rows', $rows);
            }

            $result = $importer->importFromMagnet($magnet, $request->user()?->id);

            return back()->with('warning', sprintf(
                'Magnet "%s" cadastrado, mas magnet não carrega a lista de arquivos: ele fica despublicado até você enviar o .torrent correspondente.',
                $result['torrent']->name
            ));
        } catch (\Throwable $e) {
            Log::warning('GameTorrent import falhou', ['error' => $e->getMessage()]);

            return back()->withErrors(['torrent_file' => $e->getMessage()])->withInput();
        }
    }

    /**
     * Serve o .torrent para o console.
     *
     * Público de propósito: o cliente no NRO busca por HTTP simples, sem header de
     * auth, e o conteúdo é comunitário por decisão do dono. Só entrega torrent
     * publicado — despublicado some da entrega junto com o catálogo.
     */
    public function download(int $id)
    {
        $torrent = GameTorrent::query()->visible()->findOrFail($id);

        if (!$torrent->torrent_path) {
            abort(404, 'torrent sem arquivo (cadastrado por magnet)');
        }

        $disk = Storage::disk($torrent->torrent_disk ?: 'local');
        if (!$disk->exists($torrent->torrent_path)) {
            abort(404, 'arquivo .torrent ausente no storage');
        }

        return response($disk->get($torrent->torrent_path), 200, [
            'Content-Type' => 'application/x-bittorrent',
            'Content-Disposition' => 'attachment; filename="' . $torrent->info_hash . '.torrent"',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    /**
     * Mede a saúde do swarm de UM torrent, sob demanda.
     *
     * Um por vez de propósito: cada checagem faz announce em vários trackers e
     * sonda peers, o que leva dezenas de segundos. Em massa é trabalho do
     * comando `nps:torrent-health`, não de um request web.
     */
    public function health(int $id, TorrentHealthChecker $checker)
    {
        $torrent = GameTorrent::findOrFail($id);

        try {
            $r = $checker->checkAndStore($torrent);
        } catch (\Throwable $e) {
            Log::warning('torrent_health_failed', ['id' => $id, 'error' => $e->getMessage()]);

            return back()->withErrors(['health' => 'Não consegui medir: ' . $e->getMessage()]);
        }

        $msg = sprintf(
            '%s: %d fonte(s) alcançável(is) de %d anunciada(s), %d seed(s), trackers %d/%d.',
            $torrent->name, $r['peers_connectable'], $r['peers_known'],
            $r['seeders'], $r['trackers_ok'], $r['trackers_tried']
        );
        if ($r['note'] !== '') {
            $msg .= ' ' . $r['note'] . '.';
        }

        return back()->with($r['peers_connectable'] > 0 ? 'success' : 'warning', $msg);
    }

    /** Menor entre upload_max_filesize e post_max_size, em KB. */
    private function effectiveUploadLimitKb(): int
    {
        $toKb = static function (string $v): int {
            $v = trim($v);
            if ($v === '' || $v === '-1') {
                return PHP_INT_MAX;
            }
            $unit = strtolower(substr($v, -1));
            $n = (int) $v;

            return match ($unit) {
                'g' => $n * 1024 * 1024,
                'm' => $n * 1024,
                'k' => $n,
                default => intdiv($n, 1024),
            };
        };

        return max(1, min(
            $toKb((string) ini_get('upload_max_filesize')),
            $toKb((string) ini_get('post_max_size'))
        ));
    }

    /**
     * Reprocessa o catálogo de um torrent já cadastrado.
     *
     * Serve para dois casos: torrent importado antes desta ferramenta existir (que
     * tem os arquivos mapeados mas nunca criou Game/Update/DLC) e rebusca de capa
     * quando a fonte de arte estava fora do ar na primeira tentativa.
     */
    public function republish(int $id, Request $request, TorrentCatalogPublisher $publisher)
    {
        $torrent = GameTorrent::with('files')->findOrFail($id);

        try {
            $r = $publisher->publish($torrent, $request->user()?->id);
        } catch (\Throwable $e) {
            Log::warning('GameTorrent republish falhou', ['id' => $id, 'error' => $e->getMessage()]);

            return back()->withErrors(['publish' => $e->getMessage()]);
        }

        return back()->with('success', sprintf(
            'Reprocessado: %d jogo(s), %d update(s), %d DLC(s), %d capa(s).',
            $r['games'], $r['updates'], $r['dlcs'], $r['artwork']
        ));
    }

    public function toggle(int $id)
    {
        $torrent = GameTorrent::findOrFail($id);

        // Publicar exige mapa de arquivos: sem ele o console não tem o que instalar.
        if (!$torrent->is_active && $torrent->files()->count() === 0) {
            return back()->withErrors(['publish' => 'Este torrent não tem arquivos mapeados; envie o .torrent antes de publicar.']);
        }

        $torrent->update([
            'is_active' => !$torrent->is_active,
            'published_at' => $torrent->is_active ? $torrent->published_at : ($torrent->published_at ?? now()),
        ]);

        return back()->with('success', $torrent->is_active ? 'Torrent publicado.' : 'Torrent despublicado.');
    }

    public function destroy(int $id)
    {
        $torrent = GameTorrent::findOrFail($id);

        if ($torrent->torrent_path) {
            Storage::disk($torrent->torrent_disk ?: 'local')->delete($torrent->torrent_path);
        }

        // game_torrent_files cai junto por cascadeOnDelete.
        $torrent->delete();

        return back()->with('success', 'Torrent removido do catálogo.');
    }
}
