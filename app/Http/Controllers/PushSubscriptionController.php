<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use Illuminate\Http\Request;

class PushSubscriptionController extends Controller
{
    public function adminIndex(Request $request)
    {
        $query = PushSubscription::query()
            ->join('users', 'users.id', '=', 'push_subscriptions.user_id')
            ->select([
                'push_subscriptions.id',
                'push_subscriptions.user_id',
                'push_subscriptions.endpoint',
                'push_subscriptions.content_encoding',
                'push_subscriptions.user_agent',
                'push_subscriptions.last_seen_at',
                'push_subscriptions.created_at',
                'users.name as user_name',
                'users.email as user_email',
            ])
            ->orderByDesc('push_subscriptions.id');

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('users.name', 'like', "%{$search}%")
                    ->orWhere('users.email', 'like', "%{$search}%")
                    ->orWhere('push_subscriptions.endpoint', 'like', "%{$search}%");
            });
        }

        $subscriptions = $query->paginate(30)->withQueryString();

        return view('admin.push.subscriptions', [
            'subscriptions' => $subscriptions,
            'search' => $search,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'endpoint' => 'required|string|max:4096',
            'keys.p256dh' => 'nullable|string|max:1024',
            'keys.auth' => 'nullable|string|max:1024',
            'contentEncoding' => 'nullable|string|max:32',
        ]);

        PushSubscription::updateOrCreate(
            [
                'user_id' => (int) auth()->id(),
                'endpoint_hash' => hash('sha256', (string) $data['endpoint']),
            ],
            [
                'endpoint' => (string) $data['endpoint'],
                'public_key' => (string) data_get($data, 'keys.p256dh', ''),
                'auth_token' => (string) data_get($data, 'keys.auth', ''),
                'content_encoding' => (string) ($data['contentEncoding'] ?? 'aes128gcm'),
                'user_agent' => substr((string) $request->userAgent(), 0, 512),
                'last_seen_at' => now(),
            ]
        );

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request)
    {
        $data = $request->validate([
            'endpoint' => 'required|string|max:4096',
        ]);

        PushSubscription::query()
            ->where('user_id', (int) auth()->id())
            ->where('endpoint_hash', hash('sha256', (string) $data['endpoint']))
            ->delete();

        return response()->json(['ok' => true]);
    }

    public function adminDestroy(int $id)
    {
        $subscription = PushSubscription::query()->findOrFail($id);
        $subscription->delete();

        return redirect()
            ->route('admin.push.subscriptions.index')
            ->with('success', 'Dispositivo push removido com sucesso.');
    }
}
