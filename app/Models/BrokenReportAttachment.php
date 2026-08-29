<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BrokenReportAttachment extends Model
{
    use HasFactory;

    protected $fillable = [
        'broken_report_id',
        'user_id',
        'path',
        'original_name',
        'mime',
        'size_bytes',
    ];

    public function brokenReport(): BelongsTo
    {
        return $this->belongsTo(BrokenReport::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
