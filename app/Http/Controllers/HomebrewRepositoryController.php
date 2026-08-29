<?php

namespace App\Http\Controllers;

use App\Services\HomebrewReleaseService;
use Illuminate\Http\Request;

class HomebrewRepositoryController extends Controller
{
    public function __construct(private HomebrewReleaseService $releaseService)
    {
    }

    public function latestNro(Request $request)
    {
        $meta = $this->releaseService->latestNroMetadata();
        $target = trim((string) ($meta['download_url'] ?? ''));

        if ($target === '') {
            abort(404, 'latest_nro_not_available');
        }

        return redirect()->away($target, 302, [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

}
