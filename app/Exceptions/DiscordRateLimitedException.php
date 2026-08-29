<?php

namespace App\Exceptions;

use RuntimeException;

class DiscordRateLimitedException extends RuntimeException
{
    public function __construct(private readonly int $retryAfterSeconds, string $message = 'Discord API rate limited')
    {
        parent::__construct($message);
    }

    public function retryAfterSeconds(): int
    {
        return $this->retryAfterSeconds;
    }
}
