<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Translation extends Model
{
    use HasFactory;

    protected $fillable = [
        'game_id',
        'title',
        'titleid',
        'description',
        'archive_path',
        'archive_name',
        'archive_size',
        'archive_sha256',
        'has_dubbing',
        'metadata',
        'is_active',
        'visibility',
        'created_by',
        'approved_by',
    ];

    protected $casts = [
        'metadata' => 'array',
        'is_active' => 'boolean',
        'archive_size' => 'integer',
        'has_dubbing' => 'boolean',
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
        return $this->hasMany(TranslationBuild::class);
    }

    public function scopePublic($query)
    {
        return $query->where('visibility', 'public')->where('is_active', true);
    }
}
