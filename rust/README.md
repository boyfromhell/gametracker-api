# GameTracker API for Rust

A Rust client for the API of [GameTracker.ro](https://www.gametracker.ro): game servers of Counter-Strike 1.6, CS2, Rust, Minecraft, SA-MP and many other games, with their map, players, rank and votes.

```bash
cargo add gametracker-api --git https://github.com/boyfromhell/gametracker-api
cargo add tokio --features macros,rt-multi-thread
```

Create a token on [GameTracker.ro](https://www.gametracker.ro) under **Settings > API Tokens** and keep it out of your repository.

```rust
use gametracker_api::{Client, Error, Filter};

#[tokio::main]
async fn main() -> Result<(), Error> {
    let gametracker = Client::new(std::env::var("GAMETRACKER_TOKEN").unwrap_or_default())?;

    let filter = Filter { game: Some("cs16".into()), country: Some("RO".into()), online: Some(true), ..Filter::default() };
    match gametracker.servers(&filter).await {
        Ok(page) => {
            for server in page.servers {
                println!("{}: {}/{}", server.name(), server.players.current, server.players.max);
            }
        }
        Err(Error::RateLimited { retry_after }) => println!("Wait {} seconds", retry_after.as_secs()),
        Err(error) => return Err(error),
    }
    Ok(())
}
```

`all_servers` gives every server, `server` one by its id, `find_server` one by its address, and `server_url` its page on GameTracker.

The API takes 60 requests per minute from one address and checks a server every 5 or 10 minutes, so keep the answers for at least a minute. Finding a server by its address reads the whole list of the game: do it once and keep the id. The API is described on [gametracker.ro/api](https://www.gametracker.ro/api).

## License

MIT
