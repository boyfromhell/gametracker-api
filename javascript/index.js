const MAX_PER_PAGE = 100;

/** Anything that went wrong. `status` is the HTTP status, or 0 when there was no answer. */
export class GameTrackerError extends Error {
  /** @param {string} message @param {number} status @param {number | null} retryAfter */
  constructor(message, status = 0, retryAfter = null, options = undefined) {
    super(message, options);
    this.name = 'GameTrackerError';
    this.status = status;
    /** Seconds to wait after too many requests. */
    this.retryAfter = retryAfter;
  }
}

/** The GameTracker.ro API, described on https://www.gametracker.ro/api */
export class GameTracker {
  #token;
  #baseUrl;
  #timeout;

  /** Only the lists of servers need a token, created under Settings > API Tokens. */
  constructor(token, { baseUrl = 'https://www.gametracker.ro', timeout = 10_000 } = {}) {
    this.#token = token?.trim();
    this.#baseUrl = baseUrl.replace(/\/+$/, '');
    this.#timeout = timeout;
  }

  async games() {
    return (await this.#get('/games')).data;
  }

  /** A page of servers, best rank first. Needs a token. */
  async servers({ game, country, map, online, perPage, page } = {}) {
    const answer = await this.#get('/servers', { game, country, map, online, per_page: perPage, page });
    return {
      servers: answer.data.map((server) => this.#withUrl(server)),
      page: answer.current_page,
      lastPage: answer.last_page,
      total: answer.total,
    };
  }

  /** Every server that matches, page after page, asked for as you loop. Each 100 servers take a request. Needs a token. */
  async *allServers(filters = {}) {
    const seen = new Set();
    for (let page = 1, lastPage = 1; page <= lastPage; page++) {
      const answer = await this.servers({ ...filters, perPage: MAX_PER_PAGE, page });
      lastPage = answer.lastPage;
      for (const server of answer.servers) {
        // Ranks move while the pages are read, so a server can show up twice.
        if (!seen.has(server.id)) {
          seen.add(server.id);
          yield server;
        }
      }
    }
  }

  async server(id) {
    return this.#withUrl((await this.#get(`/servers/${Number(id)}`)).data);
  }

  /**
   * The server at `ip:port` or `dns:port`, or null when it is not on GameTracker. One that moved is found by its old
   * address too. With a game, only a server of that game counts.
   */
  async findServer(address, game) {
    const wanted = address.trim();
    if (!wanted) {
      return null;
    }
    try {
      const { data } = await this.#get(`/servers/${encodeURIComponent(wanted).replaceAll('%3A', ':')}`);
      // The API takes an id here too, which is not an address.
      return String(data.id) === wanted || (game && data.game.slug !== game) ? null : this.#withUrl(data);
    } catch (error) {
      if (error.status === 404) {
        return null;
      }
      throw error;
    }
  }

  #withUrl(server) {
    const slug = encodeURIComponent(server.url_slug).replaceAll('%3A', ':');
    return { ...server, url: `${this.#baseUrl}/server/${slug}` };
  }

  async #get(path, query = {}) {
    const url = new URL(`${this.#baseUrl}/api/v1${path}`);
    for (const [name, value] of Object.entries(query)) {
      if (value !== undefined && value !== null) {
        url.searchParams.set(name, String(value));
      }
    }
    const headers = { Accept: 'application/json' };
    if (this.#token) {
      headers.Authorization = `Bearer ${this.#token}`;
    }
    let response;
    let body;
    try {
      response = await fetch(url, {
        headers,
        signal: AbortSignal.timeout(this.#timeout),
      });
      body = await response.text();
    } catch (cause) {
      throw new GameTrackerError('GameTracker did not answer.', 0, null, { cause });
    }
    if (response.status === 429) {
      throw new GameTrackerError('Too many requests.', 429, Number(response.headers.get('Retry-After')) || 60);
    }
    if (response.status !== 200) {
      const reasons = {
        401: 'The API token is missing, wrong or revoked.',
        404: 'There is no such server, or it is not public.',
      };
      throw new GameTrackerError(
        reasons[response.status] ?? `GameTracker answered with status ${response.status}.`,
        response.status,
      );
    }
    try {
      const answer = JSON.parse(body);
      if (answer?.data) {
        return answer;
      }
    } catch {
      // Told below.
    }
    throw new GameTrackerError('GameTracker sent an answer that could not be read.', response.status);
  }
}
