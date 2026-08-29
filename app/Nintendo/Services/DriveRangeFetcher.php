<?php
// App/Nintendo/Services/DriveRangeFetcher.php
namespace App\Nintendo\Services;

use App\Nintendo\Contracts\DriveFetcher;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;

class DriveRangeFetcher implements DriveFetcher
{
    public function __construct(private \Closure|string $tokenOrProvider)
    {
        $this->http = new Client([
            'base_uri' => 'https://www.googleapis.com/',
            'timeout'  => 60,
        ]);
    }

    private Client $http;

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
            return $this->http->get("drive/v3/files/{$fileId}", [
                'headers' => [
                    'Authorization' => 'Bearer '.$this->token(),
                    'Range'         => 'bytes='.$start.'-'.($start+$length-1),
                ],
                'query' => ['alt' => 'media'],
            ])->getBody();
        };

        try {
            return (string)$do();
        } catch (ClientException $e) {
            if (($e->getResponse()?->getStatusCode() ?? 0) === 401) {
                // tenta uma vez com token “novo”
                return (string)$do();
            }
            throw $e;
        }
    }

    public function download(string $fileId): ?string
    {
        $tmp = @tmpfile(); if(!$tmp) return null;
        $p = stream_get_meta_data($tmp)['uri'];

        $do = function () use ($fileId) {
            return $this->http->get("drive/v3/files/{$fileId}", [
                'headers' => ['Authorization' => 'Bearer '.$this->token()],
                'query'   => ['alt' => 'media'],
                'stream'  => true,
            ]);
        };

        try {
            $r = $do();
        } catch (ClientException $e) {
            if (($e->getResponse()?->getStatusCode() ?? 0) === 401) {
                $r = $do(); // retry
            } else {
                throw $e;
            }
        }

        $body = $r->getBody();
        while(!$body->eof()) fwrite($tmp, $body->read(1048576));
        fflush($tmp);
        return $p;
    }

    public function filename(string $fileId): ?string
    {
        $r = $this->http->get("drive/v3/files/{$fileId}", [
            'headers' => ['Authorization' => 'Bearer '.$this->token()],
            'query'   => ['fields'=>'id,name','supportsAllDrives'=>'true'],
        ]);
        $j = json_decode((string)$r->getBody(), true);
        return $j['name'] ?? null;
    }
}
