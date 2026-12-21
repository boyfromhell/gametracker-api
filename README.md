# GameTracker API clients

[![tests](https://github.com/boyfromhell/gametracker-api/actions/workflows/tests.yml/badge.svg)](https://github.com/boyfromhell/gametracker-api/actions/workflows/tests.yml)

Clients for the API of [GameTracker.ro](https://www.gametracker.ro) in seven languages. They give you the game servers of Counter-Strike 1.6, CS2, Rust, Minecraft, SA-MP and many other games, with their map, players, rank and votes: for websites, Discord bots, plugins and dashboards.

| Language | Folder | Needs | Other packages |
| --- | --- | --- | --- |
| PHP, with Laravel support | [php](php) | PHP 8.1 | none |
| JavaScript and TypeScript | [javascript](javascript) | Node.js 18, Deno or Bun | none |
| Python | [python](python) | Python 3.9 | none |
| Go | [go](go) | Go 1.23 | none |
| Rust | [rust](rust) | Rust 1.88 | reqwest, serde, thiserror |
| C# | [csharp](csharp) | .NET 8 | none |
| Java | [java](java) | Java 17 | Gson |

Each folder has its own README with how to install and use it. All of them can:

- list the games
- list servers by game, country, map and online status, a page at a time or all of them
- give one server by its id, with its reputation
- find a server by `ip:port` or DNS name
- tell a wrong token, a missing server and too many requests apart

## Token

Log in on [GameTracker.ro](https://www.gametracker.ro) and create one under **Settings > API Tokens**. Keep it on your server, in an environment variable: not in your repository, and not in code that runs in the browser.

## Limits

The API takes 60 requests per minute from one address. A server is checked every 5 or 10 minutes, so keep the answers in a cache for at least a minute. Finding a server by its address reads the whole list of the game: do it once and keep the id.

The API itself is described on [gametracker.ro/api](https://www.gametracker.ro/api).

## Just want a page with your servers?

[gametracker-server-list](https://github.com/boyfromhell/gametracker-server-list) is a ready one in PHP.

## Tests

Every language is tested against the same fake API, which needs Python 3:

```bash
./test.sh python go    # or php, javascript, rust, csharp, java
```

## License

MIT
