<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Hash;
use App\Models\User;

class FtpServerController extends Controller
{
    // Autenticação de usuário
    public function authenticate(Request $request)
    {
        $username = $request->input('username');
        $password = $request->input('password');

        // Verifica o usuário e a senha
        $user = User::where('username', $username)->first();

        if (!$user || !Hash::check($password, $user->password)) {
            return response()->json(['message' => 'Credenciais inválidas'], 401);
        }

        return response()->json(['message' => 'Autenticado com sucesso'], 200);
    }

    // Upload de arquivos
    public function upload(Request $request)
    {
        $username = $request->input('username');
        $password = $request->input('password');

        // Verifica o usuário e a senha
        $user = User::where('username', $username)->first();

        if (!$user || !Hash::check($password, $user->password)) {
            return response()->json(['message' => 'Credenciais inválidas'], 401);
        }

        // Garante que o arquivo está presente na requisição
        if (!$request->hasFile('file')) {
            return response()->json(['message' => 'Nenhum arquivo enviado'], 400);
        }

        $file = $request->file('file');
        $path = "saves/{$user->id}/";

        // Salva o arquivo no disco configurado (local, S3, etc.)
        $filePath = $file->store($path, 'public');

        return response()->json([
            'message' => 'Arquivo enviado com sucesso',
            'path' => $filePath,
        ]);
    }
}
