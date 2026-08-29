<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NswpediaGameMetadata extends Model
{
    protected $table = 'nswpedia_game_metadata';

    protected $fillable = [
        'titleid',
        'game_id',
        'source_url',
        'source_slug',
        'source_post_id',
        'source_title',
        'source_search_query',
        'match_score',
        'source_published_at',
        'source_updated_at',
        'version',
        'required_firmware',
        'language',
        'file_size',
        'description',
        'installation_instruction',
        'mod_notes',
        'cheats_usage',
        'useful_links_json',
        'extra_fields',
        'screenshots_json',
        'raw_json',
        'last_synced_at',
    ];

    protected $casts = [
        'useful_links_json' => 'array',
        'extra_fields' => 'array',
        'screenshots_json' => 'array',
        'raw_json' => 'array',
        'source_published_at' => 'datetime',
        'source_updated_at' => 'datetime',
        'last_synced_at' => 'datetime',
    ];

    public function game()
    {
        return $this->belongsTo(Game::class);
    }
}
