<?php

namespace App\Http\Controllers;

use App\Models\RetroRomSave;
use App\Services\DeviceAuth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class RetroRomSaveController extends Controller
{
    public function __construct(private DeviceAuth $deviceAuth)
    {
    }

    public function upload(Request $request)
    {
        $auth = $this->deviceAuth->check($request, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth), $auth['code'] ?? 403);
        }

        if (!$request->hasFile('file')) {
            return response()->json(['error' => 'missing_file'], 400);
        }

        $data = $request->validate([
            'game_key' => 'required|string|max:128',
            'kind' => 'nullable|in:savefile,state',
            'core' => 'nullable|string|max:64',
            'slot_name' => 'nullable|string|max:128',
        ]);

        $user = $auth['user'];
        $deviceId = strtoupper((string)($auth['device_id'] ?? ''));
        $kind = strtolower((string)($data['kind'] ?? 'savefile'));
        $core = trim((string)($data['core'] ?? ''));
        $slot = trim((string)($data['slot_name'] ?? '')) ?: 'default';
        $gameKey = trim((string)$data['game_key']);

        $file = $request->file('file');
        if (!$file->isValid()) {
            return response()->json(['error' => 'invalid_upload'], 422);
        }

        $bytes = file_get_contents($file->getRealPath());
        if ($bytes === false) {
            return response()->json(['error' => 'read_failed'], 500);
        }

        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', (string)$file->getClientOriginalName());
        $safeName = trim((string)$safeName, '_');
        if ($safeName === '') {
            $safeName = 'retro_save.bin';
        }

        $folder = sprintf(
            'retro_saves/%s/%s/%s/%s',
            $deviceId ?: 'UNKNOWN',
            Str::slug($gameKey, '_'),
            $kind,
            Str::slug($slot, '_')
        );

        $finalName = now()->format('Ymd_His') . '_' . Str::random(6) . '_' . $safeName;
        $path = $folder . '/' . $finalName;

        Storage::disk('saves')->put($path, $bytes);

        $row = RetroRomSave::create([
            'user_id' => (int)$user->id,
            'device_id' => $deviceId,
            'game_key' => $gameKey,
            'core' => $core !== '' ? $core : null,
            'slot_name' => $slot,
            'kind' => $kind,
            'storage_provider' => 'local',
            'path' => $path,
            'filename' => $safeName,
            'size_bytes' => (int)strlen($bytes),
            'checksum_sha256' => hash('sha256', $bytes),
        ]);

        return response()->json([
            'ok' => true,
            'id' => (int)$row->id,
            'kind' => $row->kind,
            'game_key' => $row->game_key,
            'slot_name' => $row->slot_name,
            'size_bytes' => (int)$row->size_bytes,
            'created_at' => optional($row->created_at)?->toIso8601String(),
        ]);
    }

    public function index(Request $request)
    {
        $auth = $this->deviceAuth->check($request, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth), $auth['code'] ?? 403);
        }

        $user = $auth['user'];

        $q = RetroRomSave::query()->where('user_id', $user->id);

        if ($request->filled('game_key')) {
            $q->where('game_key', (string)$request->query('game_key'));
        }
        if ($request->filled('kind')) {
            $q->where('kind', strtolower((string)$request->query('kind')));
        }
        if ($request->filled('core')) {
            $q->where('core', (string)$request->query('core'));
        }
        if ($request->filled('slot_name')) {
            $q->where('slot_name', (string)$request->query('slot_name'));
        }

        $limit = max(1, min(200, (int)$request->query('limit', 100)));
        $rows = $q->orderByDesc('id')->limit($limit)->get();

        return response()->json($rows->map(function (RetroRomSave $r) {
            return [
                'id' => (int)$r->id,
                'game_key' => (string)$r->game_key,
                'kind' => (string)$r->kind,
                'core' => (string)($r->core ?? ''),
                'slot_name' => (string)$r->slot_name,
                'filename' => (string)$r->filename,
                'size_bytes' => (int)$r->size_bytes,
                'checksum_sha256' => (string)($r->checksum_sha256 ?? ''),
                'created_at' => optional($r->created_at)?->toIso8601String(),
            ];
        })->values());
    }

    public function latest(Request $request)
    {
        $auth = $this->deviceAuth->check($request, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth), $auth['code'] ?? 403);
        }

        $data = $request->validate([
            'game_key' => 'required|string|max:128',
            'kind' => 'nullable|in:savefile,state',
            'slot_name' => 'nullable|string|max:128',
            'core' => 'nullable|string|max:64',
        ]);

        $user = $auth['user'];

        $q = RetroRomSave::query()
            ->where('user_id', $user->id)
            ->where('game_key', (string)$data['game_key']);

        if (!empty($data['kind'])) {
            $q->where('kind', strtolower((string)$data['kind']));
        }
        if (!empty($data['slot_name'])) {
            $q->where('slot_name', (string)$data['slot_name']);
        }
        if (!empty($data['core'])) {
            $q->where('core', (string)$data['core']);
        }

        $row = $q->latest('id')->first();
        if (!$row) {
            return response()->json(['error' => 'not_found'], 404);
        }

        return response()->json([
            'id' => (int)$row->id,
            'game_key' => (string)$row->game_key,
            'kind' => (string)$row->kind,
            'core' => (string)($row->core ?? ''),
            'slot_name' => (string)$row->slot_name,
            'filename' => (string)$row->filename,
            'size_bytes' => (int)$row->size_bytes,
            'checksum_sha256' => (string)($row->checksum_sha256 ?? ''),
            'created_at' => optional($row->created_at)?->toIso8601String(),
        ]);
    }

    public function download(Request $request, int $id)
    {
        $auth = $this->deviceAuth->check($request, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth), $auth['code'] ?? 403);
        }

        $user = $auth['user'];

        $row = RetroRomSave::query()
            ->where('id', $id)
            ->where('user_id', $user->id)
            ->first();

        if (!$row) {
            return response()->json(['error' => 'not_found'], 404);
        }

        if (!Storage::disk('saves')->exists($row->path)) {
            return response()->json(['error' => 'file_missing'], 404);
        }

        $stream = Storage::disk('saves')->readStream($row->path);
        if (!is_resource($stream)) {
            return response()->json(['error' => 'open_failed'], 500);
        }

        $downloadName = $row->filename ?: ('retro_' . $row->id . '.bin');

        return response()->stream(function () use ($stream) {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="' . $downloadName . '"',
            'Content-Length' => (string)$row->size_bytes,
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    public function destroy(Request $request, int $id)
    {
        $auth = $this->deviceAuth->check($request, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth), $auth['code'] ?? 403);
        }

        $user = $auth['user'];

        $row = RetroRomSave::query()
            ->where('id', $id)
            ->where('user_id', $user->id)
            ->first();

        if (!$row) {
            return response()->json(['error' => 'not_found'], 404);
        }

        if ($row->path && Storage::disk('saves')->exists($row->path)) {
            Storage::disk('saves')->delete($row->path);
        }

        $row->delete();

        return response()->json(['ok' => true]);
    }
}
