<?php

namespace App\Http\Controllers;

use App\Models\HbAppRelease;
use App\Services\HbAppUpdateService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HbAppReleasePortalController extends Controller
{
    public function __construct(private readonly HbAppUpdateService $updateService)
    {
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $betaEligible = $this->updateService->isBetaEligible($user, '');
        $showAllReleases = $request->boolean('show_all');

        $latestStable = $this->updateService->pickLatestRelease(['stable']);
        $latestBeta = $this->updateService->pickLatestRelease(['beta']);

        $channels = ['stable', 'beta'];
        $visibleReleaseIds = $this->updateService
            ->visibleActiveReleases($channels)
            ->pluck('id')
            ->all();

        $releasesQuery = HbAppRelease::query()
            ->where('is_active', true)
            ->whereIn('channel', $channels)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now())
            ->orderByDesc('published_at')
            ->orderByDesc('id');

        if (!$showAllReleases) {
            $releasesQuery->whereIn('id', $visibleReleaseIds);
        }

        $releases = $releasesQuery->paginate($showAllReleases ? 20 : 2);

        return view('app-updates.index', [
            'betaEligible' => $betaEligible,
            'latestStable' => $latestStable,
            'latestBeta' => $latestBeta,
            'releases' => $releases,
            'showAllReleases' => $showAllReleases,
        ]);
    }
}
