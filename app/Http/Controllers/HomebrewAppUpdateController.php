<?php

namespace App\Http\Controllers;

use App\Services\DeviceAuth;
use App\Services\HbAppUpdateService;
use Illuminate\Http\Request;

class HomebrewAppUpdateController extends Controller
{
    public function __construct(
        private readonly DeviceAuth $deviceAuth,
        private readonly HbAppUpdateService $updateService
    ) {
    }

    public function check(Request $request)
    {
        $auth = $this->deviceAuth->check($request, true, false);
        if (!($auth['ok'] ?? false)) {
            return response()->json(DeviceAuth::errorPayload($auth, true), (int) ($auth['code'] ?? 401));
        }

        $currentVersion = DeviceAuth::normalizeAppVersion(DeviceAuth::rawAppVersion($request));
        $requestedChannel = strtolower(trim((string) $request->query('channel', '')));
        if (!in_array($requestedChannel, ['stable', 'beta', 'alpha'], true)) {
            $requestedChannel = null;
        }
        $currentChannel = strtolower(trim((string) $request->header('X-App-Channel', 'stable')));
        if (!in_array($currentChannel, ['stable', 'beta', 'alpha'], true)) {
            $currentChannel = 'stable';
        }
        $user = $auth['user'] ?? null;
        $githubUserId = $user ? (int) $user->id : null;

        $payload = $this->updateService->buildCheckPayload(
            user: $user,
            deviceId: (string) ($auth['device_id'] ?? ''),
            currentVersion: $currentVersion,
            requestedChannel: $requestedChannel,
            currentChannel: $currentChannel,
            githubUserId: $githubUserId
        );

        return response()->json($payload);
    }
}
