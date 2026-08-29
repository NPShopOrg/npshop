<?php

namespace App\Http\Controllers;

use App\Exceptions\DiscordRateLimitedException;
use App\Jobs\SyncDiscordRolesJob;
use App\Models\Stream;
use App\Models\Task;
use App\Models\User;
use App\Models\Plan;
use App\Models\Order;
use App\Models\UserDefualtView;
use App\Models\Utility;
use App\Models\Badge;
use App\Services\DiscordService;
use App\Services\AccountDeletionService;
use App\Services\UserBadgeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Support\Facades\Storage;

class UserController extends Controller
{
    public function index()
    {
        if (\Auth::user()->can('Manage User')) {
            if (\Auth::user()->type == 'super admin') {
                $users = User::where('created_by', '=', \Auth::user()->creatorId())
                    ->whereIn('type', ['owner', 'padrao'])
                    ->get();
            } else {
                $users = User::where('created_by', \Auth::user()->creatorId())->get();
            }
            if (User::normalizeAccountType(\Auth::user()->type) === \App\Services\UserProfileBadgeService::TYPE_PADRAO) {
                $users = User::where('created_by', '=', \Auth::user()->creatorId())->get();
            } else {
                $users = User::where('created_by', \Auth::user()->id)->get();
            }
            return view('user.index', compact('users'));
        } else {
            return redirect()->back()->with('error', 'Sem permissão para acessar');
        }
    }

    public function create()
    {
        if (\Auth::user()->can('Create User')) {
            if (\Auth::user()->type == 'super admin') {
                $roles = Role::where('created_by', \Auth::user()->creatorId())->get()->pluck('name', 'id');
                $gender = User::$gender;
                $type = User::$type;

                return view('user.create', compact('gender', 'type', 'roles'));
            } else {
                $user = User::find(\Auth::user()->creatorId());
                $total_user = User::where('created_by', $user->creatorId())->count() + 1;
                $plan = Plan::find($user->plan);

                if ($total_user < $plan->max_user || $plan->max_user == -1) {
                    $roles = Role::where('created_by', \Auth::user()->creatorId())->get()->pluck('name', 'id');
                    $gender = User::$gender;
                    $type = User::$type;

                    return view('user.create', compact('gender', 'type', 'roles'));
                } else {
                    return redirect()->back()->with('error', 'Seu plano atingiu o máximo de usuários');
                }
            }
        } else {
            return redirect()->back()->with('error', 'Sem permissão para acessar');
        }
    }

    public
    function store(Request $request)
    {
        if (\Auth::user()->can('Create User')) {
            $default_language = 'pt';

            if (\Auth::user()->type == 'super admin') {
                $validator = \Validator::make(
                    $request->all(),
                    [
                        'name' => 'required|max:120',
                        'email' => 'required|email|unique:users',
                        'password' => 'required|min:6',
                    ]
                );
                if ($validator->fails()) {
                    $messages = $validator->getMessageBag();

                    return redirect()->back()->with('error', $messages->first());
                }

                $user = new User();
                $user['username'] = $request->username;
                $user['name'] = $request->name;
                $user['email'] = $request->email;
                // $user['email_verified_at'] = date("H:i:s");
                $user['password'] = Hash::make($request->password);
                $user['type'] = User::normalizeAccountType('padrao');
                $user['lang'] = !empty($default_language) ? $default_language->value : '';
                $user['created_by'] = \Auth::user()->creatorId();
                $user['plan'] = Plan::first()->id;
                $user->save();
                $role_r = Role::query()->whereIn('name', ['Usuario', 'owner'])->orderBy('id')->first();
                if ($role_r) {
                    $user->assignRole($role_r);
                }
                $user->userDefaultDataRegister($user->id);


                $uArr = [
                    'email' => $user->email,
                    'password' => $request->password,
                ];
                // $resp = Utility::sendEmailTemplate('new_user', [$user->id => $user->email], $uArr);
                $resp = Utility::sendEmailTemplate('new_user', [$user->id => $user->email], $uArr);
                // dd([$user->id => $user->email], $uArr);

                $user->userDefaultDataRegister($user->id);

                return redirect()->back()->with('success', __('User successfully created.') . ((!empty($resp) && $resp['is_success'] == false && !empty($resp['error'])) ? '<br> <span class="text-danger">' . $resp['error'] . '</span>' : ''));
                // return redirect()->back()->with('success', __('User Successfully Inserted.'));
            } else {
                $validator = \Validator::make(
                    $request->all(),
                    [
                        'username' => 'required|max:120',
                        'name' => 'required|max:120',
                        'email' => 'required|email|unique:users',
                        'password' => 'required|min:6',
                        'type' => 'required|string|in:padrao,premium,divulgador,apoiador',
                        'avatar' => 'image',
                    ]
                );
                if ($validator->fails()) {
                    $messages = $validator->getMessageBag();

                    return redirect()->back()->with('error', $messages->first());
                }
                if (!empty($request->avatar)) {
                    $filenameWithExt = $request->file('avatar')->getClientOriginalName();
                    $filename = pathinfo($filenameWithExt, PATHINFO_FILENAME);
                    $extension = $request->file('avatar')->getClientOriginalExtension();
                    $fileNameToStore = $filename . '_' . time() . '.' . $extension;

                    $dir = 'upload/profile/';


                    $url = '';

                    $path = Utility::upload_file($request, 'avatar', $fileNameToStore, $dir, []);
                    if ($path['flag'] == 1) {
                        $url = $path['url'];
                    } else {
                        return redirect()->back()->with('error', __($path['msg']));
                    }
                }

                $objUser = User::find(\Auth::user()->creatorId());
                $total_user = $objUser->countUsers();
                $plan = Plan::find($objUser->plan);
                if ($total_user < $plan->max_user || $plan->max_user == -1) {
                    $role_r = Role::findById($request->user_roles);
                    $user = new User();
                    $user['username'] = $request->username;
                    $user['name'] = $request->name;
                    $user['title'] = $request->title;
                    $user['email'] = $request->email;
                    $user['email_verified_at'] = date('H:i:s');
                    $user['phone'] = $request->phone;
                    $user['gender'] = $request->gender;
                    $user['is_active'] = ($request->is_active == 'on') ? 1 : 0;
                    $user['type'] = User::normalizeAccountType($request->type);
                    $user['user_roles'] = $role_r->id;
                    $user['password'] = Hash::make($request->password);
                    $user['avatar'] = !empty($request->avatar) ? $fileNameToStore : '';
                    $user['created_by'] = \Auth::user()->creatorId();
                    $user->save();

                    $user->assignRole($role_r);

                    $uArr = [
                        'email' => $user->email,
                        'password' => $request->password,
                    ];
                    $resp = Utility::sendEmailTemplate('new_user', [$user->id => $user->email], $uArr);
                    $user->userDefaultDataRegister($user->id);
                    //webhook
                    $module = 'New User';
                    $webhook = Utility::webhookSetting($module);
                    if ($webhook) {
                        $parameter = json_encode($user);
                        // 1 parameter is  URL , 2 parameter is data , 3 parameter is method
                        $status = Utility::WebhookCall($webhook['url'], $parameter, $webhook['method']);
                        if ($status == true) {
                            return redirect()->back()->with('success', __('User successfully created!!'));
                        } else {
                            return redirect()->back()->with('error', __('Webhook call failed.'));
                        }
                    }
                    return redirect()->back()->with('success', __('User Successfully Inserted.'));
                } else {
                    return redirect()->back()->with('error', __('Your user limit is over, Please upgrade plan.'));
                }
            }
        } else {
            return redirect()->back()->with('error', 'Sem permissão para acessar');
        }
    }


    public
    function show($id)
    {
        if (\Auth::user()->can('Show User')) {
            $user = User::find($id);
            $user_roles = $user->user_roles;

            $roles = Role::where('id', $user_roles)->get();
            return view('user.view', compact('user', 'roles'));
        } else {
            return redirect()->back()->with('error', 'Sem permissão para acessar');
        }
    }

    public
    function edit($id)
    {
        if (\Auth::user()->can('Edit User')) {
            $user = User::find($id);
            $gender = User::$gender;
            $type = User::$type;
            $roles = Role::where('created_by', \Auth::user()->creatorId())->get()->pluck('name', 'id');

            // get previous user id
            $previous = User::where('id', '<', $user->id)->max('id');
            // get next user id
            $next = User::where('id', '>', $user->id)->min('id');

            return view('user.edit', compact('user', 'gender', 'type', 'roles', 'previous', 'next'));
        } else {
            return redirect()->back()->with('error', 'Sem permissão para acessar');
        }
    }

    public
    function update(Request $request, $id)
    {
        if (\Auth::user()->can('Edit User')) {
            $user = User::find($id);
            $validator = \Validator::make(
                $request->all(),
                [
                    'username' => 'required|max:120',
                    'name' => 'required|max:120',
                ]
            );
            if ($validator->fails()) {
                $messages = $validator->getMessageBag();

                return redirect()->back()->with('error', $messages->first());
            }

            $role_r = Role::findById($request->user_roles);
            $user['username'] = $request->username;
            $user['name'] = $request->name;
            $user['title'] = $request->title;
            $user['phone'] = $request->phone;
            $user['gender'] = $request->gender;
            $user['is_active'] = ($request->is_active == 'on') ? 1 : 0;
            $user['type'] = $role_r->name;
            $user['user_roles'] = $role_r->id;
            $user->update();

            $user->assignRole($role_r);
            Stream::create(
                [
                    'user_id' => \Auth::user()->id,
                    'created_by' => \Auth::user()->creatorId(),
                    'log_type' => 'atualizado',
                    'remark' => json_encode(
                        [
                            'owner_name' => \Auth::user()->username,
                            'title' => 'user',
                            'stream_comment' => '',
                            'user_name' => $request->name,
                        ]
                    ),
                ]
            );

            return redirect()->back()->with('success', __('User Successfully Updated.'));
        } else {
            return redirect()->back()->with('error', 'Sem permissão para acessar');
        }
    }

    public
    function destroy($id)
    {
        if (\Auth::user()->can('Delete User')) {
            $user = User::find($id);
            $user->delete();

            return redirect()->back()->with('success', __('User Successfully Deleted.'));
        } else {
            return redirect()->back()->with('error', 'Sem permissão para acessar');
        }
    }


    public
    function grid()
    {

        if (\Auth::user()->can('Manage User')) {
            if (User::normalizeAccountType(\Auth::user()->type) === \App\Services\UserProfileBadgeService::TYPE_PADRAO || \Auth::user()->type == 'Manager') {
                $users = User::where('created_by', \Auth::user()->creatorId())->get();
            } else {
                $users = User::where('created_by', '=', \Auth::user()->creatorId())
                    ->whereIn('type', ['owner', 'padrao'])
                    ->get();
            }

            $defualtView = new UserDefualtView();
            $defualtView->route = \Request::route()->getName();
            $defualtView->module = 'user';
            $defualtView->view = 'grid';

            User::userDefualtView($defualtView);
            return view('user.grid', compact('users'));
        } else {
            return redirect()->back()->with('error', 'Sem permissão para acessar');
        }
    }

    public
    function profile(DiscordService $discordService)
    {
        $userDetail = \Auth::user();
        app(UserBadgeService::class)->syncForUser($userDetail);
        $userDetail->load([
            'badges' => fn($q) => $q->where('is_active', true)->orderByDesc('priority'),
            'primaryBadge',
            'referredBy:id,name,referral_code',
        ]);

        $allBadges = Badge::query()
            ->where('is_active', true)
            ->orderByDesc('priority')
            ->get();

        $earnedBadgeIds = $userDetail->badges->pluck('id')->all();
        $profileShareUrl = route('user.badges.public', ['user' => $userDetail->id]);

        $donationHistory = $userDetail->donations()
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();
        $premiumSupportSnapshot = $userDetail->annualSupportStatusSnapshot();

        $isSupporter = \App\Models\Donation::where('user_id', $userDetail->id)
            ->where('status', 'approved')
            ->whereBetween('paid_at', [now()->subMonths(12), now()])
            ->exists();

        // Assinatura recorrente mais recente (mensal + id de gateway) — pra oferecer o
        // cancelamento self-service e mostrar o estado (ativa/renovação cancelada).
        $recurringSubscription = \App\Http\Controllers\SubscriptionController::recurringDonation($userDetail);

        $discordStatus = [
            'configured' => $discordService->isConfigured(),
            'linked' => trim((string) ($userDetail->discord_id ?? '')) !== '',
            'is_member' => null,
            'beta_role_id' => trim((string) (config('services.discord.roles.beta_testers') ?: config('services.discord.roles.beta'))),
            'has_beta_role' => null,
            'role_ids' => [],
            'discord_username' => null,
            'discord_nick' => null,
            'error' => null,
        ];

        if ($discordStatus['configured'] && $discordStatus['linked']) {
            try {
                $member = $discordService->fetchMember($userDetail);
                $roleIds = is_array($member) && is_array(data_get($member, 'roles'))
                    ? array_values(array_unique(array_map('strval', data_get($member, 'roles'))))
                    : [];
                $discordStatus['is_member'] = $member !== null;
                $discordStatus['role_ids'] = $roleIds;

                if ($discordStatus['beta_role_id'] !== '') {
                    $discordStatus['has_beta_role'] = in_array($discordStatus['beta_role_id'], $roleIds, true);
                }

                if ($member !== null) {
                    $globalName = trim((string) data_get($member, 'user.global_name', ''));
                    $username   = trim((string) data_get($member, 'user.username', ''));
                    $serverNick = trim((string) data_get($member, 'nick', ''));
                    $discordStatus['discord_username'] = $globalName ?: $username;
                    $discordStatus['discord_nick']     = $serverNick ?: ($globalName ?: $username);
                }
            } catch (\Throwable $e) {
                $discordStatus['error'] = $e->getMessage();
            }
        }

        return view('user.profile', compact(
            'userDetail',
            'recurringSubscription',
            'donationHistory',
            'premiumSupportSnapshot',
            'isSupporter',
            'allBadges',
            'earnedBadgeIds',
            'profileShareUrl',
            'discordStatus'
        ));
    }

    public function syncDiscordRoles(Request $request, DiscordService $discordService)
    {
        $user = Auth::user();
        $discordId = trim((string) data_get($user, 'discord_id'));
        if ($discordId === '') {
            return redirect()->route('profile')->with('error', 'Conta Discord ainda não conectada.');
        }

        if (!$discordService->isConfigured()) {
            return redirect()->route('profile')->with('error', 'Integração Discord não está configurada no servidor.');
        }

        try {
            SyncDiscordRolesJob::dispatchSync((int) $user->id);
        } catch (DiscordRateLimitedException $e) {
            return redirect()
                ->route('profile')
                ->with('error', "Discord limitou temporariamente a sincronização. Tente novamente em {$e->retryAfterSeconds()}s.");
        } catch (\Throwable $e) {
            return redirect()->route('profile')->with('error', 'Falha ao sincronizar cargos do Discord: ' . $e->getMessage());
        }

        try {
            if (!$discordService->isUserInGuild($user)) {
                return redirect()->route('profile')->with('success', 'Conta conectada. Entre no servidor do Discord para concluir a atribuição de cargos.');
            }
        } catch (\Throwable) {
            // Ignora validação final de status para não bloquear resposta positiva da sync.
        }

        return redirect()->route('profile')->with('success', 'Sincronização de cargos no Discord concluída.');
    }

    public function updatePrimaryBadge(Request $request)
    {
        $user = Auth::user();
        app(UserBadgeService::class)->syncForUser($user);

        $data = $request->validate([
            'badge_id' => 'nullable|integer|exists:badges,id',
        ]);

        $badgeId = $data['badge_id'] ?? null;
        if ($badgeId !== null) {
            $ownsBadge = $user->badges()->where('badges.id', (int)$badgeId)->exists();
            if (!$ownsBadge) {
                return redirect()->route('profile')->with('error', 'Você só pode fixar badges já desbloqueados.');
            }
        }

        $user->primary_badge_id = $badgeId ? (int)$badgeId : null;
        $user->save();

        return redirect()->route('profile')->with('success', 'Badge principal atualizado.');
    }

    public function applyReferralCode(Request $request)
    {
        $user = Auth::user();
        if (!$user) {
            return redirect()->route('login');
        }

        if (!empty($user->referred_by_user_id)) {
            return redirect()->route('profile')->with('error', 'Sua conta já está vinculada a um divulgador.');
        }

        $data = $request->validate([
            'referral_code' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9]+$/'],
        ]);

        $referralCode = strtoupper(trim((string) $data['referral_code']));
        $referrer = User::query()
            ->whereRaw('UPPER(referral_code) = ?', [$referralCode])
            ->first();

        if (!$referrer || !$referrer->canUseReferralProgram()) {
            return redirect()->route('profile')->with('error', 'Código de referral inválido.');
        }

        if ((int) $referrer->id === (int) $user->id) {
            return redirect()->route('profile')->with('error', 'Você não pode usar o próprio código de referral.');
        }

        $user->referred_by_user_id = (int) $referrer->id;
        $user->save();

        return redirect()->route('profile')->with('success', 'Conta vinculada ao divulgador com sucesso.');
    }

    public function connectReferralByUrl(Request $request, string $code)
    {
        $user = Auth::user();
        if (!$user) {
            return redirect()->route('login');
        }

        if (!empty($user->referred_by_user_id)) {
            return redirect()->route('profile')->with('error', 'Sua conta já está vinculada a um divulgador.');
        }

        $referralCode = strtoupper(trim((string) $code));
        if ($referralCode === '' || !preg_match('/^[A-Z0-9]{1,32}$/', $referralCode)) {
            return redirect()->route('profile')->with('error', 'Link de referral inválido.');
        }

        $referrer = User::query()
            ->whereRaw('UPPER(referral_code) = ?', [$referralCode])
            ->first();

        if (!$referrer || !$referrer->canUseReferralProgram()) {
            return redirect()->route('profile')->with('error', 'Link de referral inválido ou expirado.');
        }

        if ((int) $referrer->id === (int) $user->id) {
            return redirect()->route('profile')->with('error', 'Você não pode se vincular ao próprio código.');
        }

        $user->referred_by_user_id = (int) $referrer->id;
        $user->save();

        return redirect()->route('profile')->with('success', 'Vínculo com divulgador realizado com sucesso.');
    }

    public function publicBadges(User $user)
    {
        app(UserBadgeService::class)->syncForUser($user);
        $user->load([
            'badges' => fn($q) => $q->where('is_active', true)->orderByDesc('priority'),
            'primaryBadge',
        ]);

        $stats = [
            'games' => \App\Models\Game::where('user_id', $user->id)->count(),
            'saves' => \App\Models\Save::where('user_id', $user->id)->count(),
            'posts' => \App\Models\Post::where('user_id', $user->id)->count(),
        ];

        return view('user.badges_public', [
            'profileUser' => $user,
            'stats' => $stats,
        ]);
    }

    public
    function editprofile(Request $request)
    {
        $userDetail = \Auth::user();

        $user = User::findOrFail($userDetail['id']);
        $this->validate(
            $request,
            [
                'name' => 'required|max:120',
                'email' => 'required|email|unique:users,email,' . $userDetail['id'],
                'profile' => 'image',
            ]
        );

        if ($request->hasFile('profile')) {
            $filenameWithExt = $request->file('profile')->getClientOriginalName();
            $filename = pathinfo($filenameWithExt, PATHINFO_FILENAME);
            $extension = $request->file('profile')->getClientOriginalExtension();
            $fileNameToStore = $filename . '_' . time() . '.' . $extension;

            $dir = 'upload/profile/';

            $image_path = $dir . $userDetail['avatar'];

            if (\File::exists($image_path)) {
                \File::delete($image_path);
            }

            $url = '';

            $path = Utility::upload_file($request, 'profile', $fileNameToStore, $dir, []);
            if ($path['flag'] == 1) {
                $url = $path['url'];
            } else {
                return redirect()->route('profile', \Auth::user()->id)->with('error', __($path['msg']));
            }
        }

        if (!empty($request->profile)) {
            $user['avatar'] = $fileNameToStore;
        }
        $user['name'] = $request['name'];
        $user['email'] = $request['email'];
        $user['address'] = $request['address'];
        $user['number'] = $request['number'];
        $user['unit'] = $request['unit'];
        $user['city'] = $request['city'];
        $user['state'] = $request['state'];
        $user['cep'] = Utility::OnlyNumbers($request['cep']);
        $user['celular'] = Utility::OnlyNumbers($request['celular']);
        $user['phone'] = Utility::OnlyNumbers($request['phone']);
        $user->save();

        return redirect()->back()->with('success', 'Perfil atualizado!');
    }

    public function updatePassword(Request $request)
    {
        if (\Auth::Check()) {
            $request->validate(
                [
                    'current_password' => 'required',
                    'new_password' => 'required|min:6',
                    'confirm_password' => 'required|same:new_password',
                ]
            );
            $objUser = \Auth::user();
            $request_data = $request->All();
            $current_password = $objUser->password;
            if (Hash::check($request_data['current_password'], $current_password)) {
                $user_id = \Auth::User()->id;
                $obj_user = User::find($user_id);
                $obj_user->password = Hash::make($request_data['new_password']);;
                $obj_user->save();

                return redirect()->route('profile', $objUser->id)->with('success', __('Senha atualizada!'));
            } else {
                return redirect()->route('profile', $objUser->id)->with('error', __('Sua senha atual está incorreta'));
            }
        } else {
            return redirect()->route('profile', \Auth::user()->id)->with('error', __('Algo deu errado'));
        }
    }

    public function updateAccount(Request $request)
    {
        $user = Auth::user();

        $data = $request->validate([
            'name'         => ['required','string','max:255'],
            'email'        => ['required','email','max:255','unique:users,email,'. $user->id],
            'address'      => ['nullable','string','max:255'],
            'number'       => ['nullable','string','max:30'],
            'neighborhood' => ['nullable','string','max:120'],
            'city'         => ['nullable','string','max:120'],
            'state'        => ['nullable','string','max:2'],
            'cep'          => ['nullable','string','max:20'],
            'phone'        => ['nullable','string','max:30'],
            'celular'      => ['nullable','string','max:30'],
            'avatar'       => ['sometimes','file','image','max:5120'],
            'avatar_source' => ['nullable','in:auto,local,google,github,microsoft,twitch'],
            'social_profile_private' => ['nullable', 'boolean'],
            'social_dm_privacy' => ['nullable', 'in:everyone,followers,nobody'],
            'social_contact_privacy' => ['nullable', 'in:everyone,followers,nobody'],
        ]);

        $selectedSource = (string) ($data['avatar_source'] ?? $user->resolveSelectedAvatarSource());
        $connected = [
            'google' => !empty($user->google_id),
            'github' => !empty($user->github_id),
            'microsoft' => !empty($user->microsoft_id),
            'twitch' => !empty($user->twitch_id),
        ];

        if (isset($connected[$selectedSource]) && !$connected[$selectedSource]) {
            $selectedSource = User::AVATAR_SOURCE_LOCAL;
        }

        $data['avatar_source'] = $selectedSource;
        $data['use_social_avatar'] = $selectedSource !== User::AVATAR_SOURCE_LOCAL;

        // Normalizações simples
        foreach (['cep','phone','celular'] as $k) {
            if (isset($data[$k])) $data[$k] = preg_replace('/\D+/', '', $data[$k]);
        }

        $data['social_profile_private'] = $request->boolean('social_profile_private');
        $data['social_dm_privacy'] = (string) ($data['social_dm_privacy'] ?? User::SOCIAL_PRIVACY_EVERYONE);
        $data['social_contact_privacy'] = (string) ($data['social_contact_privacy'] ?? User::SOCIAL_PRIVACY_FOLLOWERS);

        if ($request->hasFile('avatar')) {
             // Remove avatar antigo se existir e não for o padrão
             if ($user->avatar && $user->avatar !== 'avatar.png') {
                 $oldPath = 'upload/profile/' . $user->avatar;
                 if (\Illuminate\Support\Facades\Storage::disk('public')->exists($oldPath)) {
                     \Illuminate\Support\Facades\Storage::disk('public')->delete($oldPath);
                 }
             }

            $path = $request->file('avatar')->store('upload/profile', 'public');
            $data['avatar'] = basename($path);
        }

        $user->fill($data)->save();

        return back()->with('success', 'Perfil atualizado com sucesso.');
    }

    public function updateTinfoilPassword(Request $request)
    {
        $data = $request->validate([
            'password' => ['required', 'string', 'min:4', 'max:8', 'regex:/^[A-Za-z0-9]+$/'],
        ]);

        $user = Auth::user();
        $user->tinfoilpassword = (string) $data['password'];
        $user->save();

        return back()->with('success', 'Senha Tinfoil atualizada.');
    }

    public function erasePrivacy(Request $request)
    {
        $request->validate([
            'current_password' => ['required', 'string'],
        ]);

        $user = Auth::user();
        if (!$user || !Hash::check((string) $request->input('current_password'), (string) $user->password)) {
            return redirect()->route('profile')->with('error', 'Senha atual inválida.');
        }

        DB::transaction(function () use ($user) {
            $userId = (int) $user->id;
            $userColumns = array_flip(Schema::getColumnListing('users'));

            $updates = [
                'google_token' => null,
                'google_refresh_token' => null,
                'google_id' => null,
                'onedrive_token' => null,
                'onedrive_refresh_token' => null,
                'microsoft_id' => null,
                'discord_id' => null,
                'discord_username' => null,
                'discord_avatar' => null,
                'discord_access_token' => null,
                'discord_refresh_token' => null,
                'github_id' => null,
                'twitch_id' => null,
                'avatar_source' => User::AVATAR_SOURCE_LOCAL,
                'use_social_avatar' => false,
                'social_profile_private' => true,
                'social_dm_privacy' => User::SOCIAL_PRIVACY_NOBODY,
                'social_contact_privacy' => User::SOCIAL_PRIVACY_NOBODY,
                'remember_token' => null,
            ];

            $safeUpdates = [];
            foreach ($updates as $column => $value) {
                if (isset($userColumns[$column])) {
                    $safeUpdates[$column] = $value;
                }
            }

            if (!empty($safeUpdates)) {
                DB::table('users')->where('id', $userId)->update($safeUpdates);
            }

            if (Schema::hasTable('account_deletion_tokens')) {
                DB::table('account_deletion_tokens')->where('user_id', $userId)->delete();
            }

            if (Schema::hasTable('personal_access_tokens')) {
                DB::table('personal_access_tokens')
                    ->where('tokenable_type', User::class)
                    ->where('tokenable_id', $userId)
                    ->delete();
            }

            if (Schema::hasTable('sessions') && Schema::hasColumn('sessions', 'user_id')) {
                DB::table('sessions')->where('user_id', $userId)->delete();
            }
        });

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/')->with('success', 'Dados sensíveis da conta foram removidos.');
    }

    /**
     * Página dedicada de confirmação de exclusão de conta (antes era modal).
     */
    public function confirmAccountDeletion()
    {
        return view('user.account_delete');
    }

    public function destroyOwnAccount(Request $request, AccountDeletionService $accountDeletionService)
    {
        $request->validate([
            'current_password' => ['required', 'string'],
            'confirm_account_deletion' => ['accepted'],
        ]);

        $user = Auth::user();
        if (!$user || !Hash::check((string) $request->input('current_password'), (string) $user->password)) {
            return redirect()->route('profile')->with('error', 'Senha atual inválida.');
        }

        if ($user->isSuperAdmin()) {
            return redirect()->route('profile')->with('error', 'Conta super admin não pode ser excluída por este fluxo.');
        }

        $deletionName = (string) ($user->name ?? '');
        $deletionEmail = (string) ($user->email ?? '');
        if ($deletionEmail !== '') {
            Mail::to($deletionEmail)->send(new \App\Mail\AccountDeletedConfirmationMail($deletionName, $deletionEmail));
        }

        Auth::logout();
        $accountDeletionService->deleteUser($user);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/')->with('success', 'Sua conta e dados relacionados foram excluídos.');
    }

    public function changeMode()
    {
        $current = (string) session('user.view_mode', 'list');
        $next = $current === 'grid' ? 'list' : 'grid';
        session(['user.view_mode' => $next]);

        return back();
    }

    public function employeePassword($id)
    {
        if (!Auth::user()->can('Edit User')) {
            return redirect()->back()->with('error', 'Sem permissão para acessar');
        }

        $resolvedId = $id;
        if (!is_numeric($resolvedId)) {
            try {
                $resolvedId = Crypt::decryptString((string) $id);
            } catch (\Throwable) {
                return redirect()->back()->with('error', 'Identificador inválido');
            }
        }

        $user = User::findOrFail((int) $resolvedId);

        return view('user.reset', compact('user'));
    }

    public function employeePasswordReset(Request $request, $id)
    {
        if (!Auth::user()->can('Edit User')) {
            return redirect()->back()->with('error', 'Sem permissão para acessar');
        }

        $resolvedId = $id;
        if (!is_numeric($resolvedId)) {
            try {
                $resolvedId = Crypt::decryptString((string) $id);
            } catch (\Throwable) {
                return redirect()->back()->with('error', 'Identificador inválido');
            }
        }

        $data = $request->validate([
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        $user = User::findOrFail((int) $resolvedId);
        $user->password = Hash::make((string) $data['password']);
        $user->save();

        return back()->with('success', 'Senha do usuário atualizada.');
    }

}
