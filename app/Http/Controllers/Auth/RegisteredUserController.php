<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\FtpController;
use App\Models\User;
use App\Models\Plan;
use App\Models\Utility;
use App\Providers\RouteServiceProvider;
use AWS\CRT\HTTP\Message;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Spatie\Permission\Models\Role;
use App\Services\UserProfileBadgeService;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     *
     * @return \Illuminate\View\View
     */

    public function __construct()
    {
        $this->middleware('guest');
    }

    public function create()
    {
        return view('auth.register', [
            'referralCode' => strtoupper(trim((string) request()->query('ref', ''))),
        ]);
    }


    /**
     * Handle an incoming registration request.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Contracts\Foundation\Application|\Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'referral_code' => [
                'nullable',
                'string',
                'max:32',
                function ($attribute, $value, $fail) {
                    $code = strtoupper(trim((string) $value));
                    if ($code === '') {
                        return;
                    }

                    $referrer = User::query()
                        ->whereRaw('UPPER(referral_code) = ?', [$code])
                        ->first();

                    if (!$referrer || !$referrer->canUseReferralProgram()) {
                        $fail('Código de indicação inválido.');
                    }
                },
            ],
        ]);

        $referralCode = strtoupper(trim((string) $request->input('referral_code', '')));
        $referrerId = null;
        if ($referralCode === '') {
	  $referralCode = 'NPSHOP';
	}
        if ($referralCode !== '') {
            $referrerId = User::query()
                ->whereRaw('UPPER(referral_code) = ?', [$referralCode])
                ->value('id');
        }

        $payload = [
            'username' => $request->name,
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'type' => UserProfileBadgeService::TYPE_PADRAO,
            'lang' => 'pt',
            'title' => '-',
            'avatar' => '',
            'created_by' => 1,
            'referred_by_user_id' => $referrerId,
        ];

        $campaignUntil = \App\Models\Setting::get('premium_campaign_until_date');
        if (!empty($campaignUntil)) {
            try {
                $untilDate = \Illuminate\Support\Carbon::parse($campaignUntil);
                if ($untilDate->isFuture() || $untilDate->isToday()) {
                    $payload['premium_granted_from'] = today()->toDateString();
                    $payload['premium_granted_until'] = $untilDate->toDateString();
                    $payload['premium_grant_source'] = 'welcome_campaign';
                    $payload['premium_grant_note'] = 'Liberação automática de campanha de boas-vindas.';
                }
            } catch (\Throwable $e) {}
        }

        $user = User::create($payload);
        app(UserProfileBadgeService::class)->sync($user, UserProfileBadgeService::TYPE_PADRAO);

        event(new Registered($user));
        Auth::login($user);
        return redirect()->route('verification.notice')->with('status', 'verification-link-sent');
    }

    public function showRegistrationForm()
    {
        return view('auth.register', [
            'referralCode' => strtoupper(trim((string) request()->query('ref', ''))),
        ]);
    }
}
