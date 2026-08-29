<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DriveFileInspection extends Model
{
    protected $fillable = ['drive_file_id', 'md5', 'size_bytes', 'result', 'status', 'error_msg', 'inspected_at'];
    protected $casts = ['result' => 'array', 'inspected_at' => 'datetime'];
}
