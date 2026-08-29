<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class ModuleBuild extends Model
{
    use HasFactory;

    protected $table = 'module_builds';
    protected $guarded = [];

    protected $casts = [
        'metadata' => 'array',
    ];

    public function entries(): HasMany
    {
        return $this->hasMany(ModuleEntry::class, 'module_build_id');
    }
}
