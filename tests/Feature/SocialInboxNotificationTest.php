<?php

namespace Tests\Feature;

use App\Models\DirectMessage;
use App\Models\User;
use App\Models\UserPushNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SocialInboxNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_sending_direct_message_creates_push_notification_for_recipient(): void
    {
        $this->withoutMiddleware();

        $sender = $this->makeUser([
            'name' => 'Sender User',
            'username' => 'senderuser',
            'email' => 'sender@example.com',
        ]);
        $recipient = $this->makeUser([
            'name' => 'Recipient User',
            'username' => 'recipientuser',
            'email' => 'recipient@example.com',
        ]);

        $response = $this->actingAs($sender)->post(route('inbox.store', $recipient), [
            'body' => 'Oi, podemos falar sobre o pedido?',
        ]);

        $response->assertRedirect(route('inbox.index'));

        $message = DirectMessage::query()->firstOrFail();
        $notification = UserPushNotification::query()->firstOrFail();

        $this->assertSame((int) $recipient->id, (int) $notification->user_id);
        $this->assertSame((int) $sender->id, (int) $notification->created_by);
        $this->assertSame('system', $notification->type);
        $this->assertSame('Nova mensagem direta', $notification->title);
        $this->assertStringContainsString('Sender User enviou:', $notification->message);
        $this->assertSame(route('inbox.show', $sender), $notification->action_url);
        $this->assertSame('direct_message', $notification->payload['context'] ?? null);
        $this->assertSame((int) $message->id, (int) ($notification->payload['direct_message_id'] ?? 0));
    }

    private function makeUser(array $overrides = []): User
    {
        static $sequence = 1;

        return User::create(array_merge([
            'username' => 'socialuser' . $sequence,
            'name' => 'Social User ' . $sequence,
            'email' => 'socialuser' . $sequence++ . '@example.com',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
            'type' => 'user',
            'lang' => 'pt',
            'remember_token' => Str::random(10),
        ], $overrides));
    }
}
