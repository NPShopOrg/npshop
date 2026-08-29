<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Verified;

class MarkUserAsCertified
{
    public function handle(Verified $event): void
    {
        $user = $event->user;
        if (!$user->is_certified) {
            $user->forceFill(['is_certified' => true])->save();
        }
    }
}
