<?php

namespace App\Models;

use App\Models\CheatBuild;
use App\Models\CheatValidation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Cheat extends Model
{
    use HasFactory;

    protected $fillable = [
        'game_id',
        'title',
        'titleid',
        'pid',
        'category',
        'description',
        'code_snippet',
        'metadata',
        'is_active',
        'visibility',
        'created_by',
        'approved_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'metadata' => 'array',
    ];

    public function game()
    {
        return $this->belongsTo(Game::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function builds()
    {
        return $this->hasMany(CheatBuild::class);
    }

    public function validations()
    {
        return $this->hasMany(CheatValidation::class);
    }

    public function scopePublic($query)
    {
        return $query->where('visibility', 'public')->where('is_active', true);
    }
}
