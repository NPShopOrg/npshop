<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Jobs\SyncDiscordRolesJob;
use App\Models\User;
use App\Services\DiscordIntentService;
use App\Services\DiscordStateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;

class SocialLoginController extends Controller
{
    protected function providerAvatarColumn(string $provider): ?string
    {
        return match ($provider) {
            'google' => 'google_avatar',
            'github' => 'github_avatar',
            'microsoft' => 'microsoft_avatar',
            'twitch' => 'twitch_avatar',
            default => null,
        };
    }

    public function startDiscordIntentAuth(Request $request, DiscordStateService $stateService)
    {
        $user = $request->user();
        if (!$user) {
            return redirect()->route('login')->with('error', 'Você precisa estar autenticado para iniciar o vínculo Discord com intent.');
        }

        $intent = trim((string) $request->query('intent', ''));
        if ($intent === '') {
            return redirect()->route('profile')->with('error', 'Intent obrigatório.');
        }

        $supportedIntents = array_keys(config('discord_roles', []));
        if (!in_array($intent, $supportedIntents, true)) {
            return redirect()->route('profile')->with('error', 'Intent inválido.');
        }

        $clientId = (string) config('services.discord.client_id');
        $clientSecret = (string) config('services.discord.client_secret');
        if ($clientId === '' || $clientSecret === '') {
            return redirect()->route('profile')->with('error', 'Discord OAuth não configurado (client_id/client_secret).');
        }

        $state = $stateService->generate([
            'intent' => $intent,
            'user_id' => (int) $user->id,
            'expires_at' => time() + 300,
        ]);

        Log::info('Starting Discord OAuth with signed intent state', [
            'user_id' => $user->id,
            'intent' => $intent,
        ]);

        $query = http_build_query([
            'client_id' => $clientId,
            'redirect_uri' => $this->discordRedirectUri(),
            'response_type' => 'code',
            'scope' => 'identify email',
            'state' => $state,
            'prompt' => 'consent',
        ]);

        return redirect()->away("https://discord.com/api/oauth2/authorize?{$query}");
    }

    public function redirectToProvider($provider)
    {
        if ($provider === 'discord') {
            $clientId = (string) config('services.discord.client_id');
            $clientSecret = (string) config('services.discord.client_secret');
            if ($clientId === '' || $clientSecret === '') {
                return redirect()->route('login')->with('error', 'Discord OAuth não configurado (client_id/client_secret).');
            }

            $redirectUri = $this->discordRedirectUri();
            $state = csrf_token();
            session(['oauth_state_discord' => $state]);

            $query = http_build_query([
                'client_id' => $clientId,
                'redirect_uri' => $redirectUri,
                'response_type' => 'code',
                'scope' => 'identify email',
                'state' => $state,
                'prompt' => 'consent',
            ]);

            return redirect()->away("https://discord.com/api/oauth2/authorize?{$query}");
        }

        if ($provider === 'microsoft') {
            // die("DEBUG: redirectToProvider para microsoft");
            $query = http_build_query([
                'client_id' => config('services.microsoft.client_id'),
                'response_type' => 'code',
                'redirect_uri' => config('services.microsoft.redirect'),
                'response_mode' => 'query',
                'scope' => 'openid profile email User.Read',
                'state' => csrf_token(),
            ]);

            return redirect()->away("https://login.microsoftonline.com/common/oauth2/v2.0/authorize?{$query}");
        }

        if ($provider === 'twitch') {
            $clientId = (string) config('services.twitch.client_id');
            if ($clientId === '') {
                return redirect()->route('login')->with('error', 'Twitch OAuth não configurado (client_id).');
            }

            $redirectUri = (string) config('services.twitch.redirect');
            if ($redirectUri === '') {
                $redirectUri = route('social.callback', ['provider' => 'twitch']);
            }

            $state = csrf_token();
            session(['oauth_state_twitch' => $state]);

            $query = http_build_query([
                'client_id' => $clientId,
                'redirect_uri' => $redirectUri,
                'response_type' => 'code',
                'scope' => 'user:read:email',
                'state' => $state,
            ]);

            return redirect()->away("https://id.twitch.tv/oauth2/authorize?{$query}");
        }

        return Socialite::driver($provider)->redirect();
    }

    /**
     * Obtain the user information from the provider.
     *
     * @param string $provider
     * @return \Illuminate\Http\RedirectResponse
     */
    public function handleProviderCallback(Request $request, $provider)
    {
        // Se vier como onedrive (comum se usar o mesmo App do Azure), trata como microsoft
        if ($provider === 'onedrive') {
            $provider = 'microsoft';
        }

        if ($provider === 'microsoft') {
            return $this->handleMicrosoftCallback($request);
        }

        if ($provider === 'twitch') {
            return $this->handleTwitchCallback($request);
        }

        if ($provider === 'discord') {
            return $this->handleDiscordCallback($request);
        }

        try {
            $socialUser = Socialite::driver($provider)->user();
            Log::info("Social user retrieved from {$provider}", ['email' => $socialUser->getEmail(), 'id' => $socialUser->getId()]);
        } catch (\Exception $e) {
            Log::error("Social login error for {$provider}: " . $e->getMessage());
            return redirect()->route('login')->with('error', 'Erro ao autenticar com ' . ucfirst($provider) . ': ' . $e->getMessage());
        }

        // Se o usuário já estiver logado, estamos tentando VINCULAR uma conta
        if (Auth::check()) {
            $user = Auth::user();
            $socialIdColumn = $provider . '_id';
            
            // Verifica se este ID social já está em uso por OUTRO usuário
            $existingUser = User::where($socialIdColumn, $socialUser->getId())->where('id', '!=', $user->id)->first();
            if ($existingUser) {
                return redirect()->route('profile')->with('error', "Esta conta {$provider} já está vinculada a outro usuário.");
            }

            $updateData = [
                $socialIdColumn => $socialUser->getId(),
                'social_avatar' => $socialUser->getAvatar(),
            ];

            $avatarColumn = $this->providerAvatarColumn($provider);
            if ($avatarColumn) {
                $updateData[$avatarColumn] = $socialUser->getAvatar();
                if ($user->resolveSelectedAvatarSource() === $provider) {
                    $updateData['avatar_source'] = $provider;
                }
            }
            $updateData = array_merge($updateData, $this->providerOAuthColumns($provider, [
                'access_token' => $socialUser->token ?? null,
                'refresh_token' => $socialUser->refreshToken ?? null,
            ]));

            $user->update($updateData);
            $this->dispatchDiscordRoleSyncIfNeeded($user, $provider);

            return redirect()->route('profile')->with('success', "Conta {$provider} vinculada com sucesso!");
        }

        $user = $this->findOrCreateUser($socialUser, $provider);

        Auth::login($user, true);
        $this->dispatchDiscordRoleSyncIfNeeded($user, $provider);
        Log::info("User logged in via {$provider}", ['user_id' => $user->id]);

        return redirect()->intended(route('dashboard'));
    }

    protected function handleMicrosoftCallback(Request $request)
    {
        $code = $request->input('code');
        if (!$code) {
            return redirect()->route('login')->with('error', 'Falha ao autenticar com Microsoft: Código não recebido.');
        }

        try {
            $response = \Illuminate\Support\Facades\Http::asForm()->post('https://login.microsoftonline.com/common/oauth2/v2.0/token', [
                'client_id' => config('services.microsoft.client_id'),
                'client_secret' => config('services.microsoft.client_secret'),
                'code' => $code,
                'redirect_uri' => config('services.microsoft.redirect'),
                'grant_type' => 'authorization_code',
            ]);

            if ($response->failed()) {
                throw new \Exception('Falha ao obter token da Microsoft: ' . $response->body());
            }

            $tokens = $response->json();
            $accessToken = $tokens['access_token'];

            // Obter dados do usuário via Graph API
            $userResponse = \Illuminate\Support\Facades\Http::withToken($accessToken)->get('https://graph.microsoft.com/v1.0/me');
            if ($userResponse->failed()) {
                throw new \Exception('Falha ao obter dados do usuário Microsoft: ' . $userResponse->body());
            }

            $msUser = $userResponse->json();
            Log::info("Microsoft user data retrieved", ['id' => $msUser['id'], 'displayName' => $msUser['displayName']]);
            
            // Criar um objeto fake que se comporta como o do Socialite
            $socialUser = new \stdClass();
            $socialUser->id = $msUser['id'];
            $socialUser->email = $msUser['mail'] ?? $msUser['userPrincipalName'];
            $socialUser->name = $msUser['displayName'];
            $socialUser->nickname = $msUser['userPrincipalName'];
            $socialUser->avatar = null;

            Log::info("Processing manual Microsoft user", ['email' => $socialUser->email]);
            return $this->processUserManual($socialUser, 'microsoft');

        } catch (\Exception $e) {
            Log::error("Microsoft login error: " . $e->getMessage());
            return redirect()->route('login')->with('error', 'Erro ao autenticar com Microsoft: ' . $e->getMessage());
        }
    }

    protected function handleTwitchCallback(Request $request)
    {
        $code = (string) $request->input('code', '');
        $state = (string) $request->input('state', '');
        $savedState = (string) session('oauth_state_twitch', '');
        session()->forget('oauth_state_twitch');

        if ($code === '') {
            return redirect()->route('login')->with('error', 'Falha ao autenticar com Twitch: código não recebido.');
        }

        if ($savedState === '' || !hash_equals($savedState, $state)) {
            return redirect()->route('login')->with('error', 'Falha ao autenticar com Twitch: state inválido.');
        }

        $clientId = (string) config('services.twitch.client_id');
        $clientSecret = (string) config('services.twitch.client_secret');
        $redirectUri = (string) config('services.twitch.redirect');
        if ($redirectUri === '') {
            $redirectUri = route('social.callback', ['provider' => 'twitch']);
        }

        if ($clientId === '' || $clientSecret === '') {
            return redirect()->route('login')->with('error', 'Twitch OAuth não configurado (client_id/client_secret).');
        }

        try {
            $tokenResp = Http::asForm()->post('https://id.twitch.tv/oauth2/token', [
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'code' => $code,
                'grant_type' => 'authorization_code',
                'redirect_uri' => $redirectUri,
            ]);

            if ($tokenResp->failed()) {
                throw new \Exception('Falha ao obter token Twitch: ' . $tokenResp->body());
            }

            $accessToken = (string) ($tokenResp->json('access_token') ?? '');
            if ($accessToken === '') {
                throw new \Exception('Token Twitch vazio.');
            }

            $userResp = Http::withHeaders([
                'Authorization' => "Bearer {$accessToken}",
                'Client-Id' => $clientId,
            ])->get('https://api.twitch.tv/helix/users');

            if ($userResp->failed()) {
                throw new \Exception('Falha ao obter perfil Twitch: ' . $userResp->body());
            }

            $first = collect($userResp->json('data'))->first();
            if (!$first || empty($first['id'])) {
                throw new \Exception('Perfil Twitch inválido.');
            }

            $socialUser = new \stdClass();
            $socialUser->id = (string) $first['id'];
            $socialUser->email = (string) ($first['email'] ?? '');
            $socialUser->name = (string) ($first['display_name'] ?? $first['login'] ?? 'Twitch User');
            $socialUser->nickname = (string) ($first['login'] ?? 'twitch_user');
            $socialUser->avatar = (string) ($first['profile_image_url'] ?? null);

            return $this->processUserManual($socialUser, 'twitch');
        } catch (\Throwable $e) {
            Log::error("Twitch login error: " . $e->getMessage());
            return redirect()->route('login')->with('error', 'Erro ao autenticar com Twitch: ' . $e->getMessage());
        }
    }

    protected function handleDiscordCallback(Request $request)
    {
        $code = (string) $request->input('code', '');
        $state = (string) $request->input('state', '');
        $savedState = (string) session('oauth_state_discord', '');
        session()->forget('oauth_state_discord');

        $statePayload = app(DiscordStateService::class)->validate($state);
        $stateValidatedWithSignature = $statePayload !== null;

        if ($code === '') {
            return redirect()->route('login')->with('error', 'Falha ao autenticar com Discord: código não recebido.');
        }

        if (!$stateValidatedWithSignature && ($savedState === '' || !hash_equals($savedState, $state))) {
            Log::warning('Discord OAuth state validation failed', [
                'has_signed_state' => false,
            ]);
            return redirect()->route('login')->with('error', 'Falha ao autenticar com Discord: state inválido.');
        }

        $stateUserId = null;
        $stateIntent = null;
        if ($stateValidatedWithSignature) {
            $stateUserId = (int) ($statePayload['user_id'] ?? 0);
            $stateIntent = trim((string) ($statePayload['intent'] ?? ''));

            Log::info('Discord OAuth signed state validated', [
                'user_id' => $stateUserId,
                'intent' => $stateIntent,
            ]);

            if (Auth::check() && (int) Auth::id() !== $stateUserId) {
                Log::warning('Discord OAuth state user mismatch (different user logged in)', [
                    'session_user_id' => Auth::id(),
                    'state_user_id' => $stateUserId,
                ]);
                return redirect()->route('login')->with('error', 'Sessão inválida para concluir o vínculo Discord.');
            }

            if (!Auth::check()) {
                // Sessão perdida durante o redirect OAuth — restaura a partir do state assinado
                $stateUser = User::find($stateUserId);
                if (!$stateUser) {
                    Log::warning('Discord OAuth signed state: user not found', ['state_user_id' => $stateUserId]);
                    return redirect()->route('login')->with('error', 'Usuário não encontrado. Faça login e tente novamente.');
                }
                Auth::login($stateUser, true);
                Log::info('Discord OAuth: session restored from signed state', ['user_id' => $stateUserId]);
            }
        }

        $clientId = (string) config('services.discord.client_id');
        $clientSecret = (string) config('services.discord.client_secret');
        if ($clientId === '' || $clientSecret === '') {
            return redirect()->route('login')->with('error', 'Discord OAuth não configurado (client_id/client_secret).');
        }

        $redirectUri = $this->discordRedirectUri();

        try {
            $tokenResp = Http::asForm()->post('https://discord.com/api/oauth2/token', [
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $redirectUri,
            ]);

            if ($tokenResp->failed()) {
                throw new \Exception('Falha ao obter token Discord: ' . $tokenResp->body());
            }

            $accessToken = (string) ($tokenResp->json('access_token') ?? '');
            $refreshToken = (string) ($tokenResp->json('refresh_token') ?? '');
            if ($accessToken === '') {
                throw new \Exception('Token Discord vazio.');
            }

            $userResp = Http::withToken($accessToken)->get('https://discord.com/api/users/@me');
            if ($userResp->failed()) {
                throw new \Exception('Falha ao obter perfil Discord: ' . $userResp->body());
            }

            $discordUser = $userResp->json();
            $discordId = trim((string) ($discordUser['id'] ?? ''));
            if ($discordId === '') {
                throw new \Exception('Perfil Discord inválido: id ausente.');
            }

            $username = trim((string) ($discordUser['global_name'] ?? $discordUser['username'] ?? 'Discord User'));
            $nickname = trim((string) ($discordUser['username'] ?? 'discord_user'));
            $avatar = null;
            $avatarHash = trim((string) ($discordUser['avatar'] ?? ''));
            if ($avatarHash !== '') {
                $avatar = "https://cdn.discordapp.com/avatars/{$discordId}/{$avatarHash}.png";
            }

            $socialUser = new \stdClass();
            $socialUser->id = $discordId;
            $socialUser->email = (string) ($discordUser['email'] ?? '');
            $socialUser->name = $username;
            $socialUser->nickname = $nickname;
            $socialUser->avatar = $avatar;
            $socialUser->discord_username = $nickname; // @username do Discord
            $socialUser->oauth_tokens = [
                'access_token' => $accessToken,
                'refresh_token' => $refreshToken,
            ];

            $response = $this->processUserManual($socialUser, 'discord');

            if ($stateValidatedWithSignature && $stateUserId !== null && $stateIntent !== '') {
                $linkedUser = User::find($stateUserId);
                if ($linkedUser) {
                    app(DiscordIntentService::class)->handle($linkedUser, $stateIntent);
                    SyncDiscordRolesJob::dispatch((int) $linkedUser->id);

                    Log::info('Discord intent applied and sync dispatched', [
                        'user_id' => $linkedUser->id,
                        'discord_id' => $linkedUser->discord_id,
                        'intent' => $stateIntent,
                        'mapped_role' => config("discord_roles.{$stateIntent}"),
                    ]);
                }
            }

            return $response;
        } catch (\Throwable $e) {
            Log::error('Discord login error: ' . $e->getMessage());
            return redirect()->route('login')->with('error', 'Erro ao autenticar com Discord: ' . $e->getMessage());
        }
    }

    protected function processUserManual($socialUser, $provider)
    {
        $id = $socialUser->id;
        $email = $socialUser->email;
        $name = $socialUser->name;
        $nickname = $socialUser->nickname;
        $avatar = $socialUser->avatar;

        Log::info("processUserManual started", ['provider' => $provider, 'id' => $id, 'email' => $email]);

        if (Auth::check()) {
            $user = Auth::user();
            Log::info("User already logged in, linking account", ['user_id' => $user->id]);
            $socialIdColumn = $provider . '_id';
            
            $existingUser = User::where($socialIdColumn, $id)->where('id', '!=', $user->id)->first();
            if ($existingUser) {
                Log::warning("Account already linked to another user", ['provider' => $provider, 'social_id' => $id]);
                return redirect()->route('profile')->with('error', "Esta conta {$provider} já está vinculada a outro usuário.");
            }

            $updateData = [
                $socialIdColumn => $id,
                'social_avatar' => $avatar,
            ];

            if ($provider === 'discord' && !empty($socialUser->discord_username)) {
                $updateData['discord_username'] = trim((string) $socialUser->discord_username);
            }

            $avatarColumn = $this->providerAvatarColumn($provider);
            if ($avatarColumn) {
                $updateData[$avatarColumn] = $avatar;
                if ($user->resolveSelectedAvatarSource() === $provider) {
                    $updateData['avatar_source'] = $provider;
                }
            }
            $updateData = array_merge($updateData, $this->providerOAuthColumns($provider, (array) ($socialUser->oauth_tokens ?? [])));

            $user->update($updateData);
            $this->dispatchDiscordRoleSyncIfNeeded($user, $provider);

            Log::info("Account linked successfully", ['user_id' => $user->id, 'provider' => $provider]);
            return redirect()->route('profile')->with('success', "Conta {$provider} vinculada com sucesso!");
        }

        $user = $this->findOrCreateUserManual($socialUser, $provider);

        Auth::login($user, true);
        $this->dispatchDiscordRoleSyncIfNeeded($user, $provider);
        analytics()->track('social_login', ['provider' => $provider]);
        Log::info("User logged in via manual process", ['user_id' => $user->id, 'provider' => $provider]);

        return redirect()->intended(route('dashboard'));
    }

    protected function processUser($socialUser, $provider)
    {
        $id = $socialUser->getId();
        $email = $socialUser->getEmail();
        $name = $socialUser->getName();
        $nickname = $socialUser->getNickname();
        $avatar = $socialUser->getAvatar();

        $internalUser = new \stdClass();
        $internalUser->id = $id;
        $internalUser->email = $email;
        $internalUser->name = $name;
        $internalUser->nickname = $nickname;
        $internalUser->avatar = $avatar;

        return $this->processUserManual($internalUser, $provider);
    }

    /**
     * Find or create a user instance.
     *
     * @param \Laravel\Socialite\Contracts\User $socialUser
     * @param string $provider
     * @return User
     */
    protected function findOrCreateUser($socialUser, $provider)
    {
        $userData = new \stdClass();
        $userData->id = $socialUser->getId();
        $userData->email = $socialUser->getEmail();
        $userData->name = $socialUser->getName();
        $userData->nickname = $socialUser->getNickname();
        $userData->avatar = $socialUser->getAvatar();
        $userData->oauth_tokens = [
            'access_token' => $socialUser->token ?? null,
            'refresh_token' => $socialUser->refreshToken ?? null,
        ];

        return $this->findOrCreateUserManual($userData, $provider);
    }

    protected function findOrCreateUserManual($socialUser, $provider)
    {
        $socialIdColumn = $provider . '_id';
        Log::info("Searching user by {$socialIdColumn}: " . $socialUser->id);
        
        // 1. Tenta achar pelo ID do provider
        $user = User::where($socialIdColumn, $socialUser->id)->first();

        if ($user) {
            Log::info("User found by ID.");
            $updateData = [];
            if ($user->social_avatar !== $socialUser->avatar) {
                $updateData['social_avatar'] = $socialUser->avatar;
            }

            if ($provider === 'discord' && !empty($socialUser->discord_username)) {
                $updateData['discord_username'] = trim((string) $socialUser->discord_username);
            }

            $avatarColumn = $this->providerAvatarColumn($provider);
            if ($avatarColumn && $user->{$avatarColumn} !== $socialUser->avatar) {
                $updateData[$avatarColumn] = $socialUser->avatar;
            }
            $updateData = array_merge($updateData, $this->providerOAuthColumns($provider, (array) ($socialUser->oauth_tokens ?? [])));

            if (!empty($updateData)) {
                $user->update($updateData);
            }
            return $user;
        }

        Log::info("User not found by ID. Searching by email: " . $socialUser->email);

        // 2. Tenta achar pelo email
        $user = User::where('email', $socialUser->email)->first();

        if ($user) {
            Log::info("User found by email. Updating social ID.");
            $updateData = [
                $socialIdColumn => $socialUser->id,
                'social_avatar' => $socialUser->avatar,
            ];

            if ($provider === 'discord' && !empty($socialUser->discord_username)) {
                $updateData['discord_username'] = trim((string) $socialUser->discord_username);
            }

            $avatarColumn = $this->providerAvatarColumn($provider);
            if ($avatarColumn) {
                $updateData[$avatarColumn] = $socialUser->avatar;
            }
            $updateData = array_merge($updateData, $this->providerOAuthColumns($provider, (array) ($socialUser->oauth_tokens ?? [])));

            $user->update($updateData);

            return $user;
        }

        Log::info("User not found. Creating new user.");

        // 3. Cria novo usuário
        $createData = [
            'name' => $socialUser->name ?? $socialUser->nickname,
            'email' => $socialUser->email,
            'username' => $socialUser->nickname ?? explode('@', $socialUser->email)[0] . rand(100, 999), 
            $socialIdColumn => $socialUser->id,
            'social_avatar' => $socialUser->avatar,
            'avatar_source' => $provider,
            'password' => Hash::make(Str::random(16)), 
            'email_verified_at' => now(),
            'is_certified' => true,
            'type' => 'client',
            'is_active' => true,
        ];

        if ($provider === 'discord' && !empty($socialUser->discord_username)) {
            $createData['discord_username'] = trim((string) $socialUser->discord_username);
        }

        $avatarColumn = $this->providerAvatarColumn($provider);
        if ($avatarColumn) {
            $createData[$avatarColumn] = $socialUser->avatar;
        }
        $createData = array_merge($createData, $this->providerOAuthColumns($provider, (array) ($socialUser->oauth_tokens ?? [])));

        $campaignUntil = \App\Models\Setting::get('premium_campaign_until_date');
        if (!empty($campaignUntil)) {
            try {
                $untilDate = \Illuminate\Support\Carbon::parse($campaignUntil);
                if ($untilDate->isFuture() || $untilDate->isToday()) {
                    $createData['premium_granted_from'] = today()->toDateString();
                    $createData['premium_granted_until'] = $untilDate->toDateString();
                    $createData['premium_grant_source'] = 'welcome_campaign';
                    $createData['premium_grant_note'] = 'Liberação automática de campanha de boas-vindas.';
                }
            } catch (\Throwable $e) {}
        }

        return User::create($createData);
    }

    private function dispatchDiscordRoleSyncIfNeeded(User $user, string $provider): void
    {
        $discordId = trim((string) data_get($user, 'discord_id'));
        if ($discordId === '') {
            return;
        }

        SyncDiscordRolesJob::dispatch((int) $user->id);
    }

    private function discordRedirectUri(): string
    {
        $redirectUri = trim((string) config('services.discord.redirect'));

        return $redirectUri !== '' ? $redirectUri : route('social.callback', ['provider' => 'discord']);
    }

    private function providerOAuthColumns(string $provider, array $tokens): array
    {
        if ($provider !== 'discord') {
            return [];
        }

        $accessToken = trim((string) ($tokens['access_token'] ?? ''));
        $refreshToken = trim((string) ($tokens['refresh_token'] ?? ''));

        return [
            'discord_access_token' => $accessToken !== '' ? $accessToken : null,
            'discord_refresh_token' => $refreshToken !== '' ? $refreshToken : null,
        ];
    }
}
