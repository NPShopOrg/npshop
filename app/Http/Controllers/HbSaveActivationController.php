<?php

namespace App\Http\Controllers;

use App\Services\DeviceAuth;
use App\Services\SaveActivation\SaveCodec;
use App\Services\SaveActivation\SavePatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Ativação de DLC via edição de save (server-driven). Ver
 * config/save-activation.php e a memória [[save_rules_per_title]].
 *
 *   GET  /api/hb/save-activation/resolve?title_id=...   -> descreve a regra
 *   POST /api/hb/save-activation/status  { titles:[{title_id}] } -> badges
 *   POST /api/hb/save-activation/apply   { title_id, file, blob_b64 } -> blob patchado
 */
class HbSaveActivationController extends Controller
{
    public function __construct(
        private DeviceAuth $deviceAuth,
        private SaveCodec $codec,
        private SavePatcher $patcher,
    ) {
    }

    public function resolve(Request $request)
    {
        $auth = $this->deviceAuth->check($request, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth, true), $auth['code'] ?? 400);
        }

        $titleId = $this->normTitleId((string) $request->query('title_id', ''));
        $rule = $this->effectiveRule($titleId);

        if (!$rule) {
            return response()->json(['has_rule' => false, 'title_id' => $titleId]);
        }

        return response()->json([
            'has_rule'   => true,
            'title_id'   => $titleId,
            'label'      => $rule['label'] ?? null,
            'save_type'  => $rule['save_type'] ?? 'account',
            'file'       => $rule['file'] ?? '',
            // endpoint que o NRO chama depois de ler o arquivo do save montado
            'apply_url'  => route('hb.save-activation.apply'),
        ]);
    }

    public function status(Request $request)
    {
        $auth = $this->deviceAuth->check($request, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth, true), $auth['code'] ?? 400);
        }

        $payload = $request->validate([
            'titles' => 'required|array|max:400',
            'titles.*.title_id' => 'required|string|size:16',
        ]);

        $data = [];
        foreach ($payload['titles'] as $item) {
            $titleId = $this->normTitleId((string) ($item['title_id'] ?? ''));
            $rule = $this->effectiveRule($titleId);
            $data[] = [
                'title_id' => $titleId,
                'has_rule' => (bool) $rule,
                'label'    => $rule['label'] ?? null,
                'file'     => $rule['file'] ?? null,
            ];
        }

        return response()->json(['titles' => $data]);
    }

    public function apply(Request $request)
    {
        $auth = $this->deviceAuth->check($request, needApproved: true);
        if (!$auth['ok']) {
            return response()->json(DeviceAuth::errorPayload($auth, true), $auth['code'] ?? 400);
        }

        $payload = $request->validate([
            'title_id' => 'required|string|size:16',
            'file'     => 'required|string|max:255',
            'blob_b64' => 'required|string',
        ]);

        $titleId = $this->normTitleId($payload['title_id']);
        $rule = $this->effectiveRule($titleId);
        if (!$rule) {
            return response()->json(['applied' => false, 'reason' => 'no_rule', 'title_id' => $titleId]);
        }

        // Segurança: só tocamos o arquivo declarado na regra.
        $wantFile = (string) ($rule['file'] ?? '');
        $gotFile = basename(str_replace('\\', '/', $payload['file']));
        if ($wantFile === '' || $gotFile !== basename($wantFile)) {
            return response()->json(['applied' => false, 'reason' => 'file_mismatch'], 422);
        }

        $blob = base64_decode($payload['blob_b64'], true);
        if ($blob === false) {
            return response()->json(['applied' => false, 'reason' => 'bad_base64'], 422);
        }
        $max = (int) config('save-activation.max_blob_bytes', 16 * 1024 * 1024);
        if (strlen($blob) > $max) {
            return response()->json(['applied' => false, 'reason' => 'blob_too_large'], 422);
        }

        try {
            $codec = $rule['codec'];
            $decoded = $this->codec->decode($blob, $codec);
            $patched = $this->patcher->apply($decoded['data'], $rule['ops'] ?? []);
            $writeCodec = $this->resolveWriteCodec($rule);
            $out = $this->codec->encode($patched, $writeCodec, $decoded['meta']);
        } catch (\Throwable $e) {
            Log::warning('save_activation_apply_failed', [
                'device_id' => (string) ($auth['device_id'] ?? ''),
                'title_id'  => $titleId,
                'error'     => $e->getMessage(),
            ]);
            return response()->json(['applied' => false, 'reason' => 'codec_error', 'detail' => $e->getMessage()], 422);
        }

        Log::info('save_activation_apply', [
            'device_id' => (string) ($auth['device_id'] ?? ''),
            'user_id'   => (int) ($auth['user']?->id ?? 0),
            'title_id'  => $titleId,
            'ops'       => count($rule['ops'] ?? []),
            'in_bytes'  => strlen($blob),
            'out_bytes' => strlen($out),
        ]);

        return response()->json([
            'applied'  => true,
            'title_id' => $titleId,
            'file'     => $wantFile,
            'blob_b64' => base64_encode($out),
        ]);
    }

    // ---- helpers ---------------------------------------------------------

    private function normTitleId(string $t): string
    {
        return strtoupper(trim($t));
    }

    /**
     * Regra "efetiva" = feature ligada + regra ligada + title_id real + ops
     * não-vazias. Caso contrário é inerte (has_rule=false).
     */
    private function effectiveRule(string $titleId): ?array
    {
        if (!config('save-activation.enabled', true)) {
            return null;
        }
        if (!preg_match('/^01[0-9A-F]{14}$/', $titleId)) {
            return null;
        }
        foreach ((array) config('save-activation.rules', []) as $rule) {
            if (!is_array($rule) || !($rule['enabled'] ?? false)) {
                continue;
            }
            $ruleTid = strtoupper(trim((string) ($rule['title_id'] ?? '')));
            if ($ruleTid !== $titleId) {
                continue;
            }
            if (empty($rule['ops']) || empty($rule['codec'])) {
                continue;
            }
            return $rule;
        }
        return null;
    }

    /**
     * write_codec: null = mesmo codec de leitura. Aliases suportados:
     *   'plaintext-json' -> texto puro (sem cipher/container/encoding).
     */
    private function resolveWriteCodec(array $rule): array
    {
        $wc = $rule['write_codec'] ?? null;
        if ($wc === null) {
            return $rule['codec'];
        }
        if (is_array($wc)) {
            return $wc;
        }
        return match ((string) $wc) {
            'plaintext-json' => ['encoding' => 'raw', 'cipher' => 'none', 'container' => 'none', 'text' => 'json'],
            default          => $rule['codec'],
        };
    }
}
