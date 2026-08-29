<?php

namespace App\Http\Controllers;

use App\Models\DirectMessage;
use App\Models\User;
use App\Services\DirectMessageNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SocialInboxController extends Controller
{
    private const ACTIVE_CONVERSATION_SESSION_KEY = 'social_inbox.active_user_id';

    public function __construct(
        private readonly DirectMessageNotifier $notifier,
    ) {
    }

    public function index(Request $request): View
    {
        $currentUser = Auth::user();
        $selectedUser = null;

        $selectedUserId = (int) $request->session()->get(self::ACTIVE_CONVERSATION_SESSION_KEY, 0);
        if ($selectedUserId > 0 && $selectedUserId !== (int) $currentUser->id) {
            $candidate = User::query()->find($selectedUserId);

            if ($candidate && !$candidate->hasBlocked($currentUser) && !$candidate->isBlockedBy($currentUser)) {
                $this->markConversationAsRead($currentUser, $candidate);
                $selectedUser = $candidate;
            } else {
                $request->session()->forget(self::ACTIVE_CONVERSATION_SESSION_KEY);
            }
        }

        return $this->renderInbox($currentUser, $selectedUser);
    }

    public function show(Request $request, User $user): RedirectResponse
    {
        $currentUser = Auth::user();

        abort_if((int) $currentUser->id === (int) $user->id, 404);
        abort_if($user->hasBlocked($currentUser) || $user->isBlockedBy($currentUser), 403);

        $request->session()->put(self::ACTIVE_CONVERSATION_SESSION_KEY, (int) $user->id);
        $this->markConversationAsRead($currentUser, $user);

        return redirect()->route('inbox.index');
    }

    public function store(Request $request, User $user): RedirectResponse
    {
        $currentUser = Auth::user();

        abort_if((int) $currentUser->id === (int) $user->id, 404);
        abort_if($user->hasBlocked($currentUser) || $user->isBlockedBy($currentUser), 403);

        if (!$user->canReceiveDirectMessagesFrom($currentUser)) {
            $request->session()->put(self::ACTIVE_CONVERSATION_SESSION_KEY, (int) $user->id);

            return redirect()
                ->route('inbox.index')
                ->with('error', 'Este usuário restringiu DMs.');
        }

        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $message = DirectMessage::query()->create([
            'sender_id' => (int) $currentUser->id,
            'recipient_id' => (int) $user->id,
            'body' => trim((string) $data['body']),
        ]);

        $this->notifier->notifyNewMessage($message);

        $request->session()->put(self::ACTIVE_CONVERSATION_SESSION_KEY, (int) $user->id);

        return redirect()
            ->route('inbox.index')
            ->with('success', 'Mensagem enviada.');
    }

    protected function renderInbox(User $currentUser, ?User $selectedUser): View
    {
        $conversationRows = $this->conversationRowsFor($currentUser);
        $conversationUsers = User::query()
            ->whereIn('id', $conversationRows->pluck('partner_id')->all())
            ->get()
            ->keyBy('id');
        $lastMessages = DirectMessage::query()
            ->with(['sender', 'recipient'])
            ->whereIn('id', $conversationRows->pluck('last_message_id')->all())
            ->get()
            ->keyBy('id');

        $conversations = $conversationRows->map(function ($row) use ($conversationUsers, $lastMessages, $currentUser) {
            $partner = $conversationUsers->get((int) $row->partner_id);
            $lastMessage = $lastMessages->get((int) $row->last_message_id);

            if (!$partner || !$lastMessage) {
                return null;
            }

            $unreadCount = DirectMessage::query()
                ->where('sender_id', (int) $partner->id)
                ->where('recipient_id', (int) $currentUser->id)
                ->whereNull('read_at')
                ->count();

            return (object) [
                'partner' => $partner,
                'last_message' => $lastMessage,
                'unread_count' => $unreadCount,
                'last_message_at' => $lastMessage->created_at,
            ];
        })->filter()->values();

        $suggestedContacts = User::query()
            ->where('id', '!=', (int) $currentUser->id)
            ->whereDoesntHave('blocks', fn ($query) => $query->where('blocked_user_id', (int) $currentUser->id))
            ->whereDoesntHave('blockedBy', fn ($query) => $query->where('user_id', (int) $currentUser->id))
            ->where(function ($query) use ($currentUser) {
                $query->whereHas('followers', fn ($followers) => $followers->where('follower_id', (int) $currentUser->id))
                    ->orWhereHas('following', fn ($following) => $following->where('user_id', (int) $currentUser->id));
            })
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->filter(fn (User $user) => $user->canReceiveDirectMessagesFrom($currentUser))
            ->values();

        $messages = collect();
        if ($selectedUser) {
            $messages = DirectMessage::query()
                ->with(['sender', 'recipient'])
                ->betweenUsers((int) $currentUser->id, (int) $selectedUser->id)
                ->orderByDesc('id')
                ->limit(60)
                ->get()
                ->reverse()
                ->values();
        }

        return view('inbox.index', [
            'conversations' => $conversations,
            'suggestedContacts' => $suggestedContacts,
            'selectedUser' => $selectedUser,
            'messages' => $messages,
            'canSendMessage' => $selectedUser ? $selectedUser->canReceiveDirectMessagesFrom($currentUser) : false,
        ]);
    }

    protected function conversationRowsFor(User $currentUser): Collection
    {
        $currentUserId = (int) $currentUser->id;
        $partnerExpression = "CASE WHEN sender_id = {$currentUserId} THEN recipient_id ELSE sender_id END";

        return DB::table('direct_messages')
            ->selectRaw("{$partnerExpression} as partner_id, MAX(id) as last_message_id")
            ->where(function ($query) use ($currentUserId) {
                $query->where('sender_id', $currentUserId)
                    ->orWhere('recipient_id', $currentUserId);
            })
            ->groupBy(DB::raw($partnerExpression))
            ->orderByDesc(DB::raw('MAX(created_at)'))
            ->get();
    }

    protected function markConversationAsRead(User $currentUser, User $selectedUser): void
    {
        DirectMessage::query()
            ->where('sender_id', (int) $selectedUser->id)
            ->where('recipient_id', (int) $currentUser->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }
}
