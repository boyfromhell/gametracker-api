# GameTracker API for PHP

A PHP client for the API of [GameTracker.ro](https://www.gametracker.ro): game servers of Counter-Strike 1.6, CS2, Rust, Minecraft, SA-MP and many other games, with their map, players, rank and votes.

It needs PHP 8.1 or newer with curl, and no other packages.

```bash
composer require boyfromhell/gametracker-api
```

## Start

```php
use GameTracker\Api\GameTracker;

$gametracker = new GameTracker(); // no account needed

$server = $gametracker->findServer('1.2.3.4:27015'); // or its DNS name; null when it is not on GameTracker
echo "{$server?->name}: {$server?->players}/{$server?->maxPlayers} on {$server?->map}\n";
```

The lists of servers need a token. Log in on [GameTracker.ro](https://www.gametracker.ro), create one under **Settings > API Tokens** and keep it out of your code and your repository.

```php
$gametracker = new GameTracker(getenv('GAMETRACKER_TOKEN'));

foreach ($gametracker->servers(game: 'cs16', country: 'RO', online: true) as $server) {
    echo "{$server->name}: {$server->players}/{$server->maxPlayers} on {$server->map}\n";
}
```

## What it can do

```php
// Without a token:
$gametracker->games();                                       // every game, with the slug the filters take
$server = $gametracker->findServer('1.2.3.4:27015');         // by address
$server = $gametracker->findServer('1.2.3.4:27015', 'cs16'); // only a server of this game
$server = $gametracker->server(4268);                        // by id

// With a token:
$page = $gametracker->servers(map: 'de_dust2', perPage: 100, page: 2);
$page->total;                                                // also page, lastPage and hasMore()

foreach ($gametracker->allServers(game: 'cs2') as $server) {
    // Every server, page after page. Each 100 servers take one request.
}
```

A server has: `id`, `name`, `address`, `ip`, `dns`, `port`, `online`, `players`, `bots`, `maxPlayers`, `map`, `game`, `countryCode`, `countryName`, `rank`, `votes`, `reputation`, `lastScanAt`, `lastOnlineAt`, `url` (its page on GameTracker), `isFull()` and `raw`, the answer as it came. `reputation` is not in the lists.

## Limits

The API takes 60 requests per minute from one address, and a server is checked every 5 or 10 minutes, so keep the answers in a cache for at least a minute.

In commands and queues the client can wait by itself when it reaches the limit:

```php
$gametracker = new GameTracker($token, waitWhenLimited: true);
```

## Errors

They all extend `GameTracker\Api\Exceptions\ApiException`:

| Exception | When |
| --- | --- |
| `AuthenticationException` | The token is missing, wrong or revoked |
| `NotFoundException` | There is no such server, or it is not public |
| `RateLimitException` | Too many requests; `retryAfter` has the seconds to wait |
| `ConnectionException` | There was no answer |

## Laravel

The package registers itself. If you use the lists, put the token in `.env` and in `config/services.php`:

```php
'gametracker' => [
    'token' => env('GAMETRACKER_TOKEN'),
],
```

Then ask for the client where you need it:

```php
use GameTracker\Api\GameTracker;
use Illuminate\Support\Facades\Cache;

Route::get('/servers', function (GameTracker $gametracker) {
    // The raw answer is a plain array, which any cache can keep.
    return Cache::remember('servers', 60, fn () => $gametracker->findServer('1.2.3.4:27015')?->raw);
});
```

## License

MIT
