<?php

namespace Tests\Feature;

use App\Models\SupportTicket;
use App\Models\User;
use App\Models\Donation;
use App\Models\DeviceCode;
use App\Models\UsageWindow;
use App\Mail\DonationThankYouMail;
use App\Services\DeviceAuth;
use App\Services\SupportMailer;
use App\Services\SupportTicketNotifier;
use App\Models\UserPushNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class SupportTicketFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_create_and_reply_to_ticket(): void
    {
        $this->withoutMiddleware();

        $user = $this->makeUser();
        $notifier = Mockery::mock(SupportTicketNotifier::class);
        $notifier->shouldReceive('notifyNewTicket')->once();
        $notifier->shouldReceive('notifyUserReply')->once();
        $this->app->instance(SupportTicketNotifier::class, $notifier);

        $createResponse = $this->actingAs($user)->post(route('support.tickets.store'), [
            'subject' => 'Erro ao sincronizar biblioteca',
            'category' => 'library',
            'priority' => 'normal',
            'message' => 'Quando tento sincronizar a biblioteca, o app fecha sozinho.',
        ]);

        $ticket = SupportTicket::query()
            ->where('user_id', $user->id)
            ->where('subject', 'Erro ao sincronizar biblioteca')
            ->latest('id')
            ->firstOrFail();

        $createResponse->assertRedirect(route('support.tickets.show', $ticket));
        $this->assertEquals(SupportTicket::STATUS_PENDING_SUPPORT, $ticket->status);
        $this->assertCount(1, $ticket->messages);

        $replyResponse = $this->actingAs($user)->post(route('support.tickets.reply', $ticket), [
            'message' => 'Complementando: acontece sempre depois do login.',
        ]);

        $replyResponse->assertRedirect(route('support.tickets.show', $ticket));
        $this->assertEquals(2, $ticket->fresh()->messages()->count());
    }

    public function test_admin_can_reply_to_ticket(): void
    {
        $this->withoutMiddleware();

        $user = $this->makeUser();
        $admin = $this->makeUser([
            'email' => 'admin-support@example.com',
            'type' => 'super admin',
        ]);
        $notifier = Mockery::mock(SupportTicketNotifier::class);
        $notifier->shouldReceive('notifySupportReply')->once();
        $this->app->instance(SupportTicketNotifier::class, $notifier);

        $ticket = SupportTicket::query()->create([
            'user_id' => $user->id,
            'ticket_number' => 'SUP-TESTE01',
            'subject' => 'Falha no download',
            'category' => 'downloads',
            'priority' => 'high',
            'status' => SupportTicket::STATUS_PENDING_SUPPORT,
            'last_message_at' => now(),
            'last_user_reply_at' => now(),
        ]);

        $ticket->addMessage($user, 'O download trava em 99%.');

        $response = $this->actingAs($admin)->post(route('admin.support.tickets.reply', $ticket), [
            'status' => SupportTicket::STATUS_PENDING_USER,
            'message' => 'Recebido. Estamos analisando o log do provider.',
        ]);

        $response->assertRedirect(route('admin.support.tickets.show', $ticket));
        $this->assertEquals(SupportTicket::STATUS_PENDING_USER, $ticket->fresh()->status);
        $this->assertEquals(2, $ticket->fresh()->messages()->count());
    }

    public function test_admin_ticket_index_prioritizes_pending_support_and_oldest_waiting_first(): void
    {
        $this->withoutMiddleware();

        $customer = $this->makeUser();
        $admin = $this->makeUser([
            'email' => 'admin-triage@example.com',
            'type' => 'super admin',
        ]);

        SupportTicket::query()->create([
            'user_id' => $customer->id,
            'ticket_number' => 'SUP-ORDER03',
            'subject' => 'Resolvido recente',
            'category' => 'general',
            'priority' => 'normal',
            'status' => SupportTicket::STATUS_RESOLVED,
            'last_message_at' => now()->subDays(5),
        ]);

        SupportTicket::query()->create([
            'user_id' => $customer->id,
            'ticket_number' => 'SUP-ORDER02',
            'subject' => 'Aguardando usuario antigo',
            'category' => 'billing',
            'priority' => 'high',
            'status' => SupportTicket::STATUS_PENDING_USER,
            'last_message_at' => now()->subDays(4),
            'last_admin_reply_at' => now()->subDays(4),
        ]);

        SupportTicket::query()->create([
            'user_id' => $customer->id,
            'ticket_number' => 'SUP-ORDER01',
            'subject' => 'Aguardando suporte mais antigo',
            'category' => 'downloads',
            'priority' => 'high',
            'status' => SupportTicket::STATUS_PENDING_SUPPORT,
            'last_message_at' => now()->subDays(3),
            'last_user_reply_at' => now()->subDays(3),
        ]);

        SupportTicket::query()->create([
            'user_id' => $customer->id,
            'ticket_number' => 'SUP-ORDER00',
            'subject' => 'Aguardando suporte mais novo',
            'category' => 'device',
            'priority' => 'urgent',
            'status' => SupportTicket::STATUS_PENDING_SUPPORT,
            'last_message_at' => now()->subDay(),
            'last_user_reply_at' => now()->subDay(),
        ]);

        $response = $this->actingAs($admin)->get(route('admin.support.tickets.index', [
            'q' => 'SUP-ORDER',
        ]));

        $response->assertOk();
        $subjects = $response->viewData('tickets')
            ->getCollection()
            ->pluck('subject')
            ->all();

        $this->assertSame([
            'Aguardando suporte mais antigo',
            'Aguardando suporte mais novo',
            'Aguardando usuario antigo',
            'Resolvido recente',
        ], $subjects);
    }

    public function test_admin_separates_hb_diagnostics_from_real_ticket_queue(): void
    {
        $this->withoutMiddleware();

        $customer = $this->makeUser();
        $admin = $this->makeUser([
            'email' => 'admin-hb-docs@example.com',
            'type' => 'super admin',
        ]);

        SupportTicket::query()->create([
            'user_id' => $customer->id,
            'ticket_number' => 'SUP-REAL0001',
            'subject' => 'Ticket real de download',
            'category' => 'downloads',
            'priority' => 'normal',
            'status' => SupportTicket::STATUS_PENDING_SUPPORT,
            'last_message_at' => now(),
        ]);

        SupportTicket::query()->create([
            'user_id' => $customer->id,
            'ticket_number' => 'SUP-HBDOC001',
            'subject' => 'HB Diagnóstico | 0100000000000000 | BASE',
            'category' => 'bug',
            'priority' => 'high',
            'status' => SupportTicket::STATUS_PENDING_SUPPORT,
            'last_message_at' => now(),
            'meta' => [
                'source' => SupportTicket::SOURCE_HOMEBREW_AUTO_DIAGNOSTIC,
            ],
        ]);

        $ticketResponse = $this->actingAs($admin)->get(route('admin.support.tickets.index'));

        $ticketResponse->assertOk();
        $this->assertSame(
            ['Ticket real de download'],
            $ticketResponse->viewData('tickets')->getCollection()->pluck('subject')->all()
        );
        $this->assertSame(1, $ticketResponse->viewData('summary')['pending_support']);
        $this->assertSame(1, $ticketResponse->viewData('summary')['hb_diagnostics']);
        $this->assertSame('tickets', $ticketResponse->viewData('activeTab'));

        $documentationResponse = $this->actingAs($admin)->get(route('admin.support.tickets.index', [
            'tab' => 'hb-diagnostics',
        ]));

        $documentationResponse->assertOk();
        $this->assertSame(
            ['HB Diagnóstico | 0100000000000000 | BASE'],
            $documentationResponse->viewData('tickets')->getCollection()->pluck('subject')->all()
        );
        $this->assertTrue($documentationResponse->viewData('showingHbDiagnostics'));
        $documentationResponse->assertSee('não integram a fila operacional de tickets');
    }

    public function test_admin_can_soft_delete_duplicate_ticket(): void
    {
        $this->withoutMiddleware();

        $customer = $this->makeUser();
        $admin = $this->makeUser([
            'email' => 'admin-delete-ticket@example.com',
            'type' => 'super admin',
        ]);

        $ticket = SupportTicket::query()->create([
            'user_id' => $customer->id,
            'ticket_number' => 'SUP-DELETE01',
            'subject' => 'Ticket duplicado para arquivar',
            'category' => 'general',
            'priority' => 'normal',
            'status' => SupportTicket::STATUS_PENDING_SUPPORT,
            'last_message_at' => now(),
            'last_user_reply_at' => now(),
        ]);

        $response = $this->actingAs($admin)->delete(route('admin.support.tickets.destroy', $ticket));

        $response->assertRedirect(route('admin.support.tickets.index'));
        $this->assertSoftDeleted('support_tickets', [
            'id' => $ticket->id,
        ]);

        $indexResponse = $this->actingAs($admin)->get(route('admin.support.tickets.index', [
            'q' => 'SUP-DELETE01',
        ]));

        $indexResponse->assertOk();
        $subjects = $indexResponse->viewData('tickets')
            ->getCollection()
            ->pluck('subject')
            ->all();

        $this->assertNotContains('Ticket duplicado para arquivar', $subjects);
    }

    public function test_admin_can_soft_delete_tickets_in_batch_from_index(): void
    {
        $this->withoutMiddleware();

        $customer = $this->makeUser();
        $admin = $this->makeUser([
            'email' => 'admin-batch-ticket@example.com',
            'type' => 'super admin',
        ]);

        $firstTicket = SupportTicket::query()->create([
            'user_id' => $customer->id,
            'ticket_number' => 'SUP-BATCH01',
            'subject' => 'Duplicado lote 1',
            'category' => 'general',
            'priority' => 'normal',
            'status' => SupportTicket::STATUS_PENDING_SUPPORT,
            'last_message_at' => now()->subMinutes(10),
            'last_user_reply_at' => now()->subMinutes(10),
        ]);

        $secondTicket = SupportTicket::query()->create([
            'user_id' => $customer->id,
            'ticket_number' => 'SUP-BATCH02',
            'subject' => 'Duplicado lote 2',
            'category' => 'general',
            'priority' => 'normal',
            'status' => SupportTicket::STATUS_PENDING_SUPPORT,
            'last_message_at' => now()->subMinutes(9),
            'last_user_reply_at' => now()->subMinutes(9),
        ]);

        $thirdTicket = SupportTicket::query()->create([
            'user_id' => $customer->id,
            'ticket_number' => 'SUP-BATCH03',
            'subject' => 'Mantido na fila',
            'category' => 'general',
            'priority' => 'normal',
            'status' => SupportTicket::STATUS_PENDING_SUPPORT,
            'last_message_at' => now()->subMinutes(8),
            'last_user_reply_at' => now()->subMinutes(8),
        ]);

        $response = $this->actingAs($admin)->post(route('admin.support.tickets.batch-destroy'), [
            'ticket_ids' => [$firstTicket->id, $secondTicket->id],
        ]);

        $response->assertRedirect(route('admin.support.tickets.index'));
        $this->assertSoftDeleted('support_tickets', ['id' => $firstTicket->id]);
        $this->assertSoftDeleted('support_tickets', ['id' => $secondTicket->id]);
        $this->assertDatabaseHas('support_tickets', [
            'id' => $thirdTicket->id,
            'deleted_at' => null,
        ]);

        $indexResponse = $this->actingAs($admin)->get(route('admin.support.tickets.index', [
            'q' => 'SUP-BATCH',
        ]));

        $indexResponse->assertOk();
        $subjects = $indexResponse->viewData('tickets')
            ->getCollection()
            ->pluck('subject')
            ->all();

        $this->assertNotContains('Duplicado lote 1', $subjects);
        $this->assertNotContains('Duplicado lote 2', $subjects);
        $this->assertContains('Mantido na fila', $subjects);
    }

    public function test_admin_can_confirm_donation_and_reassign_it_to_ticket_owner(): void
    {
        $this->withoutMiddleware();

        $reporter = $this->makeUser([
            'email' => 'reporter@example.com',
        ]);
        $resolvedUser = $this->makeUser([
            'email' => 'buyer@example.com',
            'username' => 'buyeruser',
        ]);
        $admin = $this->makeUser([
            'email' => 'admin-insight@example.com',
            'type' => 'super admin',
        ]);

        DeviceCode::query()->create([
            'device_code' => 'dev-code-1',
            'user_code' => 'user-code-1',
            'device_id' => 'DEV-ABC-123',
            'serial' => 'XAW10000099999',
            'console_name' => 'Switch OLED',
            'user_id' => $resolvedUser->id,
            'status' => 'approved',
        ]);

        Donation::query()->create([
            'user_id' => $resolvedUser->id,
            'amount' => 50.00,
            'currency' => 'BRL',
            'status' => 'approved',
            'provider' => 'mercadopago',
            'transaction_id' => '148683872264',
            'payer_id' => '148683872264',
            'payer_email' => $resolvedUser->email,
            'product_type' => 'donation',
            'product_code' => 'none',
            'product_name' => 'Doação ao Servidor',
            'paid_at' => now(),
        ]);

        $ticket = SupportTicket::query()->create([
            'user_id' => $reporter->id,
            'ticket_number' => 'SUP-TESTE04',
            'subject' => 'Perda de dados e premium sumiu',
            'category' => 'account',
            'priority' => 'high',
            'status' => SupportTicket::STATUS_PENDING_SUPPORT,
            'last_message_at' => now(),
            'last_user_reply_at' => now(),
            'meta' => [
                'snapshot' => [
                    'user_id' => $reporter->id,
                    'email' => $reporter->email,
                ],
            ],
        ]);

        $ticket->addMessage($reporter, implode("\n", [
            'Meu e-mail/login: buyer@example.com',
            'User ID da pasta NPShop: 56',
            'Meu device_id ou serial: DEV-ABC-123 / XAW10000099999',
            'Códigos de transação / IDs de pagamento: E00416968202603031836wwIfZHtim1u',
            'nº da transação: 148683872264',
            'Dados da doação: user_56_type_donation_code_none_base_5000_credit_0_ref_none_refuid_0_refd_0_refb_0_refc_0_t_1772562965',
        ]));

        $beforeConfirmation = $this->actingAs($admin)->get(route('admin.support.tickets.show', $ticket));

        $beforeConfirmation->assertOk();
        $beforeConfirmation->assertSee('Confirmar doação manualmente', false);
        $beforeConfirmation->assertDontSee('Usuário sugerido a partir da doação confirmada', false);

        $confirmResponse = $this->actingAs($admin)->post(route('admin.support.tickets.confirm-donation', $ticket), [
            'identifier' => '148683872264',
        ]);

        $confirmResponse->assertRedirect(route('admin.support.tickets.show', $ticket));

        $response = $this->actingAs($admin)->get(route('admin.support.tickets.show', $ticket));

        $response->assertOk();
        $response->assertSee('Doação confirmada manualmente', false);
        $response->assertSee('Usuário sugerido a partir da doação confirmada', false);
        $response->assertSee((string) $reporter->email, false);
        $response->assertSee('148683872264', false);
        $this->assertSame($reporter->id, (int) Donation::query()->where('transaction_id', '148683872264')->value('user_id'));
    }

    public function test_confirming_donation_reconciles_plan_benefits_for_ticket_owner(): void
    {
        $this->withoutMiddleware();
        Mail::fake();

        $reporter = $this->makeUser([
            'email' => 'reporter2@example.com',
        ]);
        $buyer = $this->makeUser([
            'email' => 'planbuyer@example.com',
        ]);
        $admin = $this->makeUser([
            'email' => 'admin-plan@example.com',
            'type' => 'super admin',
        ]);

        $donation = Donation::query()->create([
            'user_id' => null,
            'amount' => 49.90,
            'currency' => 'BRL',
            'status' => 'approved',
            'provider' => 'mercadopago',
            'transaction_id' => '149000000001',
            'payer_email' => $buyer->email,
            'product_type' => 'plan',
            'product_code' => 'toad',
            'product_name' => 'Toad',
            'bytes_granted' => 25 * 1024 * 1024 * 1024,
            'paid_at' => now(),
        ]);

        $ticket = SupportTicket::query()->create([
            'user_id' => $reporter->id,
            'ticket_number' => 'SUP-TESTE05',
            'subject' => 'Premium nao entrou',
            'category' => 'billing',
            'priority' => 'high',
            'status' => SupportTicket::STATUS_PENDING_SUPPORT,
            'last_message_at' => now(),
            'last_user_reply_at' => now(),
        ]);

        $ticket->addMessage($reporter, implode("\n", [
            'Meu e-mail/login: planbuyer@example.com',
            'Códigos de transação / IDs de pagamento: 149000000001',
        ]));

        $response = $this->actingAs($admin)->post(route('admin.support.tickets.confirm-donation', $ticket), [
            'identifier' => '149000000001',
        ]);

        $response->assertRedirect(route('admin.support.tickets.show', $ticket));

        $donation->refresh();
        $reporter->refresh();

        $this->assertSame($reporter->id, (int) $donation->user_id);
        $this->assertNotNull($donation->benefits_applied_at);
        $this->assertSame('toad', $reporter->subscription_plan_code);
        $this->assertNotNull($reporter->plan_expire_date);
        $this->assertDatabaseHas('usage_windows', [
            'user_id' => $reporter->id,
            'window_key' => now()->format('Y-m'),
        ]);

        Mail::assertSent(DonationThankYouMail::class);
    }

    public function test_notifier_sends_mail_to_support_team(): void
    {
        $user = $this->makeUser();
        $supportAdmin = $this->makeUser([
            'email' => 'support-admin@example.com',
            'type' => 'super admin',
        ]);

        $ticket = SupportTicket::query()->create([
            'user_id' => $user->id,
            'ticket_number' => 'SUP-TESTE02',
            'subject' => 'Erro no device',
            'category' => 'device',
            'priority' => 'high',
            'status' => SupportTicket::STATUS_PENDING_SUPPORT,
            'last_message_at' => now(),
            'last_user_reply_at' => now(),
        ]);

        $mailer = Mockery::mock(SupportMailer::class);
        $mailer->shouldReceive('send')
            ->once()
            ->withArgs(function (string $to, string $subject, string $message, array $meta) use ($supportAdmin, $ticket) {
                return $to === $supportAdmin->email
                    && str_contains($subject, $ticket->ticket_number)
                    && str_contains($message, $ticket->subject)
                    && ($meta['Ticket'] ?? null) === $ticket->ticket_number;
            });

        $notifier = new SupportTicketNotifier($mailer);
        $notifier->notifyNewTicket($ticket);
        $this->addToAssertionCount(1);
    }

    public function test_notifier_sends_mail_to_ticket_owner_when_support_replies(): void
    {
        $user = $this->makeUser([
            'email' => 'ticket-owner@example.com',
        ]);

        $ticket = SupportTicket::query()->create([
            'user_id' => $user->id,
            'ticket_number' => 'SUP-TESTE03',
            'subject' => 'Falha em download premium',
            'category' => 'downloads',
            'priority' => 'normal',
            'status' => SupportTicket::STATUS_PENDING_USER,
            'last_message_at' => now(),
            'last_admin_reply_at' => now(),
        ]);

        $mailer = Mockery::mock(SupportMailer::class);
        $mailer->shouldReceive('send')
            ->once()
            ->withArgs(function (string $to, string $subject, string $message, array $meta) use ($user, $ticket) {
                return $to === $user->email
                    && str_contains($subject, $ticket->ticket_number)
                    && str_contains($message, $ticket->subject)
                    && ($meta['Ticket'] ?? null) === $ticket->ticket_number;
            });

        $notifier = new SupportTicketNotifier($mailer);
        $notifier->notifySupportReply($ticket);
        $this->addToAssertionCount(1);
    }

    public function test_hb_diagnostic_ticket_endpoint_deduplicates_recent_identical_payload(): void
    {
        $this->withoutMiddleware();

        $user = $this->makeUser();

        $deviceAuth = Mockery::mock(DeviceAuth::class);
        $deviceAuth->shouldReceive('check')->twice()->andReturn([
            'ok' => true,
            'user' => $user,
            'device_id' => 'DEV-HB-001',
        ]);
        $this->app->instance(DeviceAuth::class, $deviceAuth);

        $payload = [
            'title' => 'Jogo Teste',
            'title_id' => '0100123400000000',
            'content_label' => 'Base Game',
            'content_type' => 'game',
            'content_url' => 'https://cdn.example/game.nsp',
            'last_error' => 'checksum mismatch',
            'stage' => 'download',
            'downloaded_bytes' => 1024,
            'expected_bytes' => 4096,
            'retry_count' => 2,
            'was_user_canceled' => false,
        ];

        $first = $this->postJson(route('hb.support.diagnostic-ticket'), $payload);
        $first->assertCreated()->assertJson(['ok' => true, 'deduplicated' => false]);

        $second = $this->postJson(route('hb.support.diagnostic-ticket'), $payload);
        $second->assertOk()->assertJson(['ok' => true, 'deduplicated' => true]);

        $this->assertSame(1, SupportTicket::query()->count());
        $this->assertSame(1, SupportTicket::query()->firstOrFail()->messages()->count());
        $this->assertSame(0, UserPushNotification::query()->count());
    }

    private function makeUser(array $overrides = []): User
    {
        static $sequence = 1;

        $user = User::create(array_merge([
            'username' => 'supportuser' . $sequence,
            'name' => 'Support User ' . $sequence,
            'email' => 'supportuser' . $sequence . '@example.com',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
            'type' => 'user',
            'lang' => 'pt',
            'remember_token' => Str::random(10),
        ], $overrides));

        $sequence++;

        return $user;
    }

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }
}
