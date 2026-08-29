<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TranslationBuild extends Model
{
    use HasFactory;

    protected $fillable = [
        'translation_id',
        'module_build_id',
        'build_id',
        'build_label',
        'compatibility_notes',
    ];

    public function translation()
    {
        return $this->belongsTo(Translation::class);
    }

    public function build()
    {
        return $this->belongsTo(ModuleBuild::class, 'module_build_id');
    }
}
