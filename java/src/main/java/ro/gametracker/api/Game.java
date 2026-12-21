package ro.gametracker.api;

/** @param slug the short name the filters take, like {@code cs16} */
public record Game(long id, String slug, String title) {
}
