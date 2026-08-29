<?php

namespace App\Http\Controllers;

use App\Services\ProfileLinkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * Lado CONSOLE/HB do vínculo de perfil (código + QR), espelho de DeviceCodeController.
 * Público (prefixo /api/auth/profile). Não exige token — o segredo é o link_code.
 */
class ProfileLinkController extends Controller
{
    public function __construct(private readonly ProfileLinkService $links)
    {
    }

    /** POST /api/auth/profile/start — console pede vínculo de um perfil. */
    public function start(Request $r): JsonResponse
    {
        $data = $r->validate([
            'device_id'   => 'required|string|min:16|max:64',
            'account_uid' => 'required|string|min:16|max:32',
            'nickname'    => 'nullable|string|max:64',
        ]);

        $res = $this->links->start(
            $data['device_id'],
            $data['account_uid'],
            $data['nickname'] ?? null
        );

        if (($res['status'] ?? null) === 'invalid_request') {
            return response()->json(['error' => 'invalid_request'], 400);
        }

        return response()->json($res)->header('Cache-Control', 'no-store');
    }

    /** POST /api/auth/profile/poll — console consulta status; ao aprovar recebe naid/nsa. */
    public function poll(Request $r): JsonResponse
    {
        $data = $r->validate([
            'link_code' => 'required|string|max:64',
            'device_id' => 'nullable|string|max:64',
        ]);

        $res = $this->links->poll($data['link_code'], $data['device_id'] ?? null);
        $code = $res['code'] ?? 200;
        unset($res['code']);

        return response()->json($res, $code)->header('Cache-Control', 'no-store');
    }

    /** GET /api/auth/profile/qrcode/{user_code} — PNG do QR. */
    public function qrcode(Request $r, string $user_code)
    {
        $code = strtoupper(preg_replace('/[^A-Z0-9\-]/i', '', $user_code));
        if ($code === '') {
            return response()->json(['error' => 'invalid_user_code'], 400);
        }

        $payload = url('/perfil/vincular/qr') . '?code=' . urlencode($code);

        try {
            $png = QrCode::format('png')->size(320)->margin(1)
                ->errorCorrection('H')->generate($payload);

            return response($png, 200)->header('Content-Type', 'image/png');
        } catch (\Throwable $e) {
            Log::warning('profile_link_qr_failed', ['code' => $code, 'error' => $e->getMessage()]);
            return response()->json(['error' => 'qrcode_renderer_unavailable'], 503);
        }
    }
}
