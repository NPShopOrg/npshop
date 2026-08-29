<?php

namespace App\Http\Controllers;

use App\Models\MarketplaceWatch;
use App\Services\MarketplaceSearchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MarketplaceWatchController extends Controller
{
    public function index(MarketplaceSearchService $marketplaceSearchService): View
    {
        $this->authorizeAccess();

        return view('offers.monitoring', [
            'watches' => MarketplaceWatch::query()->orderBy('sort_order')->orderBy('title')->get(),
            'defaultSections' => $marketplaceSearchService->defaultSections(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeAccess();

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'query' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:64'],
            'provider' => ['nullable', 'string', 'max:32'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        MarketplaceWatch::query()->create([
            'title' => $data['title'],
            'query' => $data['query'],
            'category' => $data['category'] ?? null,
            'provider' => $data['provider'] ?? null,
            'sort_order' => (int) ($data['sort_order'] ?? 100),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        return redirect()->route('offers.monitoring.index')->with('success', __('Busca monitorada adicionada.'));
    }

    public function update(Request $request, MarketplaceWatch $watch): RedirectResponse
    {
        $this->authorizeAccess();

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'query' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:64'],
            'provider' => ['nullable', 'string', 'max:32'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $watch->update([
            'title' => $data['title'],
            'query' => $data['query'],
            'category' => $data['category'] ?? null,
            'provider' => $data['provider'] ?? null,
            'sort_order' => (int) ($data['sort_order'] ?? 100),
            'is_active' => (bool) ($data['is_active'] ?? false),
        ]);

        return redirect()->route('offers.monitoring.index')->with('success', __('Busca monitorada atualizada.'));
    }

    public function destroy(MarketplaceWatch $watch): RedirectResponse
    {
        $this->authorizeAccess();

        $watch->delete();

        return redirect()->route('offers.monitoring.index')->with('success', __('Busca monitorada removida.'));
    }

    public function importDefaults(MarketplaceSearchService $marketplaceSearchService): RedirectResponse
    {
        $this->authorizeAccess();

        $marketplaceSearchService->seedDefaults();

        return redirect()->route('offers.monitoring.index')->with('success', __('Buscas padrao importadas.'));
    }

    protected function authorizeAccess(): void
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);
    }
}
