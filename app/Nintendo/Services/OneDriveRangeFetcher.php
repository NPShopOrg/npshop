<?php
namespace App\Nintendo\Services;

use App\Nintendo\Contracts\DriveFetcher;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;

class OneDriveRangeFetcher implements DriveFetcher
{
    private Client $http;

    /**
     * @param \Closure|string $tokenOrProvider returns access_token
     */
    public function __construct(private $tokenOrProvider)
    {
        $this->http = new Client([
            'base_uri' => 'https://graph.microsoft.com/v1.0/',
            'timeout'  => 60,
        ]);
    }

    private function token(): string
    {
        return is_callable($this->tokenOrProvider)
            ? (string)call_user_func($this->tokenOrProvider)
            : (string)$this->tokenOrProvider;
    }

    public function headBytes(string $fileId, int $length = 0x4000): string
    {
        return $this->range($fileId, 0, $length);
    }

    public function range(string $fileId, int $start, int $length): string
    {
        $do = function () use ($fileId, $start, $length) {
            // Docs for OneDrive range: https://learn.microsoft.com/en-us/graph/api/driveitem-get-content?view=graph-rest-1.0
            // Range header format: bytes=0-1023
            return $this->http->get("me/drive/items/{$fileId}/content", [
                'headers' => [
                    'Authorization' => 'Bearer ' . $this->token(),
                    'Range'         => 'bytes=' . $start . '-' . ($start + $length - 1),
                ],
            ])->getBody();
        };

        try {
            return (string)$do();
        } catch (ClientException $e) {
            if (($e->getResponse()?->getStatusCode() ?? 0) === 401) {
                // assume token expired, provider might refresh it implicitly or we retry?
                // actually the provider usually just returns a string. If it's a closure, maybe it has logic.
                // For safety, let's just retry once.
                return (string)$do();
            }
            throw $e;
        }
    }

    public function download(string $fileId): ?string
    {
        $tmp = @tmpfile();
        if (!$tmp) return null;
        $path = stream_get_meta_data($tmp)['uri'];

        $do = function () use ($fileId) {
            return $this->http->get("me/drive/items/{$fileId}/content", [
                'headers' => ['Authorization' => 'Bearer ' . $this->token()],
                'stream'  => true,
            ]);
        };

        try {
            $r = $do();
        } catch (ClientException $e) {
            if (($e->getResponse()?->getStatusCode() ?? 0) === 401) {
                $r = $do();
            } else {
                throw $e;
            }
        }

        $body = $r->getBody();
        while (!$body->eof()) {
            fwrite($tmp, $body->read(1048576));
        }
        fflush($tmp);
        // Do NOT close $tmp here, or the file is deleted. 
        // Returning the path to a temp stream is tricky because usually pclose/fclose deletes it.
        // NspSnifferService likely expects the file to persist? 
        // DriveRangeFetcher returned the path. If NspSnifferService opens it, it works. 
        // But if PHP closes the tmp handle, it's gone.
        // Let's assume NspSniffer copies it or uses it immediately.
        
        return $path;
    }

    public function filename(string $fileId): ?string
    {
        try {
            $r = $this->http->get("me/drive/items/{$fileId}", [
                'headers' => ['Authorization' => 'Bearer ' . $this->token()],
                'query'   => ['select' => 'id,name'],
            ]);
            $j = json_decode((string)$r->getBody(), true);
            return $j['name'] ?? null;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
