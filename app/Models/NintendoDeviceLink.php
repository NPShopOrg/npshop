<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Vínculo device -> dev_account -> conta Nintendo NPShop.
 */
class NintendoDeviceLink extends Model
{
    protected $fillable = ['device_id', 'dev_account', 'nintendo_account_id'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(NintendoAccount::class, 'nintendo_account_id');
    }
}
