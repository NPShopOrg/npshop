<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TitledbVersion extends Model
{
    protected $table = 'titledb_versions';
    protected $primaryKey = 'titleid';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'titleid',
        'type',
        'version_int',
        'base_titleid',
    ];

    protected $casts = [
        'version_int' => 'integer',
    ];

    public function titledbEntry(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(TitledbEntry::class, 'base_titleid', 'titleid');
    }

    public function game(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Game::class, 'base_titleid', 'titleid');
    }
}
