# GameTracker API for Go

A Go client for the API of [GameTracker.ro](https://www.gametracker.ro): game servers of Counter-Strike 1.6, CS2, Rust, Minecraft, SA-MP and many other games, with their map, players, rank and votes.

It needs Go 1.23 or newer and only the standard library.

```bash
go get github.com/boyfromhell/gametracker-api/go
```

The games and single servers need no account. For the lists of servers, create a token on [GameTracker.ro](https://www.gametracker.ro) under **Settings > API Tokens** and keep it out of your repository.

```go
client := gametracker.New("") // no token

server, err := client.FindServer(ctx, "1.2.3.4:27015", "") // or its DNS name; ErrNotFound when it is not on GameTracker
```

The lists:

```go
package main

import (
	"context"
	"errors"
	"fmt"
	"log"
	"os"

	gametracker "github.com/boyfromhell/gametracker-api/go"
)

func main() {
	ctx := context.Background()
	client := gametracker.New(os.Getenv("GAMETRACKER_TOKEN"))

	online := true
	page, err := client.Servers(ctx, gametracker.Filter{Game: "cs16", Country: "RO", Online: &online, PerPage: 10})
	var failure *gametracker.Error
	if errors.As(err, &failure) && failure.Status == 429 {
		log.Fatalf("wait %s", failure.RetryAfter)
	} else if err != nil {
		log.Fatal(err)
	}
	for _, server := range page.Servers {
		fmt.Printf("%s: %d/%d on %s\n", server.Hostname, server.Players.Current, server.Players.Max, server.Map)
	}
}
```

`AllServers` loops over every server, `Server` gives one by its id and `ServerURL` its page on GameTracker.

The API takes 60 requests per minute from one address and checks a server every 5 or 10 minutes, so keep the answers for at least a minute. The API is described on [gametracker.ro/api](https://www.gametracker.ro/api).

## License

MIT
