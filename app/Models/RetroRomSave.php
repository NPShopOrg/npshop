<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RetroRomSave extends Model
{
    use HasFactory;

    protected $table = 'retro_rom_saves';

    protected $fillable = [
        'user_id',
        'device_id',
        'game_key',
        'core',
        'slot_name',
        'kind',
        'storage_provider',
        'path',
        'filename',
        'size_bytes',
        'checksum_sha256',
    ];
}

