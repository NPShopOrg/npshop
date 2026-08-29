<?php

namespace App\Support;

class HbErrorCatalog
{
    /**
     * @var array<string, array{message:string, category:string}>
     */
    private const MAP = [
        'missing_device_id' => ['message' => 'Console não identificado. Refaça o login no app.', 'category' => 'auth'],
        'invalid_device_id' => ['message' => 'Console não identificado. Refaça o login no app.', 'category' => 'auth'],
        'device_not_approved' => ['message' => 'Este console ainda não foi aprovado para uso.', 'category' => 'auth'],
        'device_user_not_found' => ['message' => 'Não foi possível localizar a conta vinculada ao console.', 'category' => 'auth'],
        'user_not_found' => ['message' => 'Conta não encontrada para esta operação.', 'category' => 'auth'],
        'unauthenticated' => ['message' => 'Autenticação necessária para continuar.', 'category' => 'auth'],
        'forbidden' => ['message' => 'Você não tem permissão para acessar este conteúdo.', 'category' => 'auth'],

        'insufficient_bandwidth_for_download' => ['message' => 'Não há banda disponível para este download no momento.', 'category' => 'quota'],
        'monthly_bandwidth_quota_exceeded' => ['message' => 'Sua cota mensal de downloads foi atingida.', 'category' => 'quota'],

        'invalid_ticket_target' => ['message' => 'Não foi possível preparar este download.', 'category' => 'content'],
        'file_not_found' => ['message' => 'Arquivo não encontrado no servidor.', 'category' => 'content'],
        'b2_file_not_found' => ['message' => 'Arquivo não encontrado no storage de origem.', 'category' => 'content'],
        'file_not_found_anywhere' => ['message' => 'Arquivo não encontrado em nenhuma fonte disponível.', 'category' => 'content'],
        'gdrive_file_not_found' => ['message' => 'Arquivo não encontrado no Google Drive.', 'category' => 'content'],
        'onedrive_file_not_found' => ['message' => 'Arquivo não encontrado no OneDrive.', 'category' => 'content'],
        'file_not_found_onedrive' => ['message' => 'Arquivo não encontrado no OneDrive.', 'category' => 'content'],
        'file_not_found_gdrive' => ['message' => 'Arquivo não encontrado no Google Drive.', 'category' => 'content'],
        'game_not_found' => ['message' => 'Jogo não encontrado.', 'category' => 'content'],
        'owner_not_found' => ['message' => 'Não foi possível localizar o proprietário do conteúdo.', 'category' => 'content'],
        'missing_file_id' => ['message' => 'Arquivo com dados incompletos no backend.', 'category' => 'content'],
        'missing_bunny_path' => ['message' => 'Arquivo com caminho inválido no storage.', 'category' => 'content'],
        'download_resolution_failed' => ['message' => 'Não foi possível resolver os links de download.', 'category' => 'content'],
        'provider_temporarily_disabled' => ['message' => 'Este arquivo está indisponível no momento.', 'category' => 'content'],
        'mixed_install_source' => ['message' => 'Instalação bloqueada para evitar mistura de fontes. Reinstale base, update e DLC usando a mesma fonte.', 'category' => 'content'],
        'manifest_unavailable' => ['message' => 'Manifesto de instalação indisponível no momento.', 'category' => 'content'],
        'premium_requires_bunny' => ['message' => 'Este conteúdo premium exige arquivo no storage compatível.', 'category' => 'content'],

        'multipart_required' => ['message' => 'Upload inválido: esperado multipart/form-data com arquivo.', 'category' => 'save_upload'],
        'invalid_upload' => ['message' => 'Upload inválido. Verifique o arquivo enviado.', 'category' => 'save_upload'],
        'invalid_program_id' => ['message' => 'Program ID inválido.', 'category' => 'save_upload'],
        'invalid_account_uid' => ['message' => 'UID da conta inválido.', 'category' => 'save_upload'],
        'empty_or_small_zip' => ['message' => 'Arquivo ZIP vazio ou muito pequeno.', 'category' => 'save_upload'],
        'invalid_zip' => ['message' => 'Arquivo ZIP inválido.', 'category' => 'save_upload'],
        'missing_save_meta' => ['message' => 'Backup inválido: arquivo .save_meta ausente.', 'category' => 'save_upload'],
        'invalid_save_meta' => ['message' => 'Backup inválido: metadados do save inválidos.', 'category' => 'save_upload'],
        'bad_save_magic' => ['message' => 'Backup inválido: assinatura .save_meta incorreta.', 'category' => 'save_upload'],
        'unsupported_save_revision' => ['message' => 'Backup com revisão de save não suportada.', 'category' => 'save_upload'],
        'program_id_mismatch' => ['message' => 'Program ID do backup não confere com o enviado.', 'category' => 'save_upload'],
        'account_uid_mismatch' => ['message' => 'UID de conta do backup não confere com o enviado.', 'category' => 'save_upload'],
        'google_not_connected' => ['message' => 'Conecte o Google Drive para salvar.', 'category' => 'save_upload'],
        'onedrive_not_connected' => ['message' => 'Conecte o OneDrive para salvar.', 'category' => 'save_upload'],
        'cloud_upload_required' => ['message' => 'Falha ao salvar na nuvem. O backup não foi persistido.', 'category' => 'save_upload'],

        'invalid_backup_structure' => ['message' => 'Backup com estrutura inválida.', 'category' => 'save_download'],
        'corrupted_backup' => ['message' => 'Backup corrompido.', 'category' => 'save_download'],
        'invalid_zip_source' => ['message' => 'Fonte de backup inválida.', 'category' => 'save_download'],
        'stream_open_failed' => ['message' => 'Não foi possível abrir o stream do arquivo.', 'category' => 'save_download'],
        'open_failed' => ['message' => 'Não foi possível abrir o backup.', 'category' => 'save_download'],
        'open_failed_drive' => ['message' => 'Não foi possível abrir o backup no Google Drive.', 'category' => 'save_download'],
        'open_failed_onedrive' => ['message' => 'Não foi possível abrir o backup no OneDrive.', 'category' => 'save_download'],
        'missing_gdrive_id' => ['message' => 'Backup sem identificador de arquivo na nuvem.', 'category' => 'save_download'],

        'download_internal_error' => ['message' => 'Erro interno ao preparar download.', 'category' => 'internal'],
        'internal' => ['message' => 'Erro interno no servidor.', 'category' => 'internal'],
        'internal_error' => ['message' => 'Erro interno no servidor.', 'category' => 'internal'],
        'hb_error' => ['message' => 'Falha ao processar a solicitação.', 'category' => 'internal'],
    ];

    public static function normalizeCode(?string $code): string
    {
        $value = strtolower(trim((string) $code));
        if ($value === '') {
            return 'hb_error';
        }
        $value = preg_replace('/[^a-z0-9_]+/', '_', $value) ?: 'hb_error';
        return trim($value, '_') ?: 'hb_error';
    }

    public static function userMessage(string $code, ?string $fallback = null): string
    {
        $normalized = self::normalizeCode($code);
        if (isset(self::MAP[$normalized])) {
            return self::MAP[$normalized]['message'];
        }
        $fb = trim((string) $fallback);
        return $fb !== '' ? $fb : 'Não foi possível concluir a operação agora.';
    }

    public static function category(string $code): string
    {
        $normalized = self::normalizeCode($code);
        return self::MAP[$normalized]['category'] ?? 'general';
    }

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    public static function decorate(array $payload, int $statusCode = 0): array
    {
        $rawCode = $payload['code'] ?? $payload['error'] ?? '';
        $code = self::normalizeCode(is_scalar($rawCode) ? (string) $rawCode : '');

        $payload['error'] = $code;
        $payload['code'] = $code;

        $existingMessage = is_scalar($payload['message'] ?? null) ? trim((string) $payload['message']) : '';
        $existingUserMessage = is_scalar($payload['user_message'] ?? null) ? trim((string) $payload['user_message']) : '';
        $friendly = self::userMessage($code, $existingUserMessage !== '' ? $existingUserMessage : $existingMessage);

        if ($existingMessage === '' || $existingMessage === $code) {
            $payload['message'] = $friendly;
        }
        if ($existingUserMessage === '') {
            $payload['user_message'] = $friendly;
        }
        if (!isset($payload['category']) || !is_string($payload['category']) || trim((string) $payload['category']) === '') {
            $payload['category'] = self::category($code);
        }
        if ($statusCode >= 400 && !array_key_exists('ok', $payload)) {
            $payload['ok'] = false;
        }

        return $payload;
    }
}
