<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HbDlcModRequirement extends Model
{
    protected $fillable = [
        'base_title_id',
        'dlc_program_id',
        'hb_mod_pack_id',
        'is_required',
        'notes',
    ];

    protected $casts = [
        'is_required' => 'boolean',
    ];

    public function pack()
    {
        return $this->belongsTo(HbModPack::class, 'hb_mod_pack_id');
    }
}
