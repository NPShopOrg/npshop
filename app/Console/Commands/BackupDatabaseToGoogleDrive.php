<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Setting;
use App\Services\Storage\GoogleDriveProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Backup do banco → Google Drive. Não mantém cópia
 * local persistente: gera o dump num arquivo temporário, faz upload streaming
 * para o Drive e apaga o arquivo local em seguida.
 *
 * O destino era o B2; a conta foi encerrada, então voltou para o Drive — o ponto
 * do backup é justamente estar FORA da VPS.
 *
 * Obs.: o nome do comando (backup:database-gdrive) é mantido por compatibilidade
 * com o disparo no AdminController.
 */
class BackupDatabaseToGoogleDrive extends Command
{
    protected $signature = 'backup:database-gdrive
        {--user=4809 : Dono da conta Google Drive de destino (e a quem o status e atribuido)}
        {--keep=4 : Quantidade de backups mais recentes a manter no Drive}
        {--path=NPShop/database backups : Pasta no Drive}
        {--skip-upload : Gera o dump local sem enviar (debug; mantem o arquivo local)}';

    protected $description = 'Gera backup comprimido do banco e envia para o Google Drive (sem copia local persistente).';

    public function handle(GoogleDriveProvider $drive): int
    {
        $userId = (int) $this->option('user');
        $keep = max(1, (int) $this->option('keep'));
        $pathSegments = collect(explode('/', (string) $this->option('path')))
            ->map(fn ($segment) => trim((string) $segment))
            ->filter()
            ->values()
            ->all();
        if ($pathSegments === []) {
            $pathSegments = ['NPShop', 'database backups'];
        }
        $skipUpload = (bool) $this->option('skip-upload');

        // Usuário é apenas para atribuição de status (não há mais dependência de Google).
        $user = $userId > 0 ? User::query()->find($userId) : null;

        $db = config('database.connections.mysql');
        $database = (string) ($db['database'] ?? '');
        $username = (string) ($db['username'] ?? '');
        $password = (string) ($db['password'] ?? '');
        $host = (string) ($db['host'] ?? '127.0.0.1');
        $port = (string) ($db['port'] ?? '3306');

        if ($database === '' || $username === '') {
            $this->storeStatus([
                'status' => 'failed',
                'message' => 'Configuracao MySQL incompleta para gerar backup.',
                'user_id' => $user?->id,
                'user_email' => $user?->email,
            ]);
            $this->error('Configuracao MySQL incompleta para gerar backup.');
            return self::FAILURE;
        }

        $backupDir = storage_path('app/tmp/db-backups');
        if (!is_dir($backupDir) && !mkdir($backupDir, 0775, true) && !is_dir($backupDir)) {
            $this->storeStatus([
                'status' => 'failed',
                'message' => "Nao foi possivel criar {$backupDir}",
                'user_id' => $user?->id,
            ]);
            $this->error("Nao foi possivel criar {$backupDir}");
            return self::FAILURE;
        }

        $timestamp = now()->format('Ymd_His');
        $filename = "{$database}_{$timestamp}.sql.gz";
        $filePath = $backupDir . DIRECTORY_SEPARATOR . $filename;

        $shellCommand = sprintf(
            'MYSQL_PWD=%s mysqldump -h%s -P%s -u%s --single-transaction --routines --triggers %s | gzip -c > %s',
            escapeshellarg($password),
            escapeshellarg($host),
            escapeshellarg($port),
            escapeshellarg($username),
            escapeshellarg($database),
            escapeshellarg($filePath),
        );

        $this->info("Gerando backup temporario em {$filePath}");

        exec($shellCommand . ' 2>&1', $output, $exitCode);
        if ($exitCode !== 0 || !is_file($filePath) || filesize($filePath) === 0) {
            @unlink($filePath);
            $message = trim(implode("\n", $output));
            $this->storeStatus([
                'status' => 'failed',
                'message' => $message !== '' ? $message : 'Falha ao gerar backup do banco.',
                'user_id' => $user?->id,
            ]);
            $this->error('Falha ao gerar backup do banco.');
            Log::error('Database backup generation failed', ['output' => $output, 'exit_code' => $exitCode]);
            return self::FAILURE;
        }

        $size = (int) filesize($filePath);
        $this->info('Backup gerado: ' . $this->formatBytes($size));

        if ($skipUpload) {
            // Modo debug: mantém o arquivo local e não envia.
            $this->storeStatus([
                'status' => 'local_only',
                'message' => 'Backup gerado localmente sem upload (skip-upload).',
                'user_id' => $user?->id,
                'local_path' => $filePath,
                'local_size_bytes' => $size,
                'local_size_human' => $this->formatBytes($size),
            ]);
            $this->warn('skip-upload: backup mantido localmente, sem envio ao Drive.');
            return self::SUCCESS;
        }

        // Destino: o Drive do usuario configurado. O B2 saiu de cena (conta encerrada);
        // manter o backup em algum lugar fora da VPS continua sendo o ponto todo.
        $ownerId = (int) $this->option('user');
        $owner = User::query()->find($ownerId);
        if (!$owner) {
            @unlink($filePath);
            $this->storeStatus([
                'status' => 'failed',
                'message' => "Usuario {$ownerId} nao encontrado para o upload no Drive.",
            ]);
            $this->error("Usuario {$ownerId} nao encontrado.");
            return self::FAILURE;
        }

        try {
            $this->info('Enviando backup para o Google Drive (resumable, em pedacos)...');
            // Streaming obrigatorio: o dump tem centenas de MB e o memory_limit do PHP
            // e de 256M. Carregar o arquivo inteiro numa string derruba o comando.
            $uploadInfo = $this->streamUploadToDrive($drive, $owner, $filePath, $filename, $pathSegments);

            if (!$uploadInfo) {
                $this->storeStatus([
                    'status' => 'failed',
                    'message' => 'Falha ao enviar backup para o Google Drive.',
                    'user_id' => $owner->id,
                    'local_size_bytes' => $size,
                ]);
                $this->error('Falha ao enviar backup para o Google Drive.');
                Log::error('Database backup Drive upload failed', ['file' => $filename]);
                return self::FAILURE;
            }

            $this->info('Upload concluido no Drive: ' . implode('/', $pathSegments) . '/' . $filename);

            $pruned = $this->pruneDriveBackupsKeepLatest(
                $drive, $owner, (string) ($uploadInfo['folder_id'] ?? ''), $keep, $database
            );
            if ($pruned > 0) {
                $this->info("Retencao: {$pruned} backup(s) antigo(s) removido(s) (mantendo {$keep}).");
            }
        } finally {
            // Nunca manter copia local persistente.
            @unlink($filePath);
        }

        $this->storeStatus([
            'status' => 'ok',
            'message' => 'Backup enviado ao Google Drive.',
            'user_id' => $owner->id,
            'user_email' => $owner->email,
            'local_size_bytes' => $size,
            'local_size_human' => $this->formatBytes($size),
            'drive_folder' => implode('/', $pathSegments),
            'drive_file' => $filename,
            'keep' => $keep,
        ]);

        Log::info('Database backup completed (Google Drive)', [
            'database' => $database,
            'size' => $size,
            'drive_folder' => implode('/', $pathSegments),
            'file' => $filename,
        ]);

        return self::SUCCESS;
    }



    private function resolveBackupFileTimestampFromFilename(string $filename): ?int
    {
        if (!preg_match('/_(\d{8}_\d{6})\.sql\.gz$/i', $filename, $matches)) {
            return null;
        }

        $dt = \DateTimeImmutable::createFromFormat('Ymd_His', (string) ($matches[1] ?? ''), new \DateTimeZone(config('app.timezone', 'UTC')));
        if (!$dt) {
            return null;
        }

        return $dt->getTimestamp();
    }

    private function storeStatus(array $payload): void
    {
        $current = json_decode((string) Setting::get('backup.database_gdrive.status', '{}'), true);
        if (!is_array($current)) {
            $current = [];
        }

        $status = array_merge($current, $payload, [
            'updated_at' => now()->toDateTimeString(),
        ]);

        Setting::set('backup.database_gdrive.status', json_encode($status, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Mantem apenas os N backups mais recentes na pasta do Drive.
     *
     * Sem isso a pasta cresce ~2 GB por execucao ate estourar a cota. So considera
     * arquivos com o NOSSO padrao de nome: se o dono guardar outra coisa na mesma
     * pasta, nao encostamos.
     */
    private function pruneDriveBackupsKeepLatest(
        GoogleDriveProvider $drive,
        User $owner,
        string $folderId,
        int $keep,
        string $database
    ): int {
        if ($folderId === '' || $keep < 1) {
            return 0;
        }

        $files = $drive->listFilesInFolder($owner, $folderId, 200);
        if ($files === []) {
            return 0;
        }

        // Só os dumps que este comando gera: <database>_YYYYMMDD_HHMMSS.sql.gz.
        // O prefixo vem do nome REAL do banco — fixá-lo faria a poda deixar de
        // reconhecer os próprios arquivos se o banco fosse renomeado, e aí a pasta
        // cresceria para sempre em silêncio.
        $pattern = '/^' . preg_quote($database, '/') . '_\d{8}_\d{6}\.sql\.gz$/';
        $ours = array_values(array_filter($files, static function (array $f) use ($pattern): bool {
            return (bool) preg_match($pattern, (string) ($f['name'] ?? ''));
        }));

        // listFilesInFolder ja devolve createdTime desc, mas nao dependemos disso:
        // o nome carrega o timestamp, entao ordenamos por ele e ficamos imunes a
        // qualquer mudanca de ordenacao do provider.
        usort($ours, static fn (array $a, array $b) => strcmp((string) $b['name'], (string) $a['name']));

        $removed = 0;
        foreach (array_slice($ours, $keep) as $old) {
            $id = (string) ($old['id'] ?? '');
            if ($id === '') {
                continue;
            }
            if ($drive->deleteFileForUser($owner, $id)) {
                $removed++;
                Log::info('Backup antigo removido do Drive', ['name' => $old['name'] ?? '', 'id' => $id]);
            }
        }

        return $removed;
    }

    /**
     * Upload resumable para o Drive, lendo o arquivo em pedacos.
     *
     * O cliente Google expoe MediaFileUpload justamente para isso: negocia uma
     * sessao resumable e envia fatias, sem nunca ter o arquivo inteiro em memoria.
     *
     * @param  array<int,string>  $pathSegments
     * @return array<string,mixed>|null
     */
    private function streamUploadToDrive(
        GoogleDriveProvider $drive,
        User $owner,
        string $filePath,
        string $filename,
        array $pathSegments
    ): ?array {
        $service = $drive->driveFor($owner);
        if (!$service) {
            Log::error('Backup Drive: usuario sem conta Google conectada.', ['user_id' => $owner->id]);
            return null;
        }

        $folderId = $drive->ensureFolderPathForUser($owner, $pathSegments);
        if (!$folderId) {
            Log::error('Backup Drive: nao consegui criar/achar a pasta de destino.', [
                'user_id' => $owner->id,
                'path' => implode('/', $pathSegments),
            ]);
            return null;
        }

        $client = $service->getClient();
        $client->setDefer(true);

        try {
            $meta = new \Google\Service\Drive\DriveFile([
                'name' => $filename,
                'parents' => [$folderId],
            ]);

            $request = $service->files->create($meta, ['fields' => 'id,name,size']);

            $chunkSize = 8 * 1024 * 1024;   // 8 MB por fatia
            $media = new \Google\Http\MediaFileUpload(
                $client, $request, 'application/gzip', null, true, $chunkSize
            );
            $media->setFileSize((int) filesize($filePath));

            $handle = fopen($filePath, 'rb');
            if ($handle === false) {
                Log::error('Backup Drive: nao consegui abrir o dump.', ['file' => $filePath]);
                return null;
            }

            $status = false;
            $sent = 0;
            try {
                while (!$status && !feof($handle)) {
                    $chunk = fread($handle, $chunkSize);
                    if ($chunk === false) {
                        break;
                    }
                    $status = $media->nextChunk($chunk);
                    $sent += strlen($chunk);
                    $this->output->write("\r  enviado: " . $this->formatBytes($sent));
                }
            } finally {
                fclose($handle);
                $this->output->write(PHP_EOL);
            }

            if (!$status) {
                Log::error('Backup Drive: upload nao finalizou.', ['file' => $filename, 'sent' => $sent]);
                return null;
            }

            return [
                'id' => $status->getId(),
                'name' => $status->getName(),
                'folder_id' => $folderId,
            ];
        } catch (\Throwable $e) {
            Log::error('Backup Drive: excecao no upload.', ['error' => $e->getMessage()]);
            return null;
        } finally {
            $client->setDefer(false);
        }
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = (int) floor(log($bytes, 1024));
        $power = max(0, min($power, count($units) - 1));

        return number_format($bytes / (1024 ** $power), 2, '.', '') . ' ' . $units[$power];
    }
}
