<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CheatBuild extends Model
{
    use HasFactory;

    protected $fillable = [
        'cheat_id',
        'module_build_id',
        'build_label',
        'compatibility_notes',
    ];

    public function cheat()
    {
        return $this->belongsTo(Cheat::class);
    }

    public function build()
    {
        return $this->belongsTo(ModuleBuild::class, 'module_build_id');
    }
}
