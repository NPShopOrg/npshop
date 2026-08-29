<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Planning BCAT (byaml) do Splatoon 2 — servido para o console e para o emulador.
 *
 * Fica FORA do prefixo /api/emu/ de proposito: os dois clientes chamam este mesmo endpoint,
 * pelo mesmo zip.
 *
 *   console  → cliente de BCAT: GET /api/bcat/<titleId>
 *              instala em sdmc:/atmosphere/contents/<titleId>/romfs/DebugUnderPilot/bcat/
 *   emulador → cliente de sincronização: mesmo GET
 *              extrai em %APPDATA%/Ryujinx/bcat-seed/
 *
 * Logo a raiz do zip e o conteudo de `bcat/`: coopdata/ vsdata/ fesdata/. Sem o VSSetting,
 * o Splatoon 2 volta pra "offline" — e o unico endpoint que faltava capaz de quebrar um jogo.
 *
 * Sem autenticacao: o Prelude nao manda token, e isto e conteudo de rotacao, nao dado de conta.
 */
class BcatController extends Controller
{
    /** Onde ficam os <titleid>.zip. Fora do diretorio da app, para sobreviver a deploys. */
    private function storePath(): string
    {
        return rtrim((string) env('BCAT_STORE_PATH', storage_path('app/bcat_store')), '/');
    }

    public function download(Request $r, string $titleId): BinaryFileResponse|\Illuminate\Http\JsonResponse
    {
        // O emulador manda minusculo, o Prelude tambem, mas os diretorios de origem sao
        // maiusculos — normaliza para nao depender de quem chamou.
        $tid = strtolower(preg_replace('/[^0-9A-Fa-f]/', '', $titleId));

        if (strlen($tid) !== 16) {
            return response()->json(['error' => 'invalid_title_id'], 400);
        }

        $file = $this->storePath() . '/' . $tid . '.zip';

        if (!is_file($file)) {
            // 404 e a resposta certa: os dois clientes a tratam como "nao ha planning para este
            // titulo" e seguem. So o Splatoon 2 precisa de um.
            return response()->json(['error' => 'not_found', 'title_id' => $tid], 404);
        }

        // Content-Length real (o emulador usa para a barra de progresso) e sem cache agressivo:
        // a rotacao muda, e o cliente compara o SHA-256 do zip para decidir se reinstala.
        return response()->file($file, [
            'Content-Type'        => 'application/zip',
            'Content-Disposition' => 'attachment; filename="' . $tid . '.zip"',
            'Cache-Control'       => 'no-cache, must-revalidate',
        ]);
    }
}
