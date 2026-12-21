namespace GameTracker.Api;

/// <param name="Slug">The short name the filters take, like <c>cs16</c>.</param>
public sealed record Game(long Id, string Slug, string Title);

public sealed record Players(int Current, int Bots, int Max);

public sealed record Country(string? Code, string? Name);

public sealed record ServerGame(string? Slug, string? Title);

public sealed record Ranking(int? Rank);

public sealed record Votes(int Score, int Up, int Down);

public sealed record Reputation(double? Score, double? Stability, double? RedirectRisk);

/// <param name="Address"><c>ip:port</c>, or the guild id of a Discord server.</param>
/// <param name="Players">Without the bots the server declares, which are counted apart.</param>
/// <param name="Ranking">The position among the servers of the same game.</param>
/// <param name="Reputation">Only when the server was asked for by its id.</param>
public sealed record Server(
    long Id,
    string? Hostname,
    string Ip,
    string? Dns,
    int Port,
    string Address,
    string UrlSlug,
    bool Online,
    Players Players,
    string? Map,
    Country Country,
    ServerGame Game,
    Ranking Ranking,
    Votes Votes,
    DateTimeOffset? LastScanOn,
    DateTimeOffset? LastOnlineOn,
    Reputation? Reputation)
{
    /// <summary>The hostname, or the address when the server reports none.</summary>
    public string Name => string.IsNullOrWhiteSpace(Hostname) ? Address : Hostname.Trim();
}

/// <summary>What is null is left out.</summary>
/// <param name="Game">A slug, like <c>cs16</c>.</param>
/// <param name="Country">Two letters, like <c>RO</c>.</param>
/// <param name="Map">The exact name.</param>
public sealed record ServerFilter(string? Game = null, string? Country = null, string? Map = null, bool? Online = null);

public sealed record ServerPage(IReadOnlyList<Server> Servers, int Page, int LastPage, int Total);

/// <summary>Anything that went wrong with a request.</summary>
/// <param name="status">The HTTP status, or 0 when there was no answer.</param>
/// <param name="retryAfter">How long to wait after too many requests.</param>
public sealed class GameTrackerException(
    string message, int status = 0, TimeSpan? retryAfter = null, Exception? inner = null) : Exception(message, inner)
{
    public int Status { get; } = status;
    public TimeSpan? RetryAfter { get; } = retryAfter;
}
