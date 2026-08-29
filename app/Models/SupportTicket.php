<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class SupportTicket extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const STATUS_PENDING_SUPPORT = 'pending_support';
    public const STATUS_PENDING_USER = 'pending_user';
    public const STATUS_RESOLVED = 'resolved';
    public const STATUS_CLOSED = 'closed';

    public const PRIORITY_LOW = 'low';
    public const PRIORITY_NORMAL = 'normal';
    public const PRIORITY_HIGH = 'high';
    public const PRIORITY_URGENT = 'urgent';

    public const SOURCE_HOMEBREW_AUTO_DIAGNOSTIC = 'homebrew_auto_diagnostic';

    protected $fillable = [
        'user_id',
        'assigned_admin_id',
        'ticket_number',
        'subject',
        'category',
        'priority',
        'status',
        'last_message_at',
        'last_user_reply_at',
        'last_admin_reply_at',
        'resolved_at',
        'closed_at',
        'meta',
        'discord_thread_id',
    ];

    protected $casts = [
        'meta' => 'array',
        'last_message_at' => 'datetime',
        'last_user_reply_at' => 'datetime',
        'last_admin_reply_at' => 'datetime',
        'resolved_at' => 'datetime',
        'closed_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $ticket) {
            if (!filled($ticket->ticket_number)) {
                $ticket->ticket_number = self::generateTicketNumber();
            }
        });
    }

    public static function categories(): array
    {
        return [
            'general' => 'Geral',
            'device' => 'Console / Device',
            'downloads' => 'Downloads',
            'library' => 'Biblioteca',
            'billing' => 'Conta / Cobrança',
            'account' => 'Conta / Acesso',
            'bug' => 'Bug / Aplicação',
        ];
    }

    public static function priorities(): array
    {
        return [
            self::PRIORITY_LOW => 'Baixa',
            self::PRIORITY_NORMAL => 'Normal',
            self::PRIORITY_HIGH => 'Alta',
            self::PRIORITY_URGENT => 'Urgente',
        ];
    }

    public static function statuses(): array
    {
        return [
            self::STATUS_PENDING_SUPPORT => 'Aguardando suporte',
            self::STATUS_PENDING_USER => 'Aguardando usuário',
            self::STATUS_RESOLVED => 'Resolvido',
            self::STATUS_CLOSED => 'Fechado',
        ];
    }

    public static function quickTemplates(): array
    {
        return [];
    }

    public function scopeHbDiagnostics(Builder $query): Builder
    {
        return $query->where('meta->source', self::SOURCE_HOMEBREW_AUTO_DIAGNOSTIC);
    }

    public function scopeRealTickets(Builder $query): Builder
    {
        return $query->where(function (Builder $nested) {
            $nested->whereNull('meta')
                ->orWhereNull('meta->source')
                ->orWhere('meta->source', '!=', self::SOURCE_HOMEBREW_AUTO_DIAGNOSTIC);
        });
    }

    public function isHbDiagnostic(): bool
    {
        return data_get($this->meta, 'source') === self::SOURCE_HOMEBREW_AUTO_DIAGNOSTIC;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignedAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_admin_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportTicketMessage::class)->orderBy('created_at');
    }

    public function addMessage(User $author, string $body, bool $isAdmin = false, ?array $attachment = null): SupportTicketMessage
    {
        $ticketId = $this->getKey();

        if (!$ticketId && filled($this->ticket_number)) {
            $ticketId = self::query()
                ->where('ticket_number', $this->ticket_number)
                ->value($this->getKeyName());
        }

        if (!$ticketId) {
            throw new \RuntimeException('Cannot append a message to a support ticket without a persisted identifier.');
        }

        $message = SupportTicketMessage::query()->create([
            'support_ticket_id' => $ticketId,
            'user_id' => $author->id,
            'is_admin' => $isAdmin,
            'body' => trim($body),
            'attachment' => $attachment,
        ]);

        $now = now();
        $changes = [
            'last_message_at' => $now,
            'last_admin_reply_at' => $isAdmin ? $now : $this->last_admin_reply_at,
            'last_user_reply_at' => $isAdmin ? $this->last_user_reply_at : $now,
        ];

        self::query()
            ->whereKey($ticketId)
            ->update($changes);

        $this->forceFill(array_merge([
            $this->getKeyName() => $ticketId,
        ], $changes));

        return $message;
    }

    public function categoryLabel(): string
    {
        return self::categories()[$this->category] ?? Str::headline((string) $this->category);
    }

    public function priorityLabel(): string
    {
        return self::priorities()[$this->priority] ?? Str::headline((string) $this->priority);
    }

    public function statusLabel(): string
    {
        return self::statuses()[$this->status] ?? Str::headline((string) $this->status);
    }

    private static function generateTicketNumber(): string
    {
        do {
            $ticketNumber = 'SUP-' . strtoupper(Str::random(8));
        } while (self::query()->where('ticket_number', $ticketNumber)->exists());

        return $ticketNumber;
    }
}
