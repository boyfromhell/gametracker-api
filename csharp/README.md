# GameTracker API for C#

A C# client for the API of [GameTracker.ro](https://www.gametracker.ro): game servers of Counter-Strike 1.6, CS2, Rust, Minecraft, SA-MP and many other games, with their map, players, rank and votes.

It needs .NET 8 or newer and no other packages, so it also fits in CounterStrikeSharp plugins.

From the folder of your project:

```bash
git clone https://github.com/boyfromhell/gametracker-api.git ../gametracker-api
dotnet add reference ../gametracker-api/csharp/src/GameTracker.Api.csproj
```

Create a token on [GameTracker.ro](https://www.gametracker.ro) under **Settings > API Tokens** and keep it out of your repository.

```csharp
using GameTracker.Api;

var gametracker = new GameTrackerClient(Environment.GetEnvironmentVariable("GAMETRACKER_TOKEN")!);

var page = await gametracker.GetServersAsync(new ServerFilter(Game: "cs16", Country: "RO", Online: true), perPage: 10);
foreach (var server in page.Servers)
{
    Console.WriteLine($"{server.Name}: {server.Players.Current}/{server.Players.Max} on {server.Map}");
}

await foreach (var server in gametracker.GetAllServersAsync(new ServerFilter("cs2")))
{
    // Every server, page after page. Each 100 servers take one request.
}

var found = await gametracker.FindServerAsync("1.2.3.4:27015", "cs16"); // null when it is not listed
var mine = await gametracker.GetServerAsync(4268); // by id, the fast way
Console.WriteLine($"{mine.Reputation?.Score} {gametracker.GetServerUrl(mine)}");

try
{
    await gametracker.GetGamesAsync();
}
catch (GameTrackerException error) when (error.Status == 429)
{
    Console.WriteLine($"Wait {error.RetryAfter}");
}
```

`Status` of an error is the HTTP status, or 0 when there was no answer.

The API takes 60 requests per minute from one address and checks a server every 5 or 10 minutes, so keep the answers for at least a minute. Finding a server by its address reads the whole list of the game: do it once and keep the id. The API is described on [gametracker.ro/api](https://www.gametracker.ro/api).

## License

MIT
