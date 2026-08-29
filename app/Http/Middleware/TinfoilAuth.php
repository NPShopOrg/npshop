<?php

namespace App\Http\Middleware;

use App\Models\TinfoilUser;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class TinfoilAuth
{
    public function handle(Request $request, Closure $next)
    {
        $strictAuth = $request->is('tinfoil/*')
            || $request->is('index.tfl')
            || $this->looksLikeTinfoilRequest($request);

        [$username, $password] = $this->extractBasicCredentials($request);
        if ($username === null || $password === null) {
            if ($strictAuth) {
                Log::warning('[TINFOIL FLOW] auth_blocked', $this->buildLogContext($request, [
                    'reason' => 'missing_basic_auth',
                ]));
                return $this->unauthorized('missing_basic_auth');
            }
            return $next($request);
        }

        $normalizedUsername = strtolower(preg_replace('/[^a-z0-9]/i', '', substr($username, 0, 8)) ?? '');
        if ($normalizedUsername === '' || $password === '') {
            Log::warning('[TINFOIL FLOW] auth_blocked', $this->buildLogContext($request, [
                'reason' => 'invalid_credentials',
                'username_hint' => $normalizedUsername !== '' ? $normalizedUsername : null,
            ]));
            return $this->unauthorized('invalid_credentials');
        }

        $tinfoilUser = TinfoilUser::query()
            ->where('username', $normalizedUsername)
            ->where('active', true)
            ->first();

        if (!$tinfoilUser || !Hash::check($password, (string) $tinfoilUser->password)) {
            Log::warning('[TINFOIL FLOW] auth_blocked', $this->buildLogContext($request, [
                'reason' => 'invalid_credentials',
                'username_hint' => $normalizedUsername,
            ]));
            return $this->unauthorized('invalid_credentials');
        }

        Auth::onceUsingId((int) $tinfoilUser->user_id);
        $request->attributes->set('tinfoil_access', $tinfoilUser);
        Log::info('[TINFOIL FLOW] auth_ok', $this->buildLogContext($request, [
            'tinfoil_user_id' => (int) $tinfoilUser->id,
            'owner_user_id' => (int) $tinfoilUser->user_id,
            'username_hint' => $normalizedUsername,
        ]));

        return $next($request);
    }

    private function unauthorized(string $error)
    {
        return response()->json(['error' => $error], 401, [
            'WWW-Authenticate' => 'Basic realm="NPShop Tinfoil", charset="UTF-8"',
        ]);
    }

    private function extractBasicCredentials(Request $request): array
    {
        $phpAuthUser = $request->getUser();
        $phpAuthPassword = $request->getPassword();

        if ($phpAuthUser !== null || $phpAuthPassword !== null) {
            return [$phpAuthUser, $phpAuthPassword];
        }

        $authHeader = (string) (
            $request->header('Authorization')
            ?? $request->server('HTTP_AUTHORIZATION')
            ?? $request->server('REDIRECT_HTTP_AUTHORIZATION')
            ?? ''
        );

        if (!str_starts_with($authHeader, 'Basic ')) {
            return [null, null];
        }

        $decoded = base64_decode(substr($authHeader, 6), true);
        if ($decoded === false || !str_contains($decoded, ':')) {
            return [null, null];
        }

        return explode(':', $decoded, 2);
    }

    private function looksLikeTinfoilRequest(Request $request): bool
    {
        $uid = (string) $request->header('UID', '');
        $uauth = (string) $request->header('UAUTH', '');
        $hauth = (string) $request->header('HAUTH', '');
        $version = (string) $request->header('Version', '');
        $revision = (string) $request->header('Revision', '');
        $stream = (string) $request->header('Stream', '');

        if ($uid === '' || $uauth === '') {
            return false;
        }

        if (!preg_match('/^[A-Fa-f0-9]{16,}$/', $uauth)) {
            return false;
        }

        if ($hauth !== '' && !preg_match('/^[A-Fa-f0-9]{1,}$/', $hauth)) {
            return false;
        }

        if ($version !== '' && !is_numeric($version)) {
            return false;
        }

        if ($revision !== '' && !is_numeric($revision)) {
            return false;
        }

        if ($stream !== '' && $stream !== '1') {
            return false;
        }

        return true;
    }

    private function buildLogContext(Request $request, array $extra = []): array
    {
        return array_filter(array_merge([
            'path' => $request->path(),
            'method' => $request->method(),
            'ip' => $request->ip(),
            'uid' => (string) $request->header('UID', ''),
            'has_uauth' => $request->header('UAUTH') !== null,
            'has_hauth' => $request->header('HAUTH') !== null,
            'version' => (string) $request->header('Version', ''),
            'revision' => (string) $request->header('Revision', ''),
            'stream' => (string) $request->header('Stream', ''),
            'user_agent' => (string) $request->userAgent(),
        ], $extra), static fn($value) => $value !== null && $value !== '');
    }
}
