import os
import unittest

from gametracker_api import GameTracker, GameTrackerError

URL = os.environ["GAMETRACKER_TEST_URL"]


class GameTrackerTest(unittest.TestCase):
    api = GameTracker("good", base_url=URL)

    def test_games(self):
        self.assertEqual("cs16", self.api.games()[0].slug)

    def test_filters_and_pages(self):
        page = self.api.servers(game="cs16", country="RO", online=False, per_page=2, page=2)
        self.assertEqual([6, 8], [server.id for server in page])
        self.assertEqual((2, 63, 125), (page.page, page.last_page, page.total))

    def test_every_server_once(self):
        self.assertEqual(250, len({server.id for server in self.api.all_servers(game="cs16")}))

    def test_one_server_also_when_it_reports_little(self):
        server = self.api.server(1)
        self.assertEqual(("Server 1", 12, 32, 88.4), (server.name, server.players, server.max_players, server.reputation))
        self.assertEqual("2026-03-10T11:30:00+02:00", server.last_scan_at.isoformat())
        bare = self.api.server(3)
        self.assertEqual(("192.0.2.3:27015", None, None, None), (bare.name, bare.map, bare.rank, bare.last_scan_at))

    def test_finding_by_address(self):
        server = self.api.find_server(" play.example.com:27015", "cs16")
        self.assertEqual((2, f"{URL}/server/Play.Example.com:27015"), (server.id, server.url))
        self.assertEqual(88.4, server.reputation)
        for wanted in [("192.0.2.251:27015", "cs16"), ("192.0.2.2:27015", "cs2"), ("2",), (" ",), ("../games",)]:
            with self.subTest(wanted):
                self.assertIsNone(self.api.find_server(*wanted))

    def test_without_a_token(self):
        api = GameTracker(base_url=URL)
        self.assertEqual(1, len(api.games()))
        self.assertEqual(1, api.find_server("192.0.2.1:27015").id)
        self.assertEqual(4, api.find_server("192.0.2.254:27015").id)
        for token in (None, " "):
            with self.assertRaises(GameTrackerError) as caught:
                GameTracker(token, base_url=URL).servers()
            self.assertEqual(401, caught.exception.status)

    def test_failures(self):
        with self.assertRaises(GameTrackerError) as caught:
            self.api.server(999)
        self.assertEqual(404, caught.exception.status)
        for token, status, wait in [("bad", 401, None), ("limited", 429, 7), ("broken", 500, None), ("html", 200, None)]:
            with self.subTest(token), self.assertRaises(GameTrackerError) as caught:
                GameTracker(token, base_url=URL).games()
            self.assertEqual((status, wait), (caught.exception.status, caught.exception.retry_after))
        with self.assertRaises(GameTrackerError) as caught:
            GameTracker("good", base_url="http://127.0.0.1:1").games()
        self.assertEqual(0, caught.exception.status)
        with self.assertRaises(GameTrackerError) as caught:
            GameTracker("bad", base_url=URL).find_server("192.0.2.1:27015")
        self.assertEqual(401, caught.exception.status)


if __name__ == "__main__":
    unittest.main()
