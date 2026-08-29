<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class GameShare extends Model
{
    use HasFactory;

    protected $fillable = [
        'owner_id',
        'game_id',
        'share_token',
        'is_active',
        'description',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Boot do model para gerar token automaticamente
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($share) {
            if (empty($share->share_token)) {
                $share->share_token = Str::random(32);
            }
        });
    }

    /**
     * Relacionamento com o dono do compartilhamento
     */
    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * Relacionamento com o jogo base
     */
    public function game()
    {
        return $this->belongsTo(Game::class);
    }

    /**
     * Relacionamento com os acessos
     */
    public function accesses()
    {
        return $this->hasMany(GameShareAccess::class, 'share_id');
    }

    /**
     * Scope para compartilhamentos ativos
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
