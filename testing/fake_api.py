"""Stands in for the GameTracker API while the tests of every language run.

python3 testing/fake_api.py 8900

Tokens: "good" works, "limited" gets 429, "broken" gets 500, "html" gets a page that is not JSON, others get 401.
Without a token the games and one server are open, the lists get 401.
Servers 1 to 250 play cs16, the odd ones are online. Server 2 has a DNS name, server 3 reports almost nothing.
Server 4 moved here from 192.0.2.254:27015.
"""

import json
import sys
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import parse_qs, unquote, urlparse


def server(number, details=False):
    address = f"192.0.2.{number}:27015"
    bare = number == 3
    data = {
        "id": number,
        "hostname": None if bare else f"Server {number}",
        "ip": f"192.0.2.{number}",
        "dns": "Play.Example.com" if number == 2 else None,
        "port": 27015,
        "address": address,
        "url_slug": "Play.Example.com:27015" if number == 2 else address,
        "online": number % 2 == 1,
        "players": {"current": 12, "bots": 3, "max": 32},
        "map": None if bare else "de_dust2",
        "country": {"code": None, "name": None, "iso2": None} if bare else {"code": "RO", "name": "Romania", "iso2": "RO"},
        "game": {"slug": "cs16", "title": "Counter-Strike 1.6"},
        "ranking": {"rank": None if bare else number},
        "votes": {"score": 120, "up": 150, "down": 30},
        "last_scan_on": None if bare else "2026-03-10T11:30:00+02:00",
        "last_online_on": None,
    }
    if details:
        data["reputation"] = {"score": 88.4, "stability": 91, "redirect_risk": 4.1, "fake_players_risk": None}
    return data


def find(wanted):
    """The number of the server with this id or address."""
    wanted = wanted.lower()
    if wanted == "192.0.2.254:27015":
        return 4
    for number in range(1, 251):
        one = server(number)
        if wanted in (str(number), one["address"], one["url_slug"].lower()):
            return number
    return None


class Handler(BaseHTTPRequestHandler):
    def do_GET(self):
        url = urlparse(self.path)
        query = {name: values[0] for name, values in parse_qs(url.query).items()}
        sent = self.headers.get("Authorization")
        token = (sent or "").removeprefix("Bearer ")
        path = url.path.removeprefix("/api/v1")
        allowed = token == "good" if sent is not None else path != "/servers"
        number = find(unquote(path.removeprefix("/servers/"))) if path.startswith("/servers/") else None
        if token == "limited":
            self.answer(429, {"message": "Too Many Attempts."}, {"Retry-After": "7"})
        elif token == "broken":
            self.answer(500, {"message": "Server Error"})
        elif token == "html":
            self.answer(200, "<html>")
        elif not allowed or self.headers.get("Accept") != "application/json":
            self.answer(401, {"message": "Unauthenticated."})
        elif path == "/games":
            self.answer(200, {"data": [{"id": 1, "slug": "cs16", "title": "Counter-Strike 1.6"}]})
        elif path == "/servers":
            found = [server(number) for number in range(1, 251) if query.get("game", "cs16") == "cs16"]
            if "online" in query:
                found = [one for one in found if one["online"] == (query["online"] == "true")]
            if "country" in query:
                found = [one for one in found if one["country"]["code"] == query["country"]]
            if "map" in query:
                found = [one for one in found if one["map"] == query["map"]]
            size, page = int(query.get("per_page", 25)), int(query.get("page", 1))
            self.answer(200, {
                "current_page": page,
                "data": found[(page - 1) * size:page * size],
                "last_page": max(1, -(-len(found) // size)),
                "per_page": size,
                "total": len(found),
            })
        elif number:
            self.answer(200, {"data": server(number, details=True)})
        else:
            self.answer(404, {"message": "Not Found"})

    def answer(self, status, data, headers=None):
        body = (data if isinstance(data, str) else json.dumps(data)).encode()
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body)))
        for name, value in (headers or {}).items():
            self.send_header(name, value)
        self.end_headers()
        self.wfile.write(body)

    def log_message(self, *arguments):
        pass


ThreadingHTTPServer(("127.0.0.1", int(sys.argv[1])), Handler).serve_forever()
