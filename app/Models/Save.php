<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Save extends Model
{
    use HasUuids;

    protected $fillable = [
        'user_id', 'device_id', 'title_id', 'game_name', 'slot_name', 'size_bytes', 'sha256', 'path',
        'gdrive_file_id', 'gdrive_path', 'storage_provider', 'content_type',
        'save_data_size', 'journal_size', 'save_data_type', 'save_data_rank', 'save_data_index',
        'owner_id', 'save_space_id', 'save_revision', 'save_timestamp',
        'parsed_format', 'parsed_tools', 'parsed_profiles', 'parsed_stats',
        'progress_percent', 'progress_updated_at',
        // NSO OLSC (cloud save nativo, relay opaco) — ver OlscSaveController
        'save_format', 'provenance', 'account_id', 'source_account_uid', 'backup_origin',
    ];

    /** save_format do cloud save NATIVO (NSO/olsc): blob cifrado (SEK) relayado pelo MITM pro nosso B2. */
    public const FORMAT_OLSC = 'olsc_sek';

    /** Só os saves de cloud save nativo (NSO). */
    public function scopeOlsc($q)
    {
        return $q->where('save_format', self::FORMAT_OLSC);
    }

    /**
     * TUDO menos os saves NSO/olsc. Use em serviços que assumem save legível/GDrive (verificação de
     * nuvem, retenção/sanitizer, conquistas): o blob OLSC é opaco, vive no B2 e NÃO tem gdrive_file_id —
     * sem esse filtro a verificação marca como "missing" e o sanitizer pode APAGAR a linha deixando o
     * blob órfão no B2.
     */
    public function scopeExcludeOlsc($q)
    {
        return $q->where(function ($w) {
            $w->whereNull('save_format')->orWhere('save_format', '!=', self::FORMAT_OLSC);
        });
    }

    /** É backup do cloud save nativo do NSO? (base do selo "NSO" nas telas de save) */
    public function getIsOlscAttribute(): bool
    {
        return strtolower((string) $this->save_format) === self::FORMAT_OLSC;
    }

    protected $casts = [
        'parsed_tools' => 'array',
        'parsed_profiles' => 'array',
        'parsed_stats' => 'array',
        'provenance' => 'array',
        'account_guess' => 'array',
        'progress_updated_at' => 'datetime',
        'save_timestamp' => 'datetime',
    ];

    public static function latestFor($userId, string $titleId, ?string $slotName = null): ?self
    {
        $q = static::where('user_id', $userId)
            ->where('title_id', $titleId);

        if ($slotName !== null) {
            $q->where('slot_name', $slotName);
        }

        // 'latest()' ordena por created_at desc por padrão; garanta o índice no DB.
        return $q->latest('created_at')->first();
    }

    /**
     * URL de download do último save. Retorna null se não houver.
     * Se o disco for S3, gera URL temporária; caso contrário usa Storage::url().
     */
    public static function downloadUrl(string $titleId, ?string $slotName = null, $user = null): ?string
    {
        $user = $user ?: \Auth::user();
        if (!$user) return null;

        $save = static::latestFor($user->id, $titleId, $slotName);
        if (!$save) return null;

        $disk = config('filesystems.default', 'local');

        if ($disk === 's3') {
            /** @var \Illuminate\Filesystem\FilesystemAdapter $s3 */
            $s3 = \Storage::disk('s3');
            return $s3->temporaryUrl($save->path, now()->addMinutes(10));
        }

        // Local/public etc.
        return url(\Storage::url($save->path));
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
