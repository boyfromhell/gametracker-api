using System.Globalization;
using System.Net.Http.Headers;
using System.Runtime.CompilerServices;
using System.Text.Json;

namespace GameTracker.Api;

/// <summary>The GameTracker.ro API, described on https://www.gametracker.ro/api</summary>
public sealed class GameTrackerClient
{
    private const int MaxPerPage = 100;

    private static readonly HttpClient SharedHttp = new() { Timeout = TimeSpan.FromSeconds(10) };
    private static readonly JsonSerializerOptions Json = new() { PropertyNamingPolicy = JsonNamingPolicy.SnakeCaseLower };

    private readonly HttpClient _http;
    private readonly string _token;
    private readonly string _baseUrl;

    /// <param name="token">Only the lists of servers need one, created under Settings > API Tokens.</param>
    public GameTrackerClient(string? token = null, HttpClient? http = null, string baseUrl = "https://www.gametracker.ro")
    {
        _token = token?.Trim() ?? "";
        _http = http ?? SharedHttp;
        _baseUrl = baseUrl.TrimEnd('/');
    }

    public async Task<IReadOnlyList<Game>> GetGamesAsync(CancellationToken cancellation = default) =>
        (await GetAsync<Data<List<Game>>>("/games", cancellation).ConfigureAwait(false)).Content;

    public async Task<Server> GetServerAsync(long id, CancellationToken cancellation = default) =>
        (await GetAsync<Data<Server>>($"/servers/{id}", cancellation).ConfigureAwait(false)).Content;

    /// <summary>A page of servers, best rank first. Needs a token.</summary>
    /// <param name="perPage">At most 100.</param>
    public async Task<ServerPage> GetServersAsync(
        ServerFilter? filter = null, int perPage = 25, int page = 1, CancellationToken cancellation = default)
    {
        var query = new List<string> { $"per_page={perPage}", $"page={page}" };
        void Add(string name, string? value)
        {
            if (value is not null)
            {
                query.Add($"{name}={Uri.EscapeDataString(value)}");
            }
        }
        Add("game", filter?.Game);
        Add("country", filter?.Country);
        Add("map", filter?.Map);
        Add("online", filter?.Online is { } online ? (online ? "true" : "false") : null);

        var answer = await GetAsync<PageData>($"/servers?{string.Join('&', query)}", cancellation).ConfigureAwait(false);
        return new ServerPage(answer.Data, answer.CurrentPage, answer.LastPage, answer.Total);
    }

    /// <summary>
    /// Every server that matches, page after page, asked for as you loop. Each 100 servers take a request.
    /// Needs a token.
    /// </summary>
    public async IAsyncEnumerable<Server> GetAllServersAsync(
        ServerFilter? filter = null, [EnumeratorCancellation] CancellationToken cancellation = default)
    {
        var seen = new HashSet<long>();
        for (int number = 1, last = 1; number <= last; number++)
        {
            var page = await GetServersAsync(filter, MaxPerPage, number, cancellation).ConfigureAwait(false);
            last = page.LastPage;
            // Ranks move while the pages are read, so a server can show up twice.
            foreach (var server in page.Servers.Where(server => seen.Add(server.Id)))
            {
                yield return server;
            }
        }
    }

    /// <summary>
    /// The server at <c>ip:port</c> or <c>dns:port</c>, or null when it is not on GameTracker. One that moved is found by
    /// its old address too.
    /// </summary>
    /// <param name="game">A slug, like <c>cs16</c>, to take only a server of this game.</param>
    public async Task<Server?> FindServerAsync(
        string address, string? game = null, CancellationToken cancellation = default)
    {
        address = address.Trim();
        if (address.Length == 0)
        {
            return null;
        }
        try
        {
            var server = (await GetAsync<Data<Server>>($"/servers/{Escape(address)}", cancellation).ConfigureAwait(false)).Content;
            // The API takes an id here too, which is not an address.
            return server.Id.ToString(CultureInfo.InvariantCulture) == address || (game is not null && server.Game.Slug != game)
                ? null
                : server;
        }
        catch (GameTrackerException exception) when (exception.Status == 404)
        {
            return null;
        }
    }

    /// <summary>The page of a server on GameTracker.</summary>
    public string GetServerUrl(Server server) =>
        $"{_baseUrl}/server/{Escape(server.UrlSlug)}";

    private static string Escape(string text) => Uri.EscapeDataString(text).Replace("%3A", ":");

    private async Task<T> GetAsync<T>(string path, CancellationToken cancellation) where T : class
    {
        using var request = new HttpRequestMessage(HttpMethod.Get, $"{_baseUrl}/api/v1{path}");
        if (_token.Length > 0)
        {
            request.Headers.Authorization = new AuthenticationHeaderValue("Bearer", _token);
        }
        request.Headers.Accept.Add(new MediaTypeWithQualityHeaderValue("application/json"));
        request.Headers.UserAgent.Add(new ProductInfoHeaderValue("gametracker-api-csharp", "1.1"));
        int status;
        string body;
        TimeSpan? wait;
        try
        {
            using var response = await _http.SendAsync(request, cancellation).ConfigureAwait(false);
            status = (int)response.StatusCode;
            wait = response.Headers.RetryAfter?.Delta;
            body = await response.Content.ReadAsStringAsync(cancellation).ConfigureAwait(false);
        }
        catch (Exception exception) when (
            exception is HttpRequestException || (exception is OperationCanceledException && !cancellation.IsCancellationRequested))
        {
            throw new GameTrackerException("GameTracker did not answer.", inner: exception);
        }

        switch (status)
        {
            case 200:
                break;
            case 401:
                throw new GameTrackerException("The API token is missing, wrong or revoked.", status);
            case 404:
                throw new GameTrackerException("There is no such server, or it is not public.", status);
            case 429:
                throw new GameTrackerException("Too many requests.", status, wait ?? TimeSpan.FromSeconds(60));
            default:
                throw new GameTrackerException($"GameTracker answered with status {status}.", status);
        }
        try
        {
            return JsonSerializer.Deserialize<T>(body, Json) ?? throw new JsonException("The answer is null.");
        }
        catch (JsonException exception)
        {
            throw new GameTrackerException("GameTracker sent an answer that could not be read.", status, inner: exception);
        }
    }

    private sealed record Data<T>([property: System.Text.Json.Serialization.JsonPropertyName("data")] T Content);

    private sealed record PageData(List<Server> Data, int CurrentPage, int LastPage, int Total);
}
