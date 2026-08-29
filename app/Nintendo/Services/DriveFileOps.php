<?php
// app/Nintendo/Services/DriveFileOps.php
namespace App\Nintendo\Services;

use Google\Client as GoogleClient;
use Google\Service\Drive;

class DriveFileOps
{
    public function __construct(private \Closure $bearerProvider) {}

    private function makeDrive(): Drive
    {
        $client = new GoogleClient();
        $client->setAccessToken(['access_token' => (string)call_user_func($this->bearerProvider)]);
        return new Drive($client);
    }

    /** Renomeia o arquivo no Drive. Retorna true em caso de sucesso. */
    public function rename(string $fileId, string $newName): bool
    {
        $newName = $this->sanitize($newName);
        if ($newName === '') return false;

        $drive = $this->makeDrive();
        $body  = new Drive\DriveFile(['name' => $newName]);

        $drive->files->update(
            $fileId,
            $body,
            ['supportsAllDrives' => true, 'fields' => 'id,name']
        );
        return true;
    }

    /** Evita caracteres problemáticos para nomes no Drive/SO. */
    public function sanitize(string $name): string
    {
        // remove path-seps e caracteres ilegais comuns em Windows/macOS
        $name = str_replace(['/', '\\'], '-', $name);
        $name = preg_replace('/[:*?"<>|]/', '', $name);
        // espaço “limpo”
        $name = preg_replace('/\s+/', ' ', trim($name));
        // limite generoso (Drive aceita bem maior, mas previne exagero)
        return mb_substr($name, 0, 180);
    }
}
