package ro.gametracker.api;

import static org.junit.jupiter.api.Assertions.assertEquals;
import static org.junit.jupiter.api.Assertions.assertNull;
import static org.junit.jupiter.api.Assertions.assertThrows;
import static org.junit.jupiter.api.Assertions.assertTrue;

import java.time.Duration;
import java.time.Instant;
import java.util.List;
import org.junit.jupiter.api.Test;

/** Run with ../test.sh java, which starts the fake API. */
class GameTrackerTest {
    private static final String URL = System.getenv("GAMETRACKER_TEST_URL");
    private static final ServerFilter CS16 = ServerFilter.game("cs16");

    private final GameTracker api = new GameTracker("good", URL);

    @Test
    void games() {
        assertEquals("cs16", api.games().get(0).slug());
    }

    @Test
    void filtersAndPages() {
        ServerPage page = api.servers(CS16.withCountry("RO").withOnline(false), 2, 2);
        assertEquals(List.of(6L, 8L), page.servers().stream().map(Server::id).toList());
        assertEquals(List.of(2, 63, 125), List.of(page.page(), page.lastPage(), page.total()));
    }

    @Test
    void everyServerOnce() {
        assertEquals(250, api.allServers(CS16).size());
    }

    @Test
    void oneServerAlsoWhenItReportsLittle() {
        Server server = api.server(1);
        assertEquals(88.4, server.reputation().score());
        assertEquals(Instant.parse("2026-03-10T09:30:00Z"), server.lastScanOn().toInstant());
        Server bare = api.server(3);
        assertEquals("192.0.2.3:27015", bare.name());
        assertNull(bare.map());
        assertNull(bare.ranking().rank());
        assertNull(bare.lastScanOn());
    }

    @Test
    void findingByAddress() {
        Server server = api.findServer(" play.example.com:27015", "cs16").orElseThrow();
        assertEquals(2, server.id());
        assertEquals(URL + "/server/Play.Example.com:27015", api.serverUrl(server));
        assertTrue(api.findServer("192.0.2.251:27015", "cs16").isEmpty());
    }

    @Test
    void failures() {
        assertEquals(404, assertThrows(GameTrackerException.class, () -> api.server(999)).status());
        assertEquals(401, failure("bad", URL).status());
        assertEquals(500, failure("broken", URL).status());
        assertEquals(200, failure("html", URL).status());
        assertEquals(0, failure("good", "http://127.0.0.1:1").status());
        assertEquals(429, failure("limited", URL).status());
        assertEquals(Duration.ofSeconds(7), failure("limited", URL).retryAfter());
        assertThrows(IllegalArgumentException.class, () -> new GameTracker(" "));
    }

    private static GameTrackerException failure(String token, String url) {
        return assertThrows(GameTrackerException.class, () -> new GameTracker(token, url).games());
    }
}
