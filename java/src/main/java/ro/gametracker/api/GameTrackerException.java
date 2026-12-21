package ro.gametracker.api;

import java.time.Duration;

/** Anything that went wrong with a request. */
public final class GameTrackerException extends RuntimeException {
    private static final long serialVersionUID = 1L;

    private final int status;
    private final Duration retryAfter;

    GameTrackerException(String message, int status, Duration retryAfter, Throwable cause) {
        super(message, cause);
        this.status = status;
        this.retryAfter = retryAfter;
    }

    /** The HTTP status, or 0 when there was no answer. */
    public int status() {
        return status;
    }

    /** How long to wait after too many requests; null otherwise. */
    public Duration retryAfter() {
        return retryAfter;
    }
}
