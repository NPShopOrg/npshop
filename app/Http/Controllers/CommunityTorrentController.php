<?php

namespace App\Http\Controllers;

use App\Models\GameTorrent;
use App\Services\Torrent\TorrentBatchImporter;
use App\Services\UserBadgeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Envio de torrent ABERTO à comunidade.
 *
 * Diferenças deliberadas para o painel admin (Admin\GameTorrentController):
 *
 * - O usuário comum NÃO vê histórico, fila nem estado do catálogo. Ele envia e
 *   recebe uma confirmação com o resumo do próprio envio; a lista de torrents
 *   continua sendo assunto de admin.
 * - Mensagem de erro é genérica. O admin recebe a exception crua (útil para
 *   depurar); aqui isso vazaria caminho de arquivo e detalhe interno para
 *   qualquer pessoa logada.
 * - Teto de entradas por zip menor que o do admin.
 *
 * A validação é feita pelo SERVIDOR e é o que define "torrent validado": o
 * arquivo precisa ser bencode legítimo, não ser infohash duplicado e casar um
 * title-ID (nome do arquivo -> índice de metadados -> titledb). Só o que passa
 * nas três camadas entra no catálogo e conta para os selos de contribuição.
 */
class CommunityTorrentController extends Controller
{
    public function __construct(
        private readonly TorrentBatchImporter $batchImporter,
        private readonly UserBadgeService $badges,
    ) {
    }

    public function create(Request $request)
    {
        return view('community.torrents.create', [
            'validatedCount' => $this->validatedCountFor((int) $request->user()->id),
            'maxEntries' => $this->maxEntries(),
        ]);
    }

    public function store(Request $request)
    {
        $maxKb = $this->uploadLimitKb();

        $request->validate([
            // extensions: checa o NOME. O tipo real ainda é decidido por magic-byte
            // dentro do importer, então isto é só uma primeira barreira barata.
            'torrent_file' => "required|file|max:{$maxKb}|extensions:torrent,zip",
        ], [
            'torrent_file.required' => 'Escolha um arquivo .torrent ou um .zip com vários.',
            'torrent_file.extensions' => 'Só aceito .torrent ou .zip.',
            'torrent_file.max' => 'Arquivo grande demais (limite: ' . round($maxKb / 1024) . ' MB).',
        ]);

        $user = $request->user();
        $upload = $request->file('torrent_file');

        try {
            $rows = $this->batchImporter->importUpload(
                $upload->getRealPath(),
                $upload->getClientOriginalName(),
                $user->id,
                true,
                $this->maxEntries(),
            );
        } catch (\Throwable $e) {
            Log::warning('community_torrent_import_falhou', [
                'user_id' => $user->id,
                'file' => $upload->getClientOriginalName(),
                'erro' => $e->getMessage(),
            ]);

            return back()->withErrors([
                'torrent_file' => 'Não consegui ler esse arquivo. Confira se é um .torrent válido ou um .zip com torrents dentro.',
            ]);
        }

        $ok = 0;
        $jaTinha = 0;
        $semTitulo = 0;
        foreach ($rows as $row) {
            match ($row['status'] ?? '') {
                'ok' => $ok++,
                'aguardando' => $semTitulo++,
                'ignorado' => $semTitulo++,
                default => str_contains(mb_strtolower((string) ($row['message'] ?? '')), 'duplicad')
                    ? $jaTinha++
                    : $semTitulo++,
            };
        }

        Log::info('community_torrent_import', [
            'user_id' => $user->id,
            'enviados' => count($rows),
            'ok' => $ok,
            'duplicados' => $jaTinha,
            'sem_titulo' => $semTitulo,
        ]);

        // Os selos de contribuição são recalculados a partir da contagem de
        // torrents validados, então basta pedir o sync depois do import.
        if ($ok > 0) {
            $this->badges->syncForUser($user);
        }

        return back()->with('envio_resultado', [
            'ok' => $ok,
            'ja_tinha' => $jaTinha,
            'sem_titulo' => $semTitulo,
            'total' => count($rows),
            'validados_no_total' => $this->validatedCountFor((int) $user->id),
        ]);
    }

    /** Torrents deste usuário que passaram na validação e estão no catálogo. */
    private function validatedCountFor(int $userId): int
    {
        return GameTorrent::where('created_by', $userId)
            ->whereNotNull('published_at')
            ->whereHas('files')
            ->count();
    }

    private function maxEntries(): int
    {
        return (int) config('torrent.community_max_entries', 300);
    }

    /** Menor entre os dois limites do PHP — passar disso o request nem chega. */
    private function uploadLimitKb(): int
    {
        $toKb = static function (string $raw): int {
            $raw = trim($raw);
            if ($raw === '') {
                return 0;
            }
            $unit = strtolower(substr($raw, -1));
            $value = (int) $raw;

            return match ($unit) {
                'g' => $value * 1024 * 1024,
                'm' => $value * 1024,
                'k' => $value,
                default => (int) ($value / 1024),
            };
        };

        $limits = array_filter([
            $toKb((string) ini_get('upload_max_filesize')),
            $toKb((string) ini_get('post_max_size')),
        ]);

        return $limits === [] ? 8192 : (int) min($limits);
    }
}
