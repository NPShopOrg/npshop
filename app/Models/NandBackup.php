<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * NPGuard — um componente (boot0/boot1/rawnand) de um backup de NAND no B2.
 */
class NandBackup extends Model
{
    protected $fillable = [
        'user_id',
        'device_id',
        'set_id',
        'serial',
        'component',
        'storage_provider',
        'bucket',
        'object_key',
        'upload_id',
        'status',
        'size_bytes',
        'checksum_sha256',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'size_bytes' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
