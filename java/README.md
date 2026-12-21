# GameTracker API for Java

A Java client for the API of [GameTracker.ro](https://www.gametracker.ro): game servers of Counter-Strike 1.6, CS2, Rust, Minecraft, SA-MP and many other games, with their map, players, rank and votes.

It needs Java 17 or newer and Gson, which Minecraft servers such as Paper already have.

Build it and put it in your local Maven repository:

```bash
git clone https://github.com/boyfromhell/gametracker-api.git
cd gametracker-api/java
mvn install -DskipTests
```

```xml
<dependency>
  <groupId>ro.gametracker</groupId>
  <artifactId>gametracker-api</artifactId>
  <version>1.0.0</version>
</dependency>
```

Create a token on [GameTracker.ro](https://www.gametracker.ro) under **Settings > API Tokens** and keep it out of your repository.

```java
import ro.gametracker.api.*;

GameTracker gametracker = new GameTracker(System.getenv("GAMETRACKER_TOKEN"));

ServerPage page = gametracker.servers(ServerFilter.game("cs16").withCountry("RO").withOnline(true), 10, 1);
for (Server server : page.servers()) {
    System.out.printf("%s: %d/%d%n", server.name(), server.players().current(), server.players().max());
}

gametracker.findServer("1.2.3.4:27015", "cs16").ifPresent(server -> System.out.println(server.id()));
Server mine = gametracker.server(4268); // by id, the fast way
System.out.println(gametracker.serverUrl(mine));

try {
    gametracker.games();
} catch (GameTrackerException error) {
    if (error.status() == 429) {
        System.out.println("Wait " + error.retryAfter());
    }
}
```

`allServers` gives every server. Every method waits for the answer, so in a plugin call them from an asynchronous task. `status()` of an error is the HTTP status, or 0 when there was no answer.

The API takes 60 requests per minute from one address and checks a server every 5 or 10 minutes, so keep the answers for at least a minute. Finding a server by its address reads the whole list of the game: do it once and keep the id. The API is described on [gametracker.ro/api](https://www.gametracker.ro/api).

## License

MIT
