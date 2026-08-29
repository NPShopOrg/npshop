<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GameShareAccess extends Model
{
    use HasFactory;

    protected $fillable = [
        'share_id',
        'user_id',
        'ip_address',
        'user_agent',
        'accessed_at',
    ];

    protected $casts = [
        'accessed_at' => 'datetime',
    ];

    public $timestamps = false;

    /**
     * Relacionamento com o compartilhamento
     */
    public function share()
    {
        return $this->belongsTo(GameShare::class, 'share_id');
    }

    /**
     * Relacionamento com o usuário que acessou
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
