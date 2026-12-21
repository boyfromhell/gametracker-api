package ro.gametracker.api;

import com.google.gson.annotations.SerializedName;
import java.time.OffsetDateTime;

/**
 * A game server. What a server does not report is null.
 *
 * @param address {@code ip:port}, or the guild id of a Discord server
 * @param reputation only when the server was asked for by its id
 */
public record Server(
        long id,
        String hostname,
        String ip,
        String dns,
        int port,
        String address,
        @SerializedName("url_slug") String urlSlug,
        boolean online,
        Players players,
        String map,
        Country country,
        ServerGame game,
        Ranking ranking,
        Votes votes,
        @SerializedName("last_scan_on") OffsetDateTime lastScanOn,
        @SerializedName("last_online_on") OffsetDateTime lastOnlineOn,
        Reputation reputation) {

    /** The hostname, or the address when the server reports none. */
    public String name() {
        return hostname == null || hostname.isBlank() ? address : hostname.strip();
    }

    /** @param current without the bots the server declares */
    public record Players(int current, int bots, int max) {
    }

    public record Country(String code, String name) {
    }

    public record ServerGame(String slug, String title) {
    }

    /** @param rank the position among the servers of the same game */
    public record Ranking(Integer rank) {
    }

    public record Votes(int score, int up, int down) {
    }

    public record Reputation(Double score, Double stability, @SerializedName("redirect_risk") Double redirectRisk) {
    }
}
