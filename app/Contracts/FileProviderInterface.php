<?php

namespace App\Contracts;

use App\Models\User;
use App\Services\Storage\Dto\StorageFile;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

interface FileProviderInterface
{
    /**
     * Gera URL para iniciar o fluxo OAuth.
     */
    public function authUrl(Request $request): string;

    /**
     * Processa o callback do OAuth e salva o token no usuário.
     */
    public function handleOAuthCallback(Request $request, User $user): void;

    /**
     * Garante e retorna o token de acesso válido (renovando se necessário).
     */
    public function ensureBearer(User $user): ?string;

    /**
     * Desconecta o usuário do provedor (limpa tokens).
     */
    public function disconnect(User $user): void;

    /**
     * Lista pastas de um diretório pai.
     */
    public function listFolders(User $user, string $parentId = 'root'): array;

    /**
     * Retorna metadados de uma pasta específica.
     */
    public function getFolderMeta(User $user, ?string $id): ?array;

    /**
     * Lista arquivos de uma pasta (opcionalmente recursivo ou filtrado).
     * Retorna array de StorageFile ou arrays raw normalizados.
     */
    public function listFolderFiles(User $user, string $folderId): array;

    /**
     * Retorna os metadados unificados de um arquivo.
     */
    public function getFileMeta(User $user, string $fileId): ?StorageFile;

    /**
     * Faz download de um range de bytes (para o Sniffer).
     */
    public function downloadRange(User $user, string $fileId, int $start, int $length): string;

    /**
     * Retorna uma resposta de stream (Proxy) para o cliente.
     */
    public function streamFile(User $user, Request $req, string $fileId, ?string $filename = null): Response;
    /**
     * Verifica se o arquivo ainda existe.
     */
    public function fileExists(User $user, string $fileId): bool;

    /**
     * Tenta criar um link público de visualização para o arquivo.
     */
    public function createPublicLink(User $user, string $fileId): ?string;
}
