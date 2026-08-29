<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class SupportTicketMessage extends Model
{
    use HasFactory;

    protected $fillable = [
        'support_ticket_id',
        'user_id',
        'is_admin',
        'is_internal',
        'body',
        'attachment',
    ];

    protected $casts = [
        'is_admin' => 'boolean',
        'is_internal' => 'boolean',
        'attachment' => 'array',
    ];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'support_ticket_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attachmentData(): array
    {
        return (array) ($this->attachment ?? []);
    }

    public function hasAttachment(): bool
    {
        return !empty($this->attachmentData()['path'] ?? null) || !empty($this->attachmentData()['url'] ?? null);
    }

    public function attachmentUrl(): ?string
    {
        $attachment = $this->attachmentData();
        if (!empty($attachment['url'])) {
            return (string) $attachment['url'];
        }

        $disk = (string) ($attachment['disk'] ?? 'public');
        $path = trim((string) ($attachment['path'] ?? ''));

        if ($path === '') {
            return null;
        }

        return Storage::disk($disk)->url($path);
    }
}
