<?php

declare(strict_types=1);

namespace GameTracker\Api\Exceptions;

/** More than 60 requests in a minute from one address. */
final class RateLimitException extends ApiException
{
    /** @param int $retryAfter Seconds to wait before the next request. */
    public function __construct(string $message, public readonly int $retryAfter)
    {
        parent::__construct($message, 429);
    }
}
