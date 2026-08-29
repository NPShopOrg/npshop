<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Cheat;
use App\Models\User;

class CheatValidation extends Model
{
    use HasFactory;

    protected $fillable = [
        'cheat_id',
        'user_id',
        'result',
        'notes',
    ];

    public function cheat()
    {
        return $this->belongsTo(Cheat::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
