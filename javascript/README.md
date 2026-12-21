# GameTracker API for JavaScript

A JavaScript client for the API of [GameTracker.ro](https://www.gametracker.ro): game servers of Counter-Strike 1.6, CS2, Rust, Minecraft, SA-MP and many other games, with their map, players, rank and votes.

It needs Node.js 18 or newer, Deno or Bun, has no dependencies and comes with TypeScript types. Do not use it in the browser: everybody would see your token.

From your project:

```bash
git clone https://github.com/boyfromhell/gametracker-api.git
npm install ./gametracker-api/javascript
```

Create a token on [GameTracker.ro](https://www.gametracker.ro) under **Settings > API Tokens** and keep it out of your repository.

```js
import { GameTracker, GameTrackerError } from 'gametracker-api';

const gametracker = new GameTracker(process.env.GAMETRACKER_TOKEN);

const { servers, total } = await gametracker.servers({ game: 'cs16', country: 'RO', online: true, perPage: 10 });
for (const server of servers) {
  console.log(`${server.hostname}: ${server.players.current}/${server.players.max} on ${server.map}`);
}

for await (const server of gametracker.allServers({ game: 'cs2' })) {
  // Every server, page after page. Each 100 servers take one request.
}

const found = await gametracker.findServer('1.2.3.4:27015', 'cs16'); // null when it is not listed
const server = await gametracker.server(4268); // by id, the fast way
console.log(server.reputation.score, server.url);

try {
  await gametracker.games();
} catch (error) {
  if (error instanceof GameTrackerError && error.status === 429) {
    console.log(`Wait ${error.retryAfter} seconds`);
  }
}
```

`status` of an error is the HTTP status, or 0 when there was no answer.

The API takes 60 requests per minute from one address and checks a server every 5 or 10 minutes, so keep the answers for at least a minute. Finding a server by its address reads the whole list of the game: do it once and keep the id. The API is described on [gametracker.ro/api](https://www.gametracker.ro/api).

## License

MIT
