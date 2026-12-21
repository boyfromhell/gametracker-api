<?php

declare(strict_types=1);

namespace GameTracker\Api;

use GameTracker\Api\Exceptions\ConnectionException;

/** Sends the requests. Bring your own to use another HTTP client, or a fake one in tests. */
interface Transport
{
    /**
     * @param array<string, string> $headers
     * @throws ConnectionException When there is no answer.
     */
    public function get(string $url, array $headers): Response;
}
