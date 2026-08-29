<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Utility;
use App\Models\User;
use App\Models\Plan;
use App\Providers\RouteServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use App\Models\LoginDetail;
use Illuminate\Validation\ValidationException;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     *
     * @return \Illuminate\View\View
     */
    public function create()
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     *
     * @param \App\Http\Requests\Auth\LoginRequest $request
     * @return \Illuminate\Http\RedirectResponse
     */

    public function __construct()
    {
        if (!file_exists(storage_path() . "/installed")) {
            header('location:install');
            die;
        }
    }

    /*protected function authenticated(Request $request, $user)
    {
        if($user->delete_status == 1)
        {
            auth()->logout();
        }

        return redirect('/check');
    }*/

    public function store(LoginRequest $request)
    {
        $validation = [];
        $this->validate($request, $validation);

        $request->authenticate();
        $user = Auth::user();

        $twoFactorEnabled = (bool)($user->two_factor_enabled ?? false) && !empty($user->two_factor_secret);
        if ($twoFactorEnabled) {
            $request->session()->put('auth_2fa_pending', [
                'user_id' => $user->id,
                'remember' => $request->boolean('remember'),
                'at' => now()->timestamp,
            ]);

            Auth::logout();
            $request->session()->regenerate();

            return redirect()->route('two-factor.challenge');
        }

        return $this->completeLogin($request, $user);
    }

    public function showTwoFactorChallenge(Request $request)
    {
        if (!$request->session()->has('auth_2fa_pending')) {
            return redirect()->route('login');
        }

        return view('auth.two-factor-challenge');
    }

    public function verifyTwoFactorChallenge(Request $request)
    {
        $pending = $request->session()->get('auth_2fa_pending');
        if (!$pending || empty($pending['user_id'])) {
            return redirect()->route('login');
        }

        if (((int)($pending['at'] ?? 0) + 600) < now()->timestamp) {
            $request->session()->forget('auth_2fa_pending');
            return redirect()->route('login')->with('error', 'Sessão de 2FA expirada. Faça login novamente.');
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'max:16'],
        ]);

        $user = User::find((int)$pending['user_id']);
        if (!$user || !(bool)($user->two_factor_enabled ?? false) || empty($user->two_factor_secret)) {
            $request->session()->forget('auth_2fa_pending');
            return redirect()->route('login')->with('error', 'Configuração 2FA inválida. Faça login novamente.');
        }

        try {
            $secret = Crypt::decryptString((string)$user->two_factor_secret);
        } catch (\Throwable) {
            $request->session()->forget('auth_2fa_pending');
            throw ValidationException::withMessages([
                'code' => 'Não foi possível validar o segredo 2FA.',
            ]);
        }

        $code = preg_replace('/\D/', '', (string)$data['code']);
        if (!$this->verifyTotp($secret, $code)) {
            throw ValidationException::withMessages([
                'code' => 'Código inválido.',
            ]);
        }

        Auth::loginUsingId((int)$user->id, (bool)($pending['remember'] ?? false));
        $request->session()->forget('auth_2fa_pending');

        return $this->completeLogin($request, $user);
    }

    public function showLoginForm()
    {
        return view('auth.login');
    }

    public function showLinkRequestForm()
    {
        return view('auth.forgot-password');
    }

    /**
     * Destroy an authenticated session.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function destroy(Request $request)
    {

        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }

    private function completeLogin(Request $request, User $user)
    {
        $request->session()->regenerate();

        $user->forceFill(['last_login_at' => now()])->save();
        $ip = '49.36.83.154'; // This is static ip address
        $query = @unserialize(file_get_contents('http://ip-api.com/php/' . $ip));
        $whichbrowser = new \WhichBrowser\Parser($_SERVER['HTTP_USER_AGENT']);
        if ($whichbrowser->device->type == 'bot') {
            return redirect()->intended(RouteServiceProvider::HOME);
        }
        $referrer = isset($_SERVER['HTTP_REFERER']) ? parse_url($_SERVER['HTTP_REFERER']) : null;
        $query['browser_name'] = $whichbrowser->browser->name ?? null;
        $query['os_name'] = $whichbrowser->os->name ?? null;
        $query['browser_language'] = isset($_SERVER['HTTP_ACCEPT_LANGUAGE']) ? mb_substr($_SERVER['HTTP_ACCEPT_LANGUAGE'], 0, 2) : null;
        $query['device_type'] = get_device_type($_SERVER['HTTP_USER_AGENT']);
        $query['referrer_host'] = !empty($referrer['host']);
        $query['referrer_path'] = !empty($referrer['path']);

        date_default_timezone_set('America/Sao_Paulo');

        $json = json_encode($query);
        $authed = \Auth::user();
        $authType = \App\Models\User::normalizeAccountType($authed->type);

        if ($authType !== 'super admin') {
            LoginDetail::create([
                'user_id' => $authed->id,
                'ip' => $ip,
                'date' => date('Y-m-d H:i:s'),
                'details' => $json,
                'created_by' => $authed->creatorId(),
            ]);
        }

        if ($authed->delete_status == 1) {
            auth()->logout();
        }
        if ($authType === 'super admin') {
            $plan = Plan::find($authed->plan);
            if ($plan && $plan->duration != 'lifetime') {
                $datetime1 = new \Datetime($authed->plan_expire_date);
                $datetime2 = new \Datetime(date('Y-m-d'));
                $interval = $datetime2->diff($datetime1);
                $days = $interval->format('%r%a');
                if ($days <= 0) {
                    $authed->assignPlan(1);

                    return redirect()->intended(RouteServiceProvider::HOME)->with('error', 'Seu plano expirou');
                }
            }
        }
        analytics()->track('login', ['method' => 'web']);

        return redirect()->intended(RouteServiceProvider::HOME);
    }

    private function verifyTotp(string $secret, string $code, int $window = 1): bool
    {
        if (!preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $timeSlice = (int) floor(time() / 30);
        for ($i = -$window; $i <= $window; $i++) {
            if (hash_equals($this->totpCode($secret, $timeSlice + $i), $code)) {
                return true;
            }
        }

        return false;
    }

    private function totpCode(string $secret, int $timeSlice): string
    {
        $key = $this->base32Decode($secret);
        if ($key === '') {
            return '000000';
        }

        $time = pack('N*', 0) . pack('N*', $timeSlice);
        $hash = hash_hmac('sha1', $time, $key, true);
        $offset = ord(substr($hash, -1)) & 0x0F;
        $binary = (
            ((ord($hash[$offset]) & 0x7F) << 24) |
            ((ord($hash[$offset + 1]) & 0xFF) << 16) |
            ((ord($hash[$offset + 2]) & 0xFF) << 8) |
            (ord($hash[$offset + 3]) & 0xFF)
        );

        return str_pad((string)($binary % 1000000), 6, '0', STR_PAD_LEFT);
    }

    private function base32Decode(string $value): string
    {
        $value = strtoupper(preg_replace('/[^A-Z2-7]/', '', $value));
        if ($value === '') {
            return '';
        }

        $map = array_flip(str_split('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'));
        $buffer = 0;
        $bitsLeft = 0;
        $output = '';

        foreach (str_split($value) as $char) {
            if (!isset($map[$char])) {
                continue;
            }

            $buffer = ($buffer << 5) | $map[$char];
            $bitsLeft += 5;

            if ($bitsLeft >= 8) {
                $bitsLeft -= 8;
                $output .= chr(($buffer >> $bitsLeft) & 0xFF);
            }
        }

        return $output;
    }
}

function get_device_type($user_agent)
{
    $mobile_regex = '/(?:phone|windows\s+phone|ipod|blackberry|(?:android|bb\d+|meego|silk|googlebot) .+? mobile|palm|windows\s+ce|opera mini|avantgo|mobilesafari|docomo)/i';
    $tablet_regex = '/(?:ipad|playbook|(?:android|bb\d+|meego|silk)(?! .+? mobile))/i';
    if (preg_match_all($mobile_regex, $user_agent)) {
        return 'mobile';
    } else {
        if (preg_match_all($tablet_regex, $user_agent)) {
            return 'tablet';
        } else {
            return 'desktop';
        }
    }
}
