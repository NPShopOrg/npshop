<?php

namespace App\Http\Controllers;

use App\Services\Storage\OneDriveProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class OneDriveController extends Controller
{
    private const IMPORT_DISABLED_MESSAGE = 'Importação de jogos via OneDrive está temporariamente desabilitada. O login Microsoft permanece disponível apenas para saves enquanto corrigimos os problemas atuais de Google Drive e OneDrive.';

    public function __construct(
        private OneDriveProvider $provider
    )
    {
    }

    public function redirectToOneDrive(Request $request)
    {
        return redirect()->away(
            $this->provider->authUrl($request)
        );
    }

    public function handleOneDriveCallback(Request $request)
    {
        $this->provider->handleOAuthCallback(
            $request,
            \Auth::user()
        );

        return redirect()
            ->route('settings.index')
            ->with('success', 'Conectado ao OneDrive com sucesso!');
    }

    public function disconnectOneDrive()
    {
        $this->provider->disconnect(\Auth::user());

        return redirect()
            ->route('settings.index')
            ->with('success', 'Conexão com OneDrive removida.');
    }

    public function listFolders(Request $request)
    {
        if ($disabled = $this->gameImportDisabledResponse($request)) {
            return $disabled;
        }

        $folders = $this->provider->listFolders(
            \Auth::user(),
            $request->input('parentId', 'root')
        );

        return response()->json([
            'files' => $folders
        ]);
    }

    public function browseFolders(Request $request)
    {
        if ($disabled = $this->gameImportDisabledResponse($request)) {
            return $disabled;
        }

        return view('onedrive.browse', [
            'parentId' => $request->input('parentId', 'root'),
            'currentFolder' => $this->provider->getFolderMeta(
                \Auth::user(),
                $request->input('parentId')
            )
        ]);
    }

    public function processFolder(Request $request)
    {
        if ($disabled = $this->gameImportDisabledResponse($request)) {
            return $disabled;
        }

        $request->validate([
            'folder_path' => 'nullable|string' // Permite enviar ID ou Path
        ]);

        // Fallback: se não vier folder_path, tenta folder_id (compatibilidade)
        $target = $request->input('folder_path') ?? $request->input('folder_id');

        if (!$target) {
            return response()->json(['message' => 'Nenhuma pasta especificada.'], 422);
        }

        \Log::info("OneDrive: Recebida solicitação de scan", [
            'user' => \Auth::id(),
            'target' => $target
        ]);

        try {
            $user = \Auth::user();
            if (!$user) return response()->json(['message' => 'Unauthorized'], 401);
            
            $jobId = (string)\Illuminate\Support\Str::uuid();
            
            // Se o driver for 'sync', usamos dispatchAfterResponse para tentar retornar o ID antes de processar
            // Isso evita 503/Timeout no browser, pois a request fecha antes do trabalho pesado começar.
            if (config('queue.default') === 'sync') {
                 \App\Jobs\ScanOneDriveFolderJob::dispatchAfterResponse(
                    $jobId, 
                    $user->id, 
                    $target
                );
            } else {
                 \App\Jobs\ScanOneDriveFolderJob::dispatch(
                    $jobId, 
                    $user->id, 
                    $target
                )->onQueue('default');
            }

            return response()->json([
                'message' => 'Scan do OneDrive iniciado em segundo plano.',
                'job_id'  => $jobId,
            ]);

        } catch (\Throwable $e) {
            \Log::error('OneDrive scan dispatch failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'message' => 'Erro interno ao iniciar scan: ' . $e->getMessage(),
            ], 500);
        }
    }


    /**
     * Kill-switch da importação de jogos (config/features.php). Ver a mesma
     * função em GoogleDriveController. Os wrappers de arquivo logo abaixo NÃO
     * passam por aqui de propósito: os saves na nuvem os utilizam.
     */
    private function gameImportDisabledResponse(Request $request)
    {
        if (config('features.game_import_enabled')) {
            return null;
        }

        $message = __('A importação de jogos foi desativada. O catálogo agora é servido por torrent.');

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json(['error' => 'game_import_disabled', 'message' => $message], 410);
        }

        return redirect()->back()->withErrors(['game_import' => $message]);
    }

    // ---------------------------------------------------------------------
    // Compat: os fluxos de saves (SaveController/SaveUploadController/
    // SettingsController) chamam estes métodos no controller. A lógica migrou
    // pro OneDriveProvider; estes wrappers delegam pra lá (sem os quais TODO
    // download de save via OneDrive quebra com "method does not exist").
    // ---------------------------------------------------------------------
    private function odProvider(): \App\Services\Storage\OneDriveProvider
    {
        return app(\App\Services\Storage\OneDriveProvider::class);
    }

    public function onedriveFileExists(int $userId, string $fileId): bool
    {
        $user = \App\Models\User::find($userId);
        return $user ? $this->odProvider()->fileExists($user, $fileId) : false;
    }

    public function getOnedriveFileStream(int $userId, string $fileId)
    {
        $user = \App\Models\User::find($userId);
        return $user ? $this->odProvider()->getFileStream($user, $fileId) : null;
    }

    public function getOnedriveFileSize(int $userId, string $fileId): int
    {
        $user = \App\Models\User::find($userId);
        return $user ? (int) $this->odProvider()->getFileSize($user, $fileId) : 0;
    }
}
