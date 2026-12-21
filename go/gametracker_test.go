package gametracker

import (
	"context"
	"errors"
	"os"
	"testing"
	"time"
)

func client(t *testing.T, token string) *Client {
	t.Helper()
	address := os.Getenv("GAMETRACKER_TEST_URL")
	if address == "" {
		t.Skip("run ../test.sh go")
	}
	c := New(token)
	c.BaseURL = address
	return c
}

func TestGames(t *testing.T) {
	games, err := client(t, "good").Games(context.Background())
	if err != nil || len(games) != 1 || games[0].Slug != "cs16" {
		t.Fatal(games, err)
	}
}

func TestFiltersAndPages(t *testing.T) {
	online := false
	page, err := client(t, "good").Servers(context.Background(), Filter{Game: "cs16", Country: "RO", Online: &online, PerPage: 2, Page: 2})
	if err != nil {
		t.Fatal(err)
	}
	if len(page.Servers) != 2 || page.Servers[0].ID != 6 || page.Page != 2 || page.LastPage != 63 || page.Total != 125 {
		t.Fatalf("%+v", page)
	}
}

func TestEveryServerOnce(t *testing.T) {
	ids := map[int64]bool{}
	for server, err := range client(t, "good").AllServers(context.Background(), Filter{Game: "cs16"}) {
		if err != nil {
			t.Fatal(err)
		}
		ids[server.ID] = true
	}
	if len(ids) != 250 {
		t.Fatal(len(ids))
	}
}

func TestOneServerAlsoWhenItReportsLittle(t *testing.T) {
	c := client(t, "good")
	server, err := c.Server(context.Background(), 1)
	if err != nil {
		t.Fatal(err)
	}
	if *server.Reputation.Score != 88.4 || server.LastScanOn.UTC().Format(time.RFC3339) != "2026-03-10T09:30:00Z" {
		t.Fatalf("%+v", server)
	}
	bare, err := c.Server(context.Background(), 3)
	if err != nil || bare.Hostname != "" || bare.Ranking.Rank != 0 || bare.LastScanOn != nil {
		t.Fatalf("%+v %v", bare, err)
	}
}

func TestFindingByAddress(t *testing.T) {
	c := client(t, "good")
	server, err := c.FindServer(context.Background(), " play.example.com:27015", "cs16")
	if err != nil || server.ID != 2 || c.ServerURL(server) != c.BaseURL+"/server/Play.Example.com:27015" {
		t.Fatalf("%+v %v", server, err)
	}
	if *server.Reputation.Score != 88.4 {
		t.Fatalf("%+v", server)
	}
	for _, wanted := range [][2]string{{"192.0.2.251:27015", "cs16"}, {"192.0.2.2:27015", "cs2"}, {"2", ""}, {" ", ""}, {"../games", ""}} {
		if _, err := c.FindServer(context.Background(), wanted[0], wanted[1]); !errors.Is(err, ErrNotFound) {
			t.Fatal(wanted, err)
		}
	}
}

func TestWithoutAToken(t *testing.T) {
	c := client(t, " ")
	if games, err := c.Games(context.Background()); err != nil || len(games) != 1 {
		t.Fatal(games, err)
	}
	for address, id := range map[string]int64{"192.0.2.1:27015": 1, "192.0.2.254:27015": 4} {
		if server, err := c.FindServer(context.Background(), address, ""); err != nil || server.ID != id {
			t.Fatal(server, err)
		}
	}
	var failure *Error
	if _, err := c.Servers(context.Background(), Filter{}); !errors.As(err, &failure) || failure.Status != 401 {
		t.Fatal(err)
	}
}

func TestFailures(t *testing.T) {
	_, err := client(t, "good").Server(context.Background(), 999)
	var failure *Error
	if !errors.As(err, &failure) || failure.Status != 404 {
		t.Fatal(err)
	}
	for _, want := range []Error{{Status: 401, Message: "bad"}, {Status: 429, Message: "limited", RetryAfter: 7 * time.Second}, {Status: 500, Message: "broken"}, {Status: 200, Message: "html"}} {
		_, err := client(t, want.Message).Games(context.Background())
		if !errors.As(err, &failure) || failure.Status != want.Status || failure.RetryAfter != want.RetryAfter {
			t.Fatal(want.Message, err)
		}
	}
	unreachable := client(t, "good")
	unreachable.BaseURL = "http://127.0.0.1:1"
	if _, err := unreachable.Games(context.Background()); err == nil || errors.As(err, &failure) && failure.Status == 0 {
		t.Fatal(err)
	}
	if _, err := client(t, "bad").FindServer(context.Background(), "192.0.2.1:27015", ""); !errors.As(err, &failure) || failure.Status != 401 {
		t.Fatal(err)
	}
}
