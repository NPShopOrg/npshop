<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Forwarder extends Model
{
    protected $table = 'forwarders';
    protected $primaryKey = 'id';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'id', 'name', 'console', 'icon_url', 'region', 'description', 'size_bytes',
    ];
}
