<?php

declare(strict_types=1);

namespace GameTracker\Api\Tests;

use GameTracker\Api\CurlTransport;
use GameTracker\Api\Exceptions\ApiException;
use GameTracker\Api\Exceptions\AuthenticationException;
use GameTracker\Api\Exceptions\ConnectionException;
use GameTracker\Api\Exceptions\NotFoundException;
use GameTracker\Api\Exceptions\RateLimitException;
use GameTracker\Api\GameTracker;
use GameTracker\Api\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GameTrackerTest extends TestCase
{
    public function test_it_lists_games_with_the_token(): void
    {
        $transport = new FakeTransport(FakeTransport::json(['data' => [['id' => 1, 'slug' => 'cs16', 'title' => 'Counter-Strike 1.6']]]));

        $games = $this->api($transport)->games();

        self::assertSame(['cs16', 'Counter-Strike 1.6'], [$games[0]->slug, $games[0]->title]);
        self::assertSame('https://www.gametracker.ro/api/v1/games', $transport->requests[0]['url']);
        self::assertSame('Bearer secret', $transport->requests[0]['headers']['Authorization']);
    }

    public function test_it_reads_a_server(): void
    {
        $data = self::server(25, [
            'reputation' => ['score' => 88.4],
            'last_scan_on' => '2026-03-10T11:30:00+02:00',
        ]);

        $server = $this->api(new FakeTransport(FakeTransport::json(['data' => $data])))->server(25);

        self::assertSame('Server 25', $server->name);
        self::assertSame([12, 3, 32], [$server->players, $server->bots, $server->maxPlayers]);
        self::assertSame(['de_dust2', 'cs16', 'RO', 4, 120, 88.4], [$server->map, $server->game?->slug, $server->countryCode, $server->rank, $server->votes, $server->reputation]);
        self::assertSame('https://www.gametracker.ro/server/192.0.2.25:27015', $server->url);
        self::assertSame('2026-03-10T09:30:00+00:00', $server->lastScanAt?->setTimezone(new \DateTimeZone('UTC'))->format('c'));
        self::assertNull($server->lastOnlineAt);
        self::assertFalse($server->isFull());
        self::assertSame($data, json_decode(json_encode($server, JSON_THROW_ON_ERROR), true));
    }

    public function test_it_reads_a_server_that_reports_little(): void
    {
        $data = self::server(7, [
            'hostname' => null, 'map' => null, 'dns' => '', 'online' => false,
            'country' => ['code' => null, 'name' => null, 'iso2' => null],
            'game' => ['slug' => null, 'title' => null], 'ranking' => ['rank' => null],
        ]);

        $server = $this->api(new FakeTransport(FakeTransport::json(['data' => $data])))->server(7);

        self::assertSame('192.0.2.7:27015', $server->name);
        self::assertNull($server->map);
        self::assertNull($server->dns);
        self::assertNull($server->game);
        self::assertNull($server->rank);
        self::assertNull($server->reputation);
    }

    public function test_it_sends_the_filters(): void
    {
        $transport = new FakeTransport(self::page([1, 2], 2, 5));

        $page = $this->api($transport)->servers(game: 'cs16', country: 'RO', online: false, perPage: 2, page: 2);

        parse_str((string) parse_url($transport->requests[0]['url'], PHP_URL_QUERY), $query);
        self::assertSame(['game' => 'cs16', 'country' => 'RO', 'online' => 'false', 'per_page' => '2', 'page' => '2'], $query);
        self::assertCount(2, $page);
        self::assertSame([2, 5, true], [$page->page, $page->lastPage, $page->hasMore()]);
    }

    public function test_it_walks_every_page_without_repeating_a_server(): void
    {
        $transport = new FakeTransport(self::page([1, 2], 1, 3), self::page([2, 3], 2, 3), self::page([4], 3, 3));

        $ids = [];
        foreach ($this->api($transport)->allServers(game: 'cs16') as $server) {
            $ids[] = $server->id;
        }

        self::assertSame([1, 2, 3, 4], $ids);
        self::assertCount(3, $transport->requests);
    }

    public function test_it_finds_a_server_with_one_request(): void
    {
        $find = function (string $address, ?string $game = null, ?Response $response = null): array {
            $transport = new FakeTransport($response ?? FakeTransport::json(['data' => self::server(2)]));

            return [$this->api($transport)->findServer($address, $game)?->id, array_column($transport->requests, 'url')];
        };

        $url = 'https://www.gametracker.ro/api/v1/servers/192.0.2.2:27015';
        self::assertSame([2, [$url]], $find(' 192.0.2.2:27015', 'cs16'));
        self::assertSame([2, [$url]], $find('192.0.2.2:27015'));
        self::assertSame([null, [$url]], $find('192.0.2.2:27015', 'cs2'));
        self::assertSame([null, [$url]], $find('192.0.2.2:27015', null, new Response(404, '{}')));
        self::assertNull($find('2')[0], 'An id is not an address.');
        self::assertSame([null, []], $find(' '));
        self::assertSame(['https://www.gametracker.ro/api/v1/servers/..%2Fgames'], $find('../games')[1]);
    }

    /** @param class-string<ApiException> $exception */
    #[DataProvider('failures')]
    public function test_it_names_what_went_wrong(Response $response, string $exception): void
    {
        $this->expectException($exception);
        $this->expectExceptionCode($response->status);

        $this->api(new FakeTransport($response))->server(1);
    }

    /** @return array<string, array{Response, class-string<ApiException>}> */
    public static function failures(): array
    {
        return [
            'wrong token' => [new Response(401, '{}'), AuthenticationException::class],
            'no such server' => [new Response(404, '{}'), NotFoundException::class],
            'too many requests' => [new Response(429, '{}', 5), RateLimitException::class],
            'server error' => [new Response(500, 'oops'), ApiException::class],
            'not JSON' => [new Response(200, '<html>'), ApiException::class],
        ];
    }

    public function test_it_tells_how_long_to_wait(): void
    {
        try {
            $this->api(new FakeTransport(new Response(429, '{}', 42)))->games();
            self::fail('Nothing was thrown.');
        } catch (RateLimitException $exception) {
            self::assertSame(42, $exception->retryAfter);
        }
    }

    public function test_it_can_wait_by_itself(): void
    {
        $transport = new FakeTransport(new Response(429, '{}', 0), FakeTransport::json(['data' => []]));

        self::assertSame([], (new GameTracker('secret', waitWhenLimited: true, transport: $transport))->games());
        self::assertCount(2, $transport->requests);
    }

    public function test_no_answer_is_a_connection_exception(): void
    {
        $this->expectException(ConnectionException::class);

        (new GameTracker('secret', transport: new CurlTransport(2), baseUrl: 'http://127.0.0.1:1'))->games();
    }

    public function test_it_works_without_a_token(): void
    {
        $transport = new FakeTransport(FakeTransport::json(['data' => []]), FakeTransport::json(['data' => []]));

        (new GameTracker(transport: $transport))->games();
        (new GameTracker(' ', transport: $transport))->games();

        self::assertArrayNotHasKey('Authorization', $transport->requests[0]['headers']);
        self::assertArrayNotHasKey('Authorization', $transport->requests[1]['headers']);
    }

    private function api(FakeTransport $transport): GameTracker
    {
        return new GameTracker('secret', transport: $transport);
    }

    /** @param list<int> $ids */
    private static function page(array $ids, int $page, int $last): Response
    {
        return FakeTransport::json([
            'data' => array_map(self::server(...), $ids), 'current_page' => $page, 'last_page' => $last, 'total' => 9,
        ]);
    }

    /**
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    private static function server(int $id, array $changes = []): array
    {
        return array_replace([
            'id' => $id, 'hostname' => "Server $id", 'ip' => "192.0.2.$id", 'dns' => null, 'port' => 27015,
            'address' => "192.0.2.$id:27015", 'url_slug' => "192.0.2.$id:27015", 'online' => true,
            'players' => ['current' => 12, 'bots' => 3, 'max' => 32], 'map' => 'de_dust2',
            'country' => ['code' => 'RO', 'name' => 'Romania', 'iso2' => 'RO'],
            'game' => ['slug' => 'cs16', 'title' => 'Counter-Strike 1.6'], 'ranking' => ['rank' => 4],
            'votes' => ['score' => 120, 'up' => 150, 'down' => 30], 'last_scan_on' => null, 'last_online_on' => null,
        ], $changes);
    }
}
