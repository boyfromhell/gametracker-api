// Run with ../test.sh csharp, which starts the fake API.
using GameTracker.Api;

var url = Environment.GetEnvironmentVariable("GAMETRACKER_TEST_URL") ?? throw new Exception("run ../test.sh csharp");
var api = Client("good");
var cs16 = new ServerFilter("cs16");

Check("games", (await api.GetGamesAsync())[0].Slug == "cs16");

var page = await api.GetServersAsync(cs16 with { Country = "RO", Online = false }, perPage: 2, page: 2);
Check("filters", page.Servers.Select(server => server.Id).SequenceEqual([6L, 8L]));
Check("pages", (page.Page, page.LastPage, page.Total) == (2, 63, 125));

var ids = new HashSet<long>();
await foreach (var server in api.GetAllServersAsync(cs16))
{
    ids.Add(server.Id);
}
Check("every server once", ids.Count == 250);

var one = await api.GetServerAsync(1);
Check("one server", one.Reputation?.Score == 88.4 && one.LastScanOn == DateTimeOffset.Parse("2026-03-10T09:30:00Z"));
var bare = await api.GetServerAsync(3);
Check("a server that reports little", bare is { Name: "192.0.2.3:27015", Map: null, Ranking.Rank: null, LastScanOn: null });

var found = await api.FindServerAsync(" play.example.com:27015", "cs16");
Check("finding by address", found?.Id == 2 && api.GetServerUrl(found) == $"{url}/server/Play.Example.com:27015");
Check("with its reputation", found?.Reputation?.Score == 88.4);
foreach (var (address, game) in new (string, string?)[] { ("192.0.2.251:27015", "cs16"), ("192.0.2.2:27015", "cs2"), ("2", null), (" ", null), ("../games", null) })
{
    Check($"not finding '{address}'", await api.FindServerAsync(address, game) is null);
}

var open = new GameTrackerClient(baseUrl: url);
Check("games without a token", (await open.GetGamesAsync()).Count == 1);
Check("a server without a token", (await open.FindServerAsync("192.0.2.1:27015"))?.Id == 1);
Check("a server that moved", (await open.FindServerAsync("192.0.2.254:27015"))?.Id == 4);
await Fails("lists without a token", () => open.GetServersAsync(), 401);
await Fails("lists with an empty token", () => Client(" ").GetServersAsync(), 401);
await Fails("finding with a wrong token", () => Client("bad").FindServerAsync("192.0.2.1:27015"), 401);

await Fails("no such server", () => api.GetServerAsync(999), 404);
await Fails("wrong token", () => Client("bad").GetGamesAsync(), 401);
await Fails("too many requests", () => Client("limited").GetGamesAsync(), 429, TimeSpan.FromSeconds(7));
await Fails("server error", () => Client("broken").GetGamesAsync(), 500);
await Fails("not JSON", () => Client("html").GetGamesAsync(), 200);
await Fails("no answer", () => new GameTrackerClient("good", baseUrl: "http://127.0.0.1:1").GetGamesAsync(), 0);
Console.WriteLine("All checks passed");

GameTrackerClient Client(string token) => new(token, baseUrl: url);

static void Check(string name, bool passed)
{
    if (!passed)
    {
        Console.Error.WriteLine($"FAILED: {name}");
        Environment.Exit(1);
    }
    Console.WriteLine($"ok {name}");
}

static async Task Fails(string name, Func<Task> call, int status, TimeSpan? retryAfter = null)
{
    try
    {
        await call();
        Check(name, false);
    }
    catch (GameTrackerException exception)
    {
        Check(name, exception.Status == status && exception.RetryAfter == retryAfter);
    }
}
