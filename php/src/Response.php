<?php

declare(strict_types=1);

namespace GameTracker\Api;

final class Response
{
    /** @param int|null $retryAfter Seconds, when the API asked to wait. */
    public function __construct(
        public readonly int $status,
        public readonly string $body,
        public readonly ?int $retryAfter = null,
    ) {
    }
}
