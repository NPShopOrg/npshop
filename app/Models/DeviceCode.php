<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class DeviceCode extends Model
{
    use SoftDeletes;
    protected $table = 'device_codes';
    protected $fillable = [
        'device_code',
        'user_code',
        'device_id',
        'serial',
        'console_name',
        'switch_model',
        'age_rating_max',
        'joycon_color',
        'joycon_left_color',
        'joycon_right_color',
        'is_switch_lite',
        'is_switch_oled',
        'user_id',
        'status',
        'interval_sec',
        'profile_locked_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'approved_at' => 'datetime',
        'revoked_at' => 'datetime',
        'profile_locked_at' => 'datetime',
        'is_switch_lite' => 'boolean',
        'is_switch_oled' => 'boolean',
    ];

    public function markApproved(int $userId): void
    {
        $this->status = 'approved';
        $this->user_id = $userId;
        $this->approved_at = now();
        $this->save();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Perfis atualmente ativos neste console (console -> perfil). */
    public function profiles()
    {
        return $this->hasMany(\App\Models\Profile::class, 'device_id', 'device_id');
    }
}
