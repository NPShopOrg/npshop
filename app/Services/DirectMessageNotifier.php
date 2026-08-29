<?php

namespace App\Services;

use App\Models\DirectMessage;
use App\Models\UserPushNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class DirectMessageNotifier
{
    public function notifyNewMessage(DirectMessage $message): void
    {
        $message->loadMissing(['sender', 'recipient']);

        $recipientId = (int) $message->recipient_id;
        $senderId = (int) $message->sender_id;
        if ($recipientId <= 0 || $senderId <= 0 || $recipientId === $senderId) {
            return;
        }

        $senderName = trim((string) ($message->sender?->name ?: $message->sender?->username ?: $message->sender?->email));
        if ($senderName === '') {
            $senderName = 'Alguem';
        }

        try {
            UserPushNotification::query()->create([
                'user_id' => $recipientId,
                'created_by' => $senderId,
                'type' => 'system',
                'title' => 'Nova mensagem direta',
                'message' => sprintf('%s enviou: %s', $senderName, Str::limit(trim((string) $message->body), 140)),
                'action_url' => route('inbox.show', $message->sender),
                'payload' => [
                    'context' => 'direct_message',
                    'direct_message_id' => (int) $message->getKey(),
                    'sender_id' => $senderId,
                    'recipient_id' => $recipientId,
                ],
                'is_read' => false,
                'read_at' => null,
                'expires_at' => null,
            ]);
        } catch (\Throwable $exception) {
            Log::error('Failed to notify direct message recipient via push notification', [
                'direct_message_id' => $message->getKey(),
                'from_user_id' => $senderId,
                'to_user_id' => $recipientId,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
