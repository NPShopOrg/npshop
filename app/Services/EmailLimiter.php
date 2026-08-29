<?php

namespace App\Services;

use App\Models\EmailLimit;
use Carbon\Carbon;

class EmailLimiter
{
    public function canSend(): bool
    {
        $today = Carbon::today();

        $record = EmailLimit::firstOrCreate(
            ['date' => $today],
            ['sent' => 0]
        );

        $limit = $this->getDailyLimit();

        return $record->sent < $limit;
    }

    public function increment(): void
    {
        EmailLimit::where('date', now()->toDateString())
            ->increment('sent');
    }

    private function getDailyLimit(): int
    {
        $day = now()->diffInDays(config('app.launch_date'));

        return match (true) {
            $day <= 1 => 50,
            $day <= 2 => 100,
            $day <= 3 => 200,
            $day <= 5 => 500,
            default => 1000,
        };
    }
}