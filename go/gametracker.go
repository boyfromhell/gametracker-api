// Package gametracker is a client for the GameTracker.ro API, described on https://www.gametracker.ro/api
package gametracker

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"iter"
	"net/http"
	"net/url"
	"strconv"
	"strings"
	"time"
)

const maxPerPage = 100

// Client asks the API. Its zero value does not work; use New.
type Client struct {
	// BaseURL is https://www.gametracker.ro unless you change it.
	BaseURL string
	// HTTP has a timeout of 10 seconds unless you change it.
	HTTP  *http.Client
	token string
}

// New takes a token created under Settings > API Tokens. Only the lists of servers need one; leave it empty without.
func New(token string) *Client {
	return &Client{
		BaseURL: "https://www.gametracker.ro",
		HTTP:    &http.Client{Timeout: 10 * time.Second},
		token:   strings.TrimSpace(token),
	}
}

// Error is an answer other than the expected one.
type Error struct {
	Status  int
	Message string
	// RetryAfter is how long to wait after too many requests.
	RetryAfter time.Duration
}

func (e *Error) Error() string { return "gametracker: " + e.Message }

// ErrNotFound is given by FindServer when no server has the address.
var ErrNotFound = errors.New("gametracker: no server has this address")

// Game is a game the site follows. Its Slug is what the filters take.
type Game struct {
	ID    int64  `json:"id"`
	Slug  string `json:"slug"`
	Title string `json:"title"`
}

// Server is a game server. What a server does not report is empty.
type Server struct {
	ID       int64  `json:"id"`
	Hostname string `json:"hostname"`
	IP       string `json:"ip"`
	DNS      string `json:"dns"`
	Port     int    `json:"port"`
	// Address is ip:port, or the guild id of a Discord server.
	Address string `json:"address"`
	URLSlug string `json:"url_slug"`
	Online  bool   `json:"online"`
	Players struct {
		// Current is without the bots the server declares.
		Current int `json:"current"`
		Bots    int `json:"bots"`
		Max     int `json:"max"`
	} `json:"players"`
	Map     string `json:"map"`
	Country struct {
		Code string `json:"code"`
		Name string `json:"name"`
	} `json:"country"`
	Game struct {
		Slug  string `json:"slug"`
		Title string `json:"title"`
	} `json:"game"`
	Ranking struct {
		// Rank is the position among the servers of the same game, or 0 without one.
		Rank int `json:"rank"`
	} `json:"ranking"`
	Votes struct {
		Score int `json:"score"`
		Up    int `json:"up"`
		Down  int `json:"down"`
	} `json:"votes"`
	LastScanOn   *time.Time `json:"last_scan_on"`
	LastOnlineOn *time.Time `json:"last_online_on"`
	// Reputation is not in the lists.
	Reputation *struct {
		Score        *float64 `json:"score"`
		Stability    *float64 `json:"stability"`
		RedirectRisk *float64 `json:"redirect_risk"`
	} `json:"reputation"`
}

// Filter chooses servers. Empty fields are left out.
type Filter struct {
	Game    string // A slug, like cs16.
	Country string // Two letters, like RO.
	Map     string // The exact name.
	Online  *bool
	PerPage int // At most 100; 25 when it is 0.
	Page    int
}

// Page is a part of a list of servers.
type Page struct {
	Servers  []Server `json:"data"`
	Page     int      `json:"current_page"`
	LastPage int      `json:"last_page"`
	Total    int      `json:"total"`
}

// Games gives every game.
func (c *Client) Games(ctx context.Context) ([]Game, error) {
	var answer struct {
		Data []Game `json:"data"`
	}
	err := c.get(ctx, "/games", nil, &answer)
	return answer.Data, err
}

// Server gives one server.
func (c *Client) Server(ctx context.Context, id int64) (*Server, error) {
	return c.server(ctx, strconv.FormatInt(id, 10))
}

func (c *Client) server(ctx context.Context, wanted string) (*Server, error) {
	var answer struct {
		Data Server `json:"data"`
	}
	if err := c.get(ctx, "/servers/"+url.PathEscape(wanted), nil, &answer); err != nil {
		return nil, err
	}
	return &answer.Data, nil
}

// Servers gives a page of servers, best rank first. It needs a token.
func (c *Client) Servers(ctx context.Context, filter Filter) (*Page, error) {
	query := url.Values{}
	for name, value := range map[string]string{"game": filter.Game, "country": filter.Country, "map": filter.Map} {
		if value != "" {
			query.Set(name, value)
		}
	}
	if filter.Online != nil {
		query.Set("online", strconv.FormatBool(*filter.Online))
	}
	if filter.PerPage > 0 {
		query.Set("per_page", strconv.Itoa(filter.PerPage))
	}
	if filter.Page > 0 {
		query.Set("page", strconv.Itoa(filter.Page))
	}
	page := new(Page)
	if err := c.get(ctx, "/servers", query, page); err != nil {
		return nil, err
	}
	return page, nil
}

// AllServers goes through every server that matches, page after page, asked for as you loop. Each 100 servers take a
// request. After an error it stops. It needs a token.
func (c *Client) AllServers(ctx context.Context, filter Filter) iter.Seq2[*Server, error] {
	return func(yield func(*Server, error) bool) {
		seen := map[int64]bool{}
		filter.PerPage = maxPerPage
		for number, last := 1, 1; number <= last; number++ {
			filter.Page = number
			page, err := c.Servers(ctx, filter)
			if err != nil {
				yield(nil, err)
				return
			}
			last = page.LastPage
			for index := range page.Servers {
				server := &page.Servers[index]
				// Ranks move while the pages are read, so a server can show up twice.
				if seen[server.ID] {
					continue
				}
				seen[server.ID] = true
				if !yield(server, nil) {
					return
				}
			}
		}
	}
}

// FindServer gives the server at ip:port or dns:port. One that moved is found by its old address too. With a game, only a
// server of that game counts; leave it empty for any. Without a server the error is ErrNotFound.
func (c *Client) FindServer(ctx context.Context, address, game string) (*Server, error) {
	address = strings.TrimSpace(address)
	if address == "" {
		return nil, ErrNotFound
	}
	server, err := c.server(ctx, address)
	var failure *Error
	if errors.As(err, &failure) && failure.Status == http.StatusNotFound {
		return nil, ErrNotFound
	}
	if err != nil {
		return nil, err
	}
	// The API takes an id here too, which is not an address.
	if strconv.FormatInt(server.ID, 10) == address || game != "" && server.Game.Slug != game {
		return nil, ErrNotFound
	}
	return server, nil
}

// ServerURL is the page of a server on GameTracker.
func (c *Client) ServerURL(server *Server) string {
	return strings.TrimRight(c.BaseURL, "/") + "/server/" + url.PathEscape(server.URLSlug)
}

func (c *Client) get(ctx context.Context, path string, query url.Values, answer any) error {
	address := strings.TrimRight(c.BaseURL, "/") + "/api/v1" + path
	if len(query) > 0 {
		address += "?" + query.Encode()
	}
	request, err := http.NewRequestWithContext(ctx, http.MethodGet, address, nil)
	if err != nil {
		return fmt.Errorf("gametracker: %w", err)
	}
	request.Header.Set("Accept", "application/json")
	if c.token != "" {
		request.Header.Set("Authorization", "Bearer "+c.token)
	}
	request.Header.Set("User-Agent", "gametracker-api-go")
	response, err := c.HTTP.Do(request)
	if err != nil {
		return fmt.Errorf("gametracker: %w", err)
	}
	defer response.Body.Close()

	failure := &Error{Status: response.StatusCode}
	switch response.StatusCode {
	case http.StatusOK:
		body, err := io.ReadAll(response.Body)
		if err != nil {
			return fmt.Errorf("gametracker: %w", err)
		}
		if err := json.Unmarshal(body, answer); err != nil {
			failure.Message = "the answer could not be read: " + err.Error()
			return failure
		}
		return nil
	case http.StatusUnauthorized:
		failure.Message = "the API token is missing, wrong or revoked"
	case http.StatusNotFound:
		failure.Message = "there is no such server, or it is not public"
	case http.StatusTooManyRequests:
		seconds, err := strconv.Atoi(response.Header.Get("Retry-After"))
		if err != nil {
			seconds = 60
		}
		failure.RetryAfter = time.Duration(seconds) * time.Second
		failure.Message = fmt.Sprintf("too many requests, wait %s", failure.RetryAfter)
	default:
		failure.Message = fmt.Sprintf("the API answered with status %d", response.StatusCode)
	}
	return failure
}
