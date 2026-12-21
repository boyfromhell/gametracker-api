package ro.gametracker.api;

import com.google.gson.Gson;
import com.google.gson.GsonBuilder;
import com.google.gson.JsonDeserializer;
import com.google.gson.JsonParseException;
import com.google.gson.reflect.TypeToken;
import java.io.IOException;
import java.lang.reflect.Type;
import java.net.URI;
import java.net.URLEncoder;
import java.net.http.HttpClient;
import java.net.http.HttpRequest;
import java.net.http.HttpResponse;
import java.nio.charset.StandardCharsets;
import java.time.Duration;
import java.time.OffsetDateTime;
import java.util.ArrayList;
import java.util.HashSet;
import java.util.List;
import java.util.Optional;
import java.util.Set;

/**
 * The <a href="https://www.gametracker.ro/api">GameTracker.ro API</a>. Every method waits for the answer, so on a game
 * server call them away from the main thread.
 */
public final class GameTracker {
    private static final int MAX_PER_PAGE = 100;
    private static final Gson GSON = new GsonBuilder()
            .registerTypeAdapter(OffsetDateTime.class,
                    (JsonDeserializer<OffsetDateTime>) (json, type, context) -> OffsetDateTime.parse(json.getAsString()))
            .create();

    private final HttpClient http = HttpClient.newBuilder().connectTimeout(Duration.ofSeconds(5)).build();
    private final String token;
    private final String baseUrl;

    /** Without a token, which only the lists of servers need. */
    public GameTracker() {
        this(null);
    }

    /** @param token created under Settings > API Tokens */
    public GameTracker(String token) {
        this(token, "https://www.gametracker.ro");
    }

    public GameTracker(String token, String baseUrl) {
        this.token = token == null ? "" : token.strip();
        this.baseUrl = baseUrl.replaceAll("/+$", "");
    }

    public List<Game> games() {
        return this.<Data<List<Game>>>get("/games", new TypeToken<Data<List<Game>>>() { }.getType()).data();
    }

    public Server server(long id) {
        return one(Long.toString(id));
    }

    /**
     * A page of servers, best rank first. Needs a token.
     *
     * @param perPage at most 100
     */
    public ServerPage servers(ServerFilter filter, int perPage, int page) {
        StringBuilder path = new StringBuilder("/servers?per_page=" + perPage + "&page=" + page);
        add(path, "game", filter.game());
        add(path, "country", filter.country());
        add(path, "map", filter.map());
        add(path, "online", filter.online());
        return get(path.toString(), ServerPage.class);
    }

    /** Every server that matches. Each 100 servers take a request. Needs a token. */
    public List<Server> allServers(ServerFilter filter) {
        Set<Long> seen = new HashSet<>();
        List<Server> servers = new ArrayList<>();
        for (int number = 1, last = 1; number <= last; number++) {
            ServerPage page = servers(filter, MAX_PER_PAGE, number);
            last = page.lastPage();
            for (Server server : page.servers()) {
                // Ranks move while the pages are read, so a server can show up twice.
                if (seen.add(server.id())) {
                    servers.add(server);
                }
            }
        }
        return servers;
    }

    /**
     * The server at {@code ip:port} or {@code dns:port}, or nothing when it is not on GameTracker. One that moved is found
     * by its old address too.
     */
    public Optional<Server> findServer(String address) {
        return findServer(address, null);
    }

    /** Takes only a server of this game, like {@code cs16}. */
    public Optional<Server> findServer(String address, String game) {
        String wanted = address.strip();
        if (wanted.isEmpty()) {
            return Optional.empty();
        }
        try {
            // The API takes an id here too, which is not an address.
            return Optional.of(one(wanted))
                    .filter(server -> !wanted.equals(Long.toString(server.id())))
                    .filter(server -> game == null || game.equals(server.game().slug()));
        } catch (GameTrackerException exception) {
            if (exception.status() == 404) {
                return Optional.empty();
            }
            throw exception;
        }
    }

    /** The page of a server on GameTracker. */
    public String serverUrl(Server server) {
        return baseUrl + "/server/" + encode(server.urlSlug()).replace("%3A", ":");
    }

    private Server one(String server) {
        String path = "/servers/" + encode(server).replace("%3A", ":");
        return this.<Data<Server>>get(path, new TypeToken<Data<Server>>() { }.getType()).data();
    }

    private static void add(StringBuilder path, String name, Object value) {
        if (value != null) {
            path.append('&').append(name).append('=').append(encode(value.toString()));
        }
    }

    private static String encode(String value) {
        return URLEncoder.encode(value, StandardCharsets.UTF_8).replace("+", "%20");
    }

    private <T> T get(String path, Type type) {
        HttpRequest.Builder request = HttpRequest.newBuilder(URI.create(baseUrl + "/api/v1" + path))
                .timeout(Duration.ofSeconds(10))
                .header("Accept", "application/json")
                .header("User-Agent", "gametracker-api-java");
        if (!token.isEmpty()) {
            request.header("Authorization", "Bearer " + token);
        }
        HttpResponse<String> response;
        try {
            response = http.send(request.build(), HttpResponse.BodyHandlers.ofString());
        } catch (IOException exception) {
            throw new GameTrackerException("GameTracker did not answer.", 0, null, exception);
        } catch (InterruptedException exception) {
            Thread.currentThread().interrupt();
            throw new GameTrackerException("Interrupted while waiting for GameTracker.", 0, null, exception);
        }

        int status = response.statusCode();
        if (status == 429) {
            long seconds = response.headers().firstValue("Retry-After")
                    .filter(value -> value.matches("\\d{1,9}")).map(Long::parseLong).orElse(60L);
            throw new GameTrackerException("Too many requests.", status, Duration.ofSeconds(seconds), null);
        }
        if (status != 200) {
            throw new GameTrackerException(switch (status) {
                case 401 -> "The API token is missing, wrong or revoked.";
                case 404 -> "There is no such server, or it is not public.";
                default -> "GameTracker answered with status " + status + ".";
            }, status, null, null);
        }
        try {
            T answer = GSON.fromJson(response.body(), type);
            if (answer != null) {
                return answer;
            }
        } catch (JsonParseException exception) {
            throw new GameTrackerException("GameTracker sent an answer that could not be read.", status, null, exception);
        }
        throw new GameTrackerException("GameTracker sent an empty answer.", status, null, null);
    }

    private record Data<T>(T data) {
    }
}
