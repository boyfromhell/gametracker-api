"""Client for the GameTracker.ro API, described on https://www.gametracker.ro/api"""

from __future__ import annotations

import json
from dataclasses import dataclass, field
from datetime import datetime
from http.client import HTTPException
from typing import Any, Iterator
from urllib.error import HTTPError
from urllib.parse import quote, urlencode
from urllib.request import Request, urlopen

__all__ = ["Game", "GameTracker", "GameTrackerError", "Server", "ServerPage"]

MAX_PER_PAGE = 100


class GameTrackerError(Exception):
    """Anything that went wrong.

    `status` is the HTTP status, or 0 when there was no answer. `retry_after` has the seconds to wait after too many
    requests.
    """

    def __init__(self, message: str, status: int = 0, retry_after: int | None = None) -> None:
        super().__init__(message)
        self.status = status
        self.retry_after = retry_after


@dataclass(frozen=True)
class Game:
    id: int
    slug: str
    title: str


@dataclass(frozen=True)
class Server:
    id: int
    name: str
    """The hostname, or the address when the server reports none."""
    address: str
    ip: str
    dns: str | None
    port: int
    online: bool
    players: int
    """Without the bots the server declares."""
    bots: int
    max_players: int
    map: str | None
    game: str | None
    """The slug, like `cs16`."""
    game_title: str | None
    country_code: str | None
    country_name: str | None
    rank: int | None
    """The position among the servers of the same game."""
    votes: int
    reputation: float | None
    """From 0 to 100; not in the lists."""
    last_scan_at: datetime | None
    last_online_at: datetime | None
    url: str
    """The page of the server on GameTracker."""
    raw: dict[str, Any] = field(repr=False, compare=False)
    """The answer as it came."""


@dataclass(frozen=True)
class ServerPage:
    servers: list[Server]
    page: int
    last_page: int
    total: int

    def __iter__(self) -> Iterator[Server]:
        return iter(self.servers)

    def __len__(self) -> int:
        return len(self.servers)


class GameTracker:
    """Only the lists of servers need a token, created under Settings > API Tokens."""

    def __init__(self, token: str | None = None, *, base_url: str = "https://www.gametracker.ro", timeout: float = 10) -> None:
        self._token = (token or "").strip()
        self._base_url = base_url.rstrip("/")
        self._timeout = timeout

    def games(self) -> list[Game]:
        return [Game(game["id"], game["slug"], game["title"]) for game in self._get("/games")["data"]]

    def server(self, id: int) -> Server:
        return self._server(self._get(f"/servers/{int(id)}")["data"])

    def servers(
        self,
        *,
        game: str | None = None,
        country: str | None = None,
        map: str | None = None,
        online: bool | None = None,
        per_page: int = 25,
        page: int = 1,
    ) -> ServerPage:
        """A page of servers, best rank first. `per_page` is at most 100. Needs a token."""
        answer = self._get("/servers", {
            "game": game,
            "country": country,
            "map": map,
            "online": None if online is None else str(bool(online)).lower(),
            "per_page": per_page,
            "page": page,
        })
        servers = [self._server(server) for server in answer["data"]]
        return ServerPage(servers, answer["current_page"], answer["last_page"], answer["total"])

    def all_servers(
        self,
        *,
        game: str | None = None,
        country: str | None = None,
        map: str | None = None,
        online: bool | None = None,
    ) -> Iterator[Server]:
        """Every server that matches, page after page, asked for as you loop.

        Each 100 servers take a request. Needs a token.
        """
        seen: set[int] = set()
        number = last = 1
        while number <= last:
            page = self.servers(
                game=game, country=country, map=map, online=online, per_page=MAX_PER_PAGE, page=number
            )
            for server in page:
                # Ranks move while the pages are read, so a server can show up twice.
                if server.id not in seen:
                    seen.add(server.id)
                    yield server
            number, last = number + 1, page.last_page

    def find_server(self, address: str, game: str | None = None) -> Server | None:
        """The server at `ip:port` or `dns:port`, or None when it is not on GameTracker.

        One that moved is found by its old address too. With a game, only a server of that game counts.
        """
        address = address.strip()
        if not address:
            return None
        try:
            data = self._get(f"/servers/{quote(address, safe=':')}")["data"]
        except GameTrackerError as error:
            if error.status == 404:
                return None
            raise
        # The API takes an id here too, which is not an address.
        if str(data["id"]) == address or (game is not None and data["game"]["slug"] != game):
            return None
        return self._server(data)

    def _server(self, data: dict[str, Any]) -> Server:
        return Server(
            id=data["id"],
            name=(data["hostname"] or "").strip() or data["address"],
            address=data["address"],
            ip=data["ip"],
            dns=data["dns"] or None,
            port=data["port"],
            online=data["online"],
            players=data["players"]["current"],
            bots=data["players"]["bots"],
            max_players=data["players"]["max"],
            map=data["map"] or None,
            game=data["game"]["slug"],
            game_title=data["game"]["title"],
            country_code=data["country"]["code"],
            country_name=data["country"]["name"],
            rank=data["ranking"]["rank"],
            votes=data["votes"]["score"],
            reputation=data.get("reputation", {}).get("score"),
            last_scan_at=_date(data["last_scan_on"]),
            last_online_at=_date(data["last_online_on"]),
            url=f"{self._base_url}/server/{quote(data['url_slug'], safe=':')}",
            raw=data,
        )

    def _get(self, path: str, query: dict[str, Any] | None = None) -> dict[str, Any]:
        query = {name: value for name, value in (query or {}).items() if value is not None}
        url = f"{self._base_url}/api/v1{path}" + (f"?{urlencode(query)}" if query else "")
        headers = {"Accept": "application/json", "User-Agent": "gametracker-api-python"}
        if self._token:
            headers["Authorization"] = f"Bearer {self._token}"
        request = Request(url, headers=headers)
        try:
            with urlopen(request, timeout=self._timeout) as response:
                status, body = response.status, response.read()
        except HTTPError as error:
            with error:
                if error.code == 429:
                    wait = error.headers.get("Retry-After", "")
                    raise GameTrackerError("Too many requests.", 429, int(wait) if wait.isdigit() else 60) from None
                reason = {
                    401: "The API token is missing, wrong or revoked.",
                    404: "There is no such server, or it is not public.",
                }.get(error.code, f"GameTracker answered with status {error.code}.")
                raise GameTrackerError(reason, error.code) from None
        except (OSError, HTTPException) as error:
            raise GameTrackerError(f"GameTracker did not answer: {error}") from error
        try:
            answer = json.loads(body)
        except ValueError:
            answer = None
        if not isinstance(answer, dict) or "data" not in answer:
            raise GameTrackerError("GameTracker sent an answer that could not be read.", status)
        return answer


def _date(value: str | None) -> datetime | None:
    return datetime.fromisoformat(value) if value else None
