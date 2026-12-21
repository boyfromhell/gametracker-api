<?php

declare(strict_types=1);

namespace GameTracker\Api;

use GameTracker\Api\Data\Game;
use GameTracker\Api\Data\Server;
use GameTracker\Api\Data\ServerPage;
use GameTracker\Api\Exceptions\ApiException;
use GameTracker\Api\Exceptions\AuthenticationException;
use GameTracker\Api\Exceptions\NotFoundException;
use GameTracker\Api\Exceptions\RateLimitException;

/** The GameTracker.ro API, described on https://www.gametracker.ro/api */
final class GameTracker
{
    public const MAX_PER_PAGE = 100;

    private readonly string $baseUrl;
    private readonly Transport $transport;

    /**
     * @param string $token Only the lists of servers need one, created under Settings > API Tokens.
     * @param bool $waitWhenLimited Sleeps until the API takes requests again instead of throwing. For commands and
     *     queues, not for web pages.
     */
    public function __construct(
        #[\SensitiveParameter] private readonly string $token = '',
        private readonly bool $waitWhenLimited = false,
        ?Transport $transport = null,
        string $baseUrl = 'https://www.gametracker.ro',
    ) {
        $this->transport = $transport ?? new CurlTransport();
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    /** @return list<Game> */
    public function games(): array
    {
        return array_map(Game::fromArray(...), $this->get('/games')['data']);
    }

    /** @throws NotFoundException */
    public function server(int $id): Server
    {
        return Server::fromArray($this->get("/servers/$id")['data'], $this->baseUrl);
    }

    /**
     * A page of servers, best rank first. Needs a token.
     *
     * @param string|null $game A slug, like `cs16`.
     * @param string|null $country Two letters, like `RO`.
     * @param string|null $map The exact name.
     * @param int $perPage At most 100.
     */
    public function servers(
        ?string $game = null,
        ?string $country = null,
        ?string $map = null,
        ?bool $online = null,
        int $perPage = 25,
        int $page = 1,
    ): ServerPage {
        $data = $this->get('/servers', [
            'game' => $game,
            'country' => $country,
            'map' => $map,
            'online' => $online === null ? null : ($online ? 'true' : 'false'),
            'per_page' => $perPage,
            'page' => $page,
        ]);

        return new ServerPage(
            array_map(fn (array $server): Server => Server::fromArray($server, $this->baseUrl), $data['data']),
            (int) $data['current_page'],
            (int) $data['last_page'],
            (int) $data['total'],
        );
    }

    /**
     * Every server that matches, page after page, asked for as you loop. Each 100 servers take a request. Needs a token.
     *
     * @return \Generator<int, Server>
     */
    public function allServers(
        ?string $game = null,
        ?string $country = null,
        ?string $map = null,
        ?bool $online = null,
    ): \Generator {
        $seen = [];
        $number = 1;
        do {
            $page = $this->servers($game, $country, $map, $online, self::MAX_PER_PAGE, $number++);
            foreach ($page as $server) {
                // Ranks move while the pages are read, so a server can show up twice.
                if (!isset($seen[$server->id])) {
                    $seen[$server->id] = true;
                    yield $server;
                }
            }
        } while ($page->hasMore() && count($page) > 0);
    }

    /**
     * The server at `ip:port` or `dns:port`, or null when it is not on GameTracker. One that moved is found by its old
     * address too.
     *
     * @param string|null $game A slug, like `cs16`, to take only a server of this game.
     */
    public function findServer(string $address, ?string $game = null): ?Server
    {
        $address = trim($address);
        if ($address === '') {
            return null;
        }
        try {
            $data = $this->get('/servers/' . str_replace('%3A', ':', rawurlencode($address)))['data'];
        } catch (NotFoundException) {
            return null;
        }
        // The API takes an id here too, which is not an address.
        if ((string) $data['id'] === $address || ($game !== null && $data['game']['slug'] !== $game)) {
            return null;
        }

        return Server::fromArray($data, $this->baseUrl);
    }

    /**
     * @param array<string, scalar|null> $query
     * @return array<string, mixed>
     */
    private function get(string $path, array $query = []): array
    {
        $query = http_build_query($query);
        $url = $this->baseUrl . '/api/v1' . $path . ($query === '' ? '' : "?$query");
        $headers = [
            'Accept' => 'application/json',
            'User-Agent' => 'gametracker-api-php',
        ];
        if (trim($this->token) !== '') {
            $headers['Authorization'] = 'Bearer ' . trim($this->token);
        }
        $response = $this->transport->get($url, $headers);
        if ($response->status === 429 && $this->waitWhenLimited) {
            sleep($response->retryAfter ?? 60);
            $response = $this->transport->get($url, $headers);
        }

        $data = match ($response->status) {
            200 => json_decode($response->body, true),
            401 => throw new AuthenticationException('The API token is missing, wrong or revoked.', 401),
            404 => throw new NotFoundException('There is no such server, or it is not public.', 404),
            429 => throw new RateLimitException('Too many requests.', $response->retryAfter ?? 60),
            default => throw new ApiException("GameTracker answered with status {$response->status}.", $response->status),
        };
        if (!is_array($data) || !is_array($data['data'] ?? null)) {
            throw new ApiException('GameTracker sent an answer that could not be read.', $response->status);
        }

        return $data;
    }
}
