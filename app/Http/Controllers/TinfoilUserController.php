<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use App\Models\TinfoilUser;
use Illuminate\Support\Str;

class TinfoilUserController extends Controller
{
    private function ensurePremium(Request $request): void
    {
        $user = $request->user();
        if (!$user || !$user->hasReachedAnnualSupport()) {
            abort(403, 'Premium required.');
        }
    }

    // lista os tinfoil users do usuário autenticado
    public function index(Request $request)
    {
        $this->ensurePremium($request);
        $user = $request->user();
        return response()->json($user->tinfoilUsers()->get());
    }

    // cria um novo tinfoil user vinculado ao user autenticado
    public function store(Request $request)
    {
        $this->ensurePremium($request);

        $validated = $request->validate(
            [
                'username' => ['required','regex:/^[A-Za-z0-9]+$/','min:4','max:8','unique:tinfoil_users,username'],
                'password' => ['required','regex:/^[A-Za-z0-9]+$/','min:4','max:8'],
                'label'    => ['nullable','string','max:64'],
            ],
            [
                'username.required'  => 'O username é obrigatório.',
                'username.regex'     => 'O username deve conter apenas letras ASCII e números (A-Z, a-z, 0-9).',
                'username.min'       => 'O username deve ter no mínimo :min caracteres.',
                'username.max'       => 'O username deve ter no máximo :max caracteres.',
                'username.unique'    => 'Este username já está em uso.',
                'password.required'  => 'A senha é obrigatória.',
                'password.regex'     => 'A senha deve conter apenas letras ASCII e números (A-Z, a-z, 0-9).',
                'password.min'       => 'A senha deve ter no mínimo :min caracteres.',
                'password.max'       => 'A senha deve ter no máximo :max caracteres.',
                'label.max'          => 'O rótulo deve ter no máximo :max caracteres.',
            ]
        );

        $username = $validated['username'];
        $password = $validated['password'];

        $t = TinfoilUser::create([
            'user_id'  => $request->user()->id,
            'username' => $username,
            'password' => Hash::make($password),
            'label'    => $validated['label'] ?? null,
            'active'   => true,
        ]);

        // Retorna a senha em texto só no momento da criação (única vez)
        return response()->json([
            'id' => $t->id,
            'username' => $username,
            'password' => $password, // MOSTRAR APENAS NO CREATE, não armazenar em claro
            'label' => $t->label,
        ], 201);
    }

    public function checkUsername(Request $request)
    {
        $this->ensurePremium($request);

        $raw = trim((string) $request->query('username', ''));
        $normalized = strtolower(preg_replace('/[^a-z0-9]/i', '', substr($raw, 0, 8)) ?? '');
        $errors = [];

        if ($raw === '') {
            $errors[] = 'Digite um username entre 4 e 8 caracteres.';
        }

        if ($raw !== '' && !preg_match('/^[A-Za-z0-9]+$/', $raw)) {
            $errors[] = 'Use apenas letras e números (sem espaço e sem símbolo).';
        }

        if ($raw !== '' && strlen($raw) < 4) {
            $errors[] = 'Mínimo de 4 caracteres.';
        }

        if (strlen($raw) > 8) {
            $errors[] = 'Máximo de 8 caracteres.';
        }

        $exists = false;
        if (empty($errors) && $normalized !== '') {
            $exists = TinfoilUser::query()->where('username', $normalized)->exists();
            if ($exists) {
                $errors[] = 'Este username já está em uso.';
            }
        }

        return response()->json([
            'input' => $raw,
            'normalized' => $normalized,
            'available' => !empty($errors) ? false : !$exists,
            'errors' => $errors,
            'suggestions' => $this->buildUsernameSuggestions($normalized !== '' ? $normalized : $raw),
        ]);
    }

    public function destroy(Request $request, \App\Models\TinfoilUser $tinfoilUser)
    {
        $this->ensurePremium($request);
        // 403 se não for do usuário logado
        if ($tinfoilUser->user_id !== $request->user()->id) {
            abort(403, 'This action is unauthorized.');
        }

        $tinfoilUser->delete();
        return response()->json(['deleted' => true]);
    }

    private function buildUsernameSuggestions(string $seed, int $limit = 5): array
    {
        $limit = max(1, min(8, $limit));
        $base = strtolower(preg_replace('/[^a-z0-9]/i', '', $seed) ?? '');
        $base = Str::limit($base, 8, '');
        $base = $base !== '' ? $base : 'np';

        $suggestions = [];
        $tries = 0;

        while (count($suggestions) < $limit && $tries < 200) {
            $tries++;
            $suffixLen = random_int(1, 4);
            $suffix = '';
            for ($i = 0; $i < $suffixLen; $i++) {
                $suffix .= (string) random_int(0, 9);
            }

            $take = max(1, min(8 - strlen($suffix), strlen($base)));
            $candidate = substr($base, 0, $take) . $suffix;

            if (strlen($candidate) < 4 || strlen($candidate) > 8) {
                continue;
            }

            if (isset($suggestions[$candidate])) {
                continue;
            }

            $isTaken = TinfoilUser::query()->where('username', $candidate)->exists();
            if ($isTaken) {
                continue;
            }

            $suggestions[$candidate] = true;
        }

        return array_keys($suggestions);
    }
}
