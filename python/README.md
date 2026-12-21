# GameTracker API for Python

A Python client for the API of [GameTracker.ro](https://www.gametracker.ro): game servers of Counter-Strike 1.6, CS2, Rust, Minecraft, SA-MP and many other games, with their map, players, rank and votes.

It needs Python 3.9 or newer and no other packages.

```bash
pip install gametracker-api
```

The games and single servers need no account. For the lists of servers, create a token on [GameTracker.ro](https://www.gametracker.ro) under **Settings > API Tokens** and keep it out of your repository.

```python
from gametracker_api import GameTracker

gametracker = GameTracker()  # no token

server = gametracker.find_server("1.2.3.4:27015")  # or its DNS name; None when it is not on GameTracker
if server:
    print(f"{server.name}: {server.players}/{server.max_players}, {server.url}")
same = gametracker.server(4268)  # by id
```

The lists:

```python
import os
from gametracker_api import GameTracker, GameTrackerError

gametracker = GameTracker(os.environ["GAMETRACKER_TOKEN"])

for server in gametracker.servers(game="cs16", country="RO", online=True, per_page=10):
    print(f"{server.name}: {server.players}/{server.max_players} on {server.map}")

for server in gametracker.all_servers(game="cs2"):
    ...  # Every server, page after page. Each 100 servers take one request.

try:
    gametracker.games()
except GameTrackerError as error:
    if error.status == 429:
        print(f"Wait {error.retry_after} seconds")
```

`status` of an error is the HTTP status, or 0 when there was no answer. In a Discord bot, call the client through `asyncio.to_thread`, because it waits for the answer.

The API takes 60 requests per minute from one address and checks a server every 5 or 10 minutes, so keep the answers for at least a minute. The API is described on [gametracker.ro/api](https://www.gametracker.ro/api).

## License

MIT
