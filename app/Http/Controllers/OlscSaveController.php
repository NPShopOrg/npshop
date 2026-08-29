<?php

namespace App\Http\Controllers;

use App\Models\Save;
use App\Services\DeviceAuth;
use App\Services\Storage\B2StorageProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;

/**
 * OlscSaveController — cloud save NATIVO do Switch (NSO / daemon olsc) como perk PREMIUM.
 *
 * ADITIVO ao backup legível (SaveUploadController), que sobe pro GDrive/OneDrive DO usuário e
 * alimenta achievements/curadoria. Aqui o console faz o upload nativo (automático ao fechar o jogo)
 * pro nosso MITM (storage.hac.*.sata), que RELAY-eia o blob CIFRADO (SEK) opaco pra cá. O NPShop
 * provê o storage (B2) — é o valor-agregado premium.
 *
 * Relay OPACO: guardamos o blob cifrado + key_package e devolvemos no restore (mesmo device/console
 * decifra). NÃO deciframos (ver Fase 2 em OLSC_CLOUD_SAVE_RE.md). Reusa a tabela `saves`
 * (schema = save_data_archive) com provenance='nso_olsc', save_format='olsc_sek'.
 *
 * O MITM (server/olsc_save.js) fala a REST API da Nintendo e consolida um archive por commit; aqui
 * a superfície é simples: upload (1 POST no finish), latest/list/download (restore), delete.
 */
class OlscSaveController extends Controller
{
    private const PROVENANCE = 'nso_olsc';
    private const FORMAT = 'olsc_sek';
    private const DISK = 'b2';
    /** backup_origin gravado nas linhas — é o que o site usa pro selo "NSO". */
    public const ORIGIN = 'nso_olsc';
    /** Quantos archives reter por (user, title, save_data_index). NSO usa o mais novo; guardamos alguns. */
    private const KEEP_PER_SLOT = 3;

    public function __construct(private DeviceAuth $deviceAuth, private B2StorageProvider $b2)
    {
    }

    /**
     * Autoriza o device e exige premium. Retorna [user] ou uma JsonResponse de erro.
     */
    private function gate(Request $req)
    {
        $deviceId = strtoupper((string) $req->header('X-Device-ID', ''));
        if ($deviceId === '') {
            return response()->json(['error' => 'missing_device_id'], 400);
        }

        $user = null;

        // Caminho INTERNO confiável: o MITM/local relay em localhost fala em nome do console —
        // o console não consegue o handshake completo do DeviceAuth através do MITM. Gate por
        // segredo compartilhado + origem localhost. Resolve o user pelo device (como o DeviceAuth).
        $internal = (string) config('homebrew.nps_internal_secret', '');
        if ($internal !== ''
            && hash_equals($internal, (string) $req->header('X-NPS-Internal-Secret', ''))
            && in_array($req->ip(), ['127.0.0.1', '::1'], true)
        ) {
            $user = $this->resolveUserByDevice($deviceId);
            if (!$user) {
                return response()->json(['error' => 'device_user_not_found'], 403);
            }
        } else {
            // Caminho normal: o device fala direto (handshake completo).
            $auth = $this->deviceAuth->check($req, needApproved: true);
            if (!($auth['ok'] ?? false)) {
                return response()->json(DeviceAuth::errorPayload($auth), $auth['code'] ?? 403);
            }
            $user = $auth['user'] ?? null;
            if (!$user) {
                return response()->json(['error' => 'device_user_not_found'], 403);
            }
        }

        // Perk premium: cloud save nativo do NSO é exclusivo de quem tem plano ativo.
        if (!$user->hasReachedAnnualSupport()) {
            return response()->json([
                'error' => 'premium_required',
                'message' => 'O cloud save nativo do Switch é exclusivo para assinantes premium.',
            ], 403);
        }

        return ['user' => $user, 'device_id' => $deviceId];
    }

    /** Resolve o user por device_id como o DeviceAuth (DeviceCode aprovado), com fallback ConsoleState. */
    private function resolveUserByDevice(string $deviceId)
    {
        $rec = \App\Models\DeviceCode::where('device_id', $deviceId)
            ->whereIn('status', ['approved', 'active', 'enabled', 'ok'])
            ->orderByDesc('id')->first();
        $userId = (int) ($rec->user_id ?? 0);
        if ($userId <= 0) {
            $cs = \App\Models\ConsoleState::where('device_id', $deviceId)->orderByDesc('updated_at')->first();
            $userId = (int) ($cs->user_id ?? 0);
        }
        return $userId > 0 ? \App\Models\User::find($userId) : null;
    }

    /**
     * Ingest opaco (chamado pelo MITM no finish_upload/commit do archive).
     * multipart: file = blob CIFRADO já assemblado. Campos = metadata do save_data_archive.
     */
    public function upload(Request $req)
    {
        $g = $this->gate($req);
        if (!is_array($g)) {
            return $g;
        }
        $user = $g['user'];
        $deviceId = $g['device_id'];

        if (!$req->hasFile('file')) {
            return response()->json(['error' => 'multipart_required', 'hint' => 'campo file com o blob cifrado'], 415);
        }
        $file = $req->file('file');
        if (!$file->isValid()) {
            return response()->json(['error' => 'invalid_upload'], 422);
        }

        $programId = strtoupper((string) $req->input('program_id', ''));
        if (!preg_match('/^[0-9A-F]{16}$/', $programId)) {
            return response()->json(['error' => 'invalid_program_id'], 400);
        }

        // metadata do archive (o MITM extrai da REST API da Nintendo)
        $index = (int) $req->input('save_data_index', 0);
        $rank = (int) $req->input('save_data_rank', 0);
        $type = (int) $req->input('save_data_type', 0);
        $spaceId = (int) $req->input('save_space_id', 0);
        $revision = (int) $req->input('save_revision', 0);
        $saveDataSize = (int) $req->input('save_data_size', 0);
        $journalSize = (int) $req->input('journal_size', 0);
        $ownerId = (string) $req->input('owner_id', '');
        $accountUid = strtoupper((string) $req->input('account_uid', ''));
        $archiveId = (string) $req->input('archive_id', '');
        $keyPackage = (string) $req->input('key_package', ''); // JSON opaco (encoded_sek/mac/gen)
        $tsIn = (string) $req->input('save_timestamp', '');
        $ts = $tsIn !== '' ? $this->parseTs($tsIn) : Carbon::now();

        $realPath = (string) $file->getRealPath();
        $size = (int) @filesize($realPath);
        if ($size <= 0) {
            return response()->json(['error' => 'empty_blob'], 422);
        }
        $sha = (string) hash_file('sha256', $realPath);

        // Storage local na VPS enquanto o cloud save não está validado ponta a ponta
        // (o B2 foi encerrado). Layout: storage/olsc/<user>/<titleid>/<index>_<chave>.bin
        // — uma pasta por título, com index+archive_key no nome para não colidir entre
        // arquivos do mesmo save. archive_id garante unicidade; senão, sha curto.
        $archiveKey = $archiveId !== '' ? preg_replace('/[^A-Za-z0-9_-]/', '', $archiveId) : substr($sha, 0, 16);
        $base = sprintf('olsc/%d/%s/%d_%s', (int) $user->id, $programId, $index, $archiveKey);
        $blobPath = $base . '.bin';

        if (!$this->putBlob($realPath, $blobPath)) {
            Log::warning('olsc_save_upload_store_failed', ['user_id' => $user->id, 'program' => $programId, 'disk' => $this->disk()]);
            return response()->json(['error' => 'storage_failed'], 503);
        }
        if ($keyPackage !== '') {
            $this->putString($keyPackage, $base . '.keypkg.json');
        }

        // IDEMPOTÊNCIA: o MITM relaya a cada component finish_upload — o MESMO archive pode chegar
        // várias vezes (e chegava, criando linhas duplicadas pro mesmo save). Chave natural =
        // (user, title, index, archive_id). Se já existe, ATUALIZA a linha (novo blob/sha/size) em vez
        // de duplicar. Sem archive_id cai no comportamento antigo (cria).
        $existing = null;
        if ($archiveId !== '') {
            $existing = $this->slotQuery((int) $user->id, $programId, $index)
                ->where('provenance->archive_id', $archiveId)->first();
        }

        $gameName = (string) $req->input('game_name', '');
        if ($gameName === '' || $gameName === 'Unknown') {
            $gameName = $this->resolveGameName((int) $user->id, $programId);
        }

        $attrs = [
            'user_id' => (int) $user->id,
            'device_id' => $deviceId,
            'title_id' => $programId,
            'slot_name' => $accountUid !== '' ? $accountUid : (string) $index,
            'game_name' => $gameName,
            'backup_origin' => self::ORIGIN,   // selo "NSO" no site
            'path' => $blobPath,
            'storage_provider' => $this->disk(),
            'save_format' => self::FORMAT,
            'content_type' => 'application/octet-stream',
            'size_bytes' => $size,
            'sha256' => $sha,
            'save_data_size' => $saveDataSize,
            'journal_size' => $journalSize,
            'save_data_type' => $type,
            'save_data_rank' => $rank,
            'save_data_index' => $index,
            'owner_id' => $this->ownerToDec($ownerId),
            'save_space_id' => $spaceId,
            'save_revision' => $revision,
            'save_timestamp' => $ts,
            'source_account_uid' => $accountUid !== '' ? $accountUid : null,
            'provenance' => [
                'source' => self::PROVENANCE,
                'via' => 'mitm_olsc',
                'archive_id' => $archiveId !== '' ? $archiveId : null,
                'device_id' => $deviceId,
            ],
        ];

        if ($existing) {
            $existing->fill($attrs)->save();
            $row = $existing;
        } else {
            $row = Save::create($attrs);
        }

        $this->pruneSlot((int) $user->id, $programId, $index);

        return response()->json([
            'ok' => true,
            'id' => $row->id,
            'archive_id' => $archiveId !== '' ? $archiveId : (string) $row->id,
            'sha256' => $sha,
            'size' => $size,
            'save_revision' => $revision,
        ], 201);
    }

    /**
     * Restore: metadata do archive mais novo pra (title, save_data_index). O MITM então GETa o /download.
     */
    public function latest(Request $req)
    {
        $g = $this->gate($req);
        if (!is_array($g)) {
            return $g;
        }
        $user = $g['user'];

        $programId = strtoupper((string) $req->query('program_id', ''));
        if (!preg_match('/^[0-9A-F]{16}$/', $programId)) {
            return response()->json(['error' => 'invalid_program_id'], 400);
        }
        $index = (int) $req->query('save_data_index', 0);

        $row = $this->slotQuery((int) $user->id, $programId, $index)
            ->orderByDesc('save_revision')->orderByDesc('save_timestamp')->orderByDesc('id')
            ->first();
        if (!$row) {
            return response()->json(['error' => 'not_found'], 404);
        }

        return response()->json([
            'ok' => true,
            'id' => $row->id,
            'title_id' => $row->title_id,
            'save_data_index' => $row->save_data_index,
            'save_data_rank' => $row->save_data_rank,
            'save_data_type' => $row->save_data_type,
            'save_space_id' => $row->save_space_id,
            'save_revision' => $row->save_revision,
            'save_data_size' => $row->save_data_size,
            'journal_size' => $row->journal_size,
            'owner_id' => $row->owner_id,
            'save_timestamp' => optional($row->save_timestamp)->toIso8601String(),
            'sha256' => $row->sha256,
            'size' => $row->size_bytes,
            'key_package' => $this->readKeyPackage($row),
            'download_url' => route('hb.saves.olsc.download', ['id' => $row->id]),
        ]);
    }

    /**
     * Lista os archives NSO do usuário (base pro save_data_sets do olsc).
     */
    public function list(Request $req)
    {
        $g = $this->gate($req);
        if (!is_array($g)) {
            return $g;
        }
        $user = $g['user'];

        $rows = Save::where('user_id', (int) $user->id)
            ->where('save_format', self::FORMAT)
            ->orderByDesc('save_timestamp')
            ->get(['id', 'title_id', 'save_data_index', 'save_data_rank', 'save_data_type', 'save_space_id', 'save_revision', 'save_data_size', 'journal_size', 'owner_id', 'save_timestamp', 'size_bytes', 'sha256']);

        return response()->json(['ok' => true, 'count' => $rows->count(), 'archives' => $rows]);
    }

    /**
     * Stream do blob cifrado (restore). O MITM devolve isso pro console, que decifra com a SEK.
     */
    public function download(Request $req, string $id)
    {
        $g = $this->gate($req);
        if (!is_array($g)) {
            return $g;
        }
        $user = $g['user'];

        $row = Save::where('id', $id)->where('user_id', (int) $user->id)->where('save_format', self::FORMAT)->first();
        if (!$row || !$row->path) {
            return response()->json(['error' => 'not_found'], 404);
        }
        $disk = $this->rowDisk($row);
        if (!Storage::disk($disk)->exists($row->path)) {
            return response()->json(['error' => 'blob_missing'], 410);
        }

        return response()->stream(function () use ($row, $disk) {
            $stream = Storage::disk($disk)->readStream($row->path);
            if ($stream) {
                fpassthru($stream);
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Length' => (string) $row->size_bytes,
            'X-Save-Sha256' => (string) $row->sha256,
        ]);
    }

    public function destroy(Request $req, string $id)
    {
        $g = $this->gate($req);
        if (!is_array($g)) {
            return $g;
        }
        $user = $g['user'];

        $row = Save::where('id', $id)->where('user_id', (int) $user->id)->where('save_format', self::FORMAT)->first();
        if (!$row) {
            return response()->json(['error' => 'not_found'], 404);
        }
        $this->deleteBlob($row);
        $row->delete();

        return response()->json(['ok' => true]);
    }

    // ---- helpers ----

    /**
     * Nome do jogo pro título — o console NÃO manda no fluxo OLSC (o MITM só tem o program_id), então
     * resolve como o resto do sistema: histórico de saves do user -> games.titleid -> titledb -> Unknown.
     * Sem isso os cards do site apareciam sem nome. (Mesmo padrão de SaveCloudVerificationService.)
     */
    private function resolveGameName(int $userId, string $titleId): string
    {
        $name = (string) (Save::where('user_id', $userId)
            ->where('title_id', $titleId)
            ->whereNotNull('game_name')
            ->where('game_name', '!=', '')
            ->where('game_name', '!=', 'Unknown')
            ->orderByDesc('created_at')
            ->value('game_name') ?? '');
        if ($name !== '') {
            return $name;
        }

        try {
            $g = \Illuminate\Support\Facades\DB::table('games')->where('titleid', strtoupper($titleId))->first();
            if ($g && !empty($g->name)) {
                return (string) $g->name;
            }
        } catch (\Throwable $e) {
            // schema divergente não pode derrubar o upload
        }

        try {
            $t = \Illuminate\Support\Facades\DB::table('titledb_entries')
                ->whereRaw('UPPER(title_id) = ?', [strtoupper($titleId)])->first();
            foreach (['name', 'title_name', 'nacp_name'] as $col) {
                if ($t && !empty($t->$col)) {
                    return (string) $t->$col;
                }
            }
        } catch (\Throwable $e) {
        }

        return 'Unknown';
    }

    private function slotQuery(int $userId, string $programId, int $index)
    {
        return Save::where('user_id', $userId)
            ->where('save_format', self::FORMAT)
            ->where('title_id', $programId)
            ->where('save_data_index', $index);
    }

    /** Mantém só os KEEP_PER_SLOT archives mais novos por slot; apaga o resto (DB + blob). */
    private function pruneSlot(int $userId, string $programId, int $index): void
    {
        $stale = $this->slotQuery($userId, $programId, $index)
            ->orderByDesc('save_revision')->orderByDesc('save_timestamp')->orderByDesc('id')
            ->skip(self::KEEP_PER_SLOT)->take(50)->get();
        foreach ($stale as $row) {
            $this->deleteBlob($row);
            $row->delete();
        }
    }

    /** Disco de storage dos blobs OLSC (config-driven; 'b2' default, 'local' enquanto o B2 está off). */
    private function disk(): string
    {
        return (string) config('olsc.save_disk', self::DISK);
    }

    /** Disco de uma linha específica: respeita onde ela foi gravada; fallback = disco atual. */
    private function rowDisk(Save $row): string
    {
        $d = (string) ($row->storage_provider ?? '');
        return $d !== '' ? $d : $this->disk();
    }

    /** Grava o blob no disco atual. B2 usa o provider (workaround de ACL); local usa Flysystem (stream).
     * Nunca lança: qualquer falha de storage vira `false` (o upload responde 503, não 500). */
    private function putBlob(string $localPath, string $destPath): bool
    {
        try {
            if ($this->disk() === self::DISK) {
                return $this->b2->uploadLocalFile($localPath, $destPath);
            }
            $stream = @fopen($localPath, 'rb');
            if ($stream === false) {
                return false;
            }
            try {
                return (bool) Storage::disk($this->disk())->writeStream($destPath, $stream);
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('olsc_save_putblob_failed', ['disk' => $this->disk(), 'path' => $destPath, 'err' => $e->getMessage()]);
            return false;
        }
    }

    /** Grava uma string (key_package) no disco atual. Nunca lança (best-effort). */
    private function putString(string $content, string $destPath): void
    {
        try {
            if ($this->disk() === self::DISK) {
                $this->b2->uploadString($content, $destPath);
                return;
            }
            Storage::disk($this->disk())->put($destPath, $content);
        } catch (\Throwable $e) {
            Log::warning('olsc_save_putstring_failed', ['disk' => $this->disk(), 'path' => $destPath, 'err' => $e->getMessage()]);
        }
    }

    private function deleteBlob(Save $row): void
    {
        $disk = $this->rowDisk($row);
        try {
            if ($row->path && Storage::disk($disk)->exists($row->path)) {
                Storage::disk($disk)->delete($row->path);
            }
            $kp = preg_replace('/\.bin$/', '.keypkg.json', (string) $row->path);
            if ($kp && $kp !== $row->path && Storage::disk($disk)->exists($kp)) {
                Storage::disk($disk)->delete($kp);
            }
        } catch (\Throwable $e) {
            Log::warning('olsc_save_blob_delete_failed', ['id' => $row->id, 'err' => $e->getMessage()]);
        }
    }

    private function readKeyPackage(Save $row): ?array
    {
        $disk = $this->rowDisk($row);
        $kp = preg_replace('/\.bin$/', '.keypkg.json', (string) $row->path);
        try {
            if ($kp && Storage::disk($disk)->exists($kp)) {
                $raw = Storage::disk($disk)->get($kp);
                $j = json_decode((string) $raw, true);
                return is_array($j) ? $j : null;
            }
        } catch (\Throwable $e) {
            // sem key_package = restore ainda funciona se o console não exigir troca de chave
        }
        return null;
    }

    /**
     * owner_id (naId) chega como hex 16-dígitos OU decimal. A coluna é bigint unsigned (NOT NULL);
     * normaliza pra string decimal precisa (bcmath, sem perda em 64-bit). Vazio/inválido = "0".
     */
    private function ownerToDec(string $owner): string
    {
        $owner = trim($owner);
        if ($owner === '') {
            return '0';
        }
        if (preg_match('/^[0-9]+$/', $owner)) {
            return $owner; // já decimal
        }
        if (preg_match('/^[0-9a-fA-F]{1,16}$/', $owner)) {
            $dec = '0';
            foreach (str_split(strtolower($owner)) as $ch) {
                $dec = bcadd(bcmul($dec, '16'), (string) hexdec($ch));
            }
            return $dec;
        }
        return '0';
    }

    private function parseTs(string $ts): Carbon
    {
        try {
            // aceita epoch (segundos) ou ISO
            if (preg_match('/^\d{9,13}$/', $ts)) {
                $n = (int) $ts;
                if (strlen($ts) >= 13) {
                    $n = intdiv($n, 1000);
                }
                return Carbon::createFromTimestamp($n);
            }
            return Carbon::parse($ts);
        } catch (\Throwable $e) {
            return Carbon::now();
        }
    }
}
