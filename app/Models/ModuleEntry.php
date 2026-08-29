<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ModuleEntry extends Model
{
    use HasFactory;

    protected $fillable = [
        'module_build_id',
        'module_type',
        'key',
        'label',
        'description',
        'payload',
    ];

    protected $casts = [
        'payload' => 'array',
    ];

    public function build()
    {
        return $this->belongsTo(ModuleBuild::class, 'module_build_id');
    }
}
