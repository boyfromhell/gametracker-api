package ro.gametracker.api;

/**
 * Chooses servers. What is null is left out.
 *
 * @param game a slug, like {@code cs16}
 * @param country two letters, like {@code RO}
 * @param map the exact name
 */
public record ServerFilter(String game, String country, String map, Boolean online) {
    public static final ServerFilter ALL = new ServerFilter(null, null, null, null);

    public static ServerFilter game(String slug) {
        return ALL.withGame(slug);
    }

    public ServerFilter withGame(String slug) {
        return new ServerFilter(slug, country, map, online);
    }

    public ServerFilter withCountry(String code) {
        return new ServerFilter(game, code, map, online);
    }

    public ServerFilter withMap(String name) {
        return new ServerFilter(game, country, name, online);
    }

    public ServerFilter withOnline(boolean isOnline) {
        return new ServerFilter(game, country, map, isOnline);
    }
}
