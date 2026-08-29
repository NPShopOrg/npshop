<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GameFolder extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'driveid',
        'folderid',
        'name',
        'description',
    ];

    /**
     * A GameFolder pertence a um User.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
