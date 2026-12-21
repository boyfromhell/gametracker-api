<?php

declare(strict_types=1);

namespace GameTracker\Api;

use GameTracker\Api\Exceptions\ConnectionException;

final class CurlTransport implements Transport
{
    public function __construct(private readonly int $timeout = 10)
    {
    }

    public function get(string $url, array $headers): Response
    {
        $retryAfter = null;
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = "$name: $value";
        }
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => min(5, $this->timeout),
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_ENCODING => '',
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $header) use (&$retryAfter): int {
                if (preg_match('/^retry-after:\s*(\d+)/i', $header, $match) === 1) {
                    $retryAfter = (int) $match[1];
                }

                return strlen($header);
            },
        ]);
        $body = curl_exec($handle);
        if (!is_string($body)) {
            throw new ConnectionException('GameTracker did not answer: ' . curl_error($handle));
        }

        return new Response((int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE), $body, $retryAfter);
    }
}
