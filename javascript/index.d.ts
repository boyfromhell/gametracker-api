export interface Game {
  id: number;
  /** The short name the filters take, like `cs16`. */
  slug: string;
  title: string;
}

export interface Server {
  id: number;
  hostname: string | null;
  ip: string;
  dns: string | null;
  port: number;
  /** `ip:port`, or the guild id of a Discord server. */
  address: string;
  url_slug: string;
  online: boolean;
  /** `current` is without the bots the server declares. */
  players: { current: number; bots: number; max: number };
  map: string | null;
  country: { code: string | null; name: string | null; iso2: string | null };
  game: { slug: string | null; title: string | null };
  /** The position among the servers of the same game. */
  ranking: { rank: number | null };
  votes: { score: number; up: number; down: number };
  /** ISO 8601. */
  last_scan_on: string | null;
  last_online_on: string | null;
  /** Not in the lists. */
  reputation?: {
    score: number | null;
    stability: number | null;
    redirect_risk: number | null;
    fake_players_risk: null;
  };
  /** The page of the server on GameTracker. */
  url: string;
}

export interface Filters {
  /** A slug, like `cs16`. */
  game?: string;
  /** Two letters, like `RO`. */
  country?: string;
  /** The exact name. */
  map?: string;
  online?: boolean;
}

export interface ServerPage {
  servers: Server[];
  page: number;
  lastPage: number;
  total: number;
}

export class GameTrackerError extends Error {
  /** The HTTP status, or 0 when there was no answer. */
  readonly status: number;
  /** Seconds to wait after too many requests. */
  readonly retryAfter: number | null;
}

export class GameTracker {
  /** Only the lists of servers need a token. */
  constructor(token?: string | null, options?: { baseUrl?: string; timeout?: number });
  games(): Promise<Game[]>;
  /** Needs a token. */
  servers(filters?: Filters & { perPage?: number; page?: number }): Promise<ServerPage>;
  /** Needs a token. */
  allServers(filters?: Filters): AsyncGenerator<Server, void, void>;
  server(id: number): Promise<Server>;
  /** Takes `ip:port` or `dns:port`. With a game, only a server of that game counts. */
  findServer(address: string, game?: string): Promise<Server | null>;
}
