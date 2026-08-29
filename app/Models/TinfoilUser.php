<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TinfoilUser extends Model
{
    use HasFactory;

    protected $table = 'tinfoil_users';

    protected $fillable = [
        'user_id',
        'username',
        'password',
        'active',
        'label',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    // evita expor password no JSON
    protected $hidden = ['password'];

    // sempre lowercase e sem espaços no username
    public function setUsernameAttribute($value)
    {
        $this->attributes['username'] = strtolower(preg_replace('/[^a-z0-9]/i', '', substr($value ?? '', 0, 8)));
    }

    // relação: pertence a User
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // helper para gerar credenciais alfanuméricas curtas
    public static function generateRandomCredential(int $len = 8): string
    {
        $len = max(4, min(8, $len)); // entre 4 e 8
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $s = '';
        for ($i = 0; $i < $len; $i++) {
            $s .= $chars[random_int(0, strlen($chars) - 1)];
        }
        // forçar alfanumérico e sem special chars
        return substr(preg_replace('/[^A-Za-z0-9]/', '', $s), 0, $len);
    }
}
