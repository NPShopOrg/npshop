<?php
// app/Models/GameUpdate.php
namespace App\Models;

use App\Support\StorageProviderCatalog;
use Illuminate\Database\Eloquent\Model;

class GameUpdate extends Model
{
    protected $fillable = [
        'user_id',
        'base_title_id',
        'program_id',
        'version_int',
        'version',
        'size_bytes',
        'fileSize',
        'md5',
        'md5Checksum',
        'drive_file_id',
        'url',
        'filename',
        'storage_provider',
        'bunny_url',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'size_bytes' => 'integer',
        'version_int' => 'integer',
    ];

    public function getDriveFileIdAttribute($value): ?string
    {
        return $value ?: ($this->attributes['url'] ?? null);
    }

    public function setDriveFileIdAttribute($value): void
    {
        $normalized = is_null($value) ? null : (string) $value;
        $this->attributes['drive_file_id'] = $normalized;
        $this->attributes['url'] = $normalized;
    }

    public function setUrlAttribute($value): void
    {
        $normalized = is_null($value) ? null : (string) $value;
        $this->attributes['url'] = $normalized;
        $this->attributes['drive_file_id'] = $normalized;
    }

    public function getBunnyUrlAttribute($value): ?string
    {
        return $value ?: ($this->attributes['url'] ?? null);
    }

    public function setBunnyUrlAttribute($value): void
    {
        $normalized = is_null($value) ? null : (string) $value;
        $this->attributes['url'] = $normalized;
        $this->attributes['drive_file_id'] = $normalized;
    }

    public function getSizeBytesAttribute($value): int
    {
        if (!is_null($value)) {
            return (int) $value;
        }
        return (int) ($this->attributes['fileSize'] ?? 0);
    }

    public function setSizeBytesAttribute($value): void
    {
        $normalized = (int) ($value ?? 0);
        $this->attributes['size_bytes'] = $normalized;
        $this->attributes['fileSize'] = (string) $normalized;
    }

    public function setFileSizeAttribute($value): void
    {
        $normalized = (int) ($value ?? 0);
        $this->attributes['fileSize'] = (string) $normalized;
        $this->attributes['size_bytes'] = $normalized;
    }

    public function getMd5Attribute($value): ?string
    {
        return $value ?: ($this->attributes['md5Checksum'] ?? null);
    }

    public function setMd5Attribute($value): void
    {
        $normalized = is_null($value) ? null : (string) $value;
        $this->attributes['md5'] = $normalized;
        $this->attributes['md5Checksum'] = $normalized;
    }

    public function setMd5ChecksumAttribute($value): void
    {
        $normalized = is_null($value) ? null : (string) $value;
        $this->attributes['md5Checksum'] = $normalized;
        $this->attributes['md5'] = $normalized;
    }

    public function getShortNameAttribute(): string
    {
        // nome curto: "[v123456]" OU fallback do filename enxuto
        if ($this->version) return $this->version; // já vem "[v%]" do teu fluxo
        $base = pathinfo((string)$this->filename, PATHINFO_FILENAME);
        $base = preg_replace('/(\[[^\]]+\]|\([^)]+\))/', ' ', $base);
        $base = trim(preg_replace('/\s+/', ' ', $base));
        return mb_strimwidth($base, 0, 40, '…');
    }
    public function baseGame()
    {
        return $this->belongsTo(Game::class, 'base_title_id', 'titleid');
    }

    public function game()
    {
        return $this->baseGame();
    }

    public function scopePremium($query)
    {
        return $query->whereIn('storage_provider', StorageProviderCatalog::premium());
    }
}
