<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HbModPack extends Model
{
    protected $fillable = [
        'slug',
        'name',
        'base_title_id',
        'version',
        'description',
        'target_build_ids',
        'files',
        'install_instructions',
        'rollback_instructions',
        'manifest_sha256',
        'min_app_version',
        'is_active',
        'published_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'target_build_ids' => 'array',
        'files' => 'array',
        'install_instructions' => 'array',
        'rollback_instructions' => 'array',
        'is_active' => 'boolean',
        'published_at' => 'datetime',
    ];

    public function dlcRequirements()
    {
        return $this->hasMany(HbDlcModRequirement::class, 'hb_mod_pack_id');
    }
}
