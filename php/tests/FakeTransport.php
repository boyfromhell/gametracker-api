<?php

declare(strict_types=1);

namespace GameTracker\Api\Tests;

use GameTracker\Api\Response;
use GameTracker\Api\Transport;

final class FakeTransport implements Transport
{
    /** @var list<array{url: string, headers: array<string, string>}> */
    public array $requests = [];

    /** @var list<Response> */
    private array $responses;

    public function __construct(Response ...$responses)
    {
        $this->responses = array_values($responses);
    }

    public static function json(mixed $data): Response
    {
        return new Response(200, json_encode($data, JSON_THROW_ON_ERROR));
    }

    public function get(string $url, array $headers): Response
    {
        $this->requests[] = ['url' => $url, 'headers' => $headers];

        return array_shift($this->responses) ?? throw new \LogicException("Unexpected request to $url");
    }
}
