<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GameData extends Model
{
    use HasFactory;

    protected $table = 'gamedata';

    protected $primaryKey = 'titleid'; // Define a chave primária como 'titleid'
    public $incrementing = false; // Indica que a chave primária não é autoincrementável
    protected $keyType = 'string'; // Define que a chave primária é uma string

    protected $fillable = [
        'titleid',
        'name',
        'image',
        'description',
        'publisher',
        'languages',
        'rating',
        'age_rating',
        'size',
        'source_locale',
        'name_i18n',
        'description_i18n',
        'languages_json',
        'categories_json',
        'screenshots_json',
        'cover_url',
    ];

    protected $casts = [
        'name_i18n' => 'array',
        'description_i18n' => 'array',
        'languages_json' => 'array',
        'categories_json' => 'array',
        'screenshots_json' => 'array',
    ];

    public function games()
    {
        return $this->hasMany(Game::class, 'titleid', 'titleid');
    }
}
