//! Client for the [GameTracker.ro](https://www.gametracker.ro) API, described on <https://www.gametracker.ro/api>.
//!
//! ```no_run
//! # async fn example() -> Result<(), gametracker_api::Error> {
//! use gametracker_api::{Client, Filter};
//!
//! let gametracker = Client::new("YOUR_TOKEN")?;
//! let page = gametracker.servers(&Filter { game: Some("cs16".into()), online: Some(true), ..Filter::default() }).await?;
//! for server in page.servers {
//!     println!("{}: {}/{}", server.name(), server.players.current, server.players.max);
//! }
//! # Ok(())
//! # }
//! ```

use std::collections::HashSet;
use std::fmt;
use std::time::Duration;

use reqwest::StatusCode;
use reqwest::header::{ACCEPT, RETRY_AFTER};
use serde::de::DeserializeOwned;
use serde::{Deserialize, Serialize};

const MAX_PER_PAGE: u32 = 100;

#[derive(Debug, thiserror::Error)]
#[non_exhaustive]
pub enum Error {
    #[error(
        "the lists of servers need a GameTracker API token, create one under Settings > API Tokens"
    )]
    NoToken,
    #[error("the API token is missing, wrong or revoked")]
    Unauthorized,
    #[error("there is no such server, or it is not public")]
    NotFound,
    #[error("too many requests, wait {} seconds", .retry_after.as_secs())]
    RateLimited { retry_after: Duration },
    #[error("GameTracker answered with status {0}")]
    Status(u16),
    #[error("GameTracker sent an answer that could not be read: {0}")]
    Unreadable(#[from] serde_json::Error),
    #[error("GameTracker did not answer: {0}")]
    Connection(#[from] reqwest::Error),
}

/// Cheap to clone; the copies share their connections.
#[derive(Clone)]
pub struct Client {
    http: reqwest::Client,
    token: String,
    base_url: String,
}

// Without the token, which has no place in a log.
impl fmt::Debug for Client {
    fn fmt(&self, formatter: &mut fmt::Formatter<'_>) -> fmt::Result {
        formatter
            .debug_struct("Client")
            .field("base_url", &self.base_url)
            .finish_non_exhaustive()
    }
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct Game {
    pub id: i64,
    /// The short name the filters take, like `cs16`.
    pub slug: String,
    pub title: String,
}

#[derive(Debug, Clone, PartialEq, Serialize, Deserialize)]
pub struct Server {
    pub id: i64,
    pub hostname: Option<String>,
    pub ip: String,
    pub dns: Option<String>,
    pub port: i64,
    /// `ip:port`, or the guild id of a Discord server.
    pub address: String,
    pub url_slug: String,
    pub online: bool,
    pub players: Players,
    pub map: Option<String>,
    pub country: Country,
    pub game: ServerGame,
    pub ranking: Ranking,
    pub votes: Votes,
    /// ISO 8601, like the next one.
    pub last_scan_on: Option<String>,
    pub last_online_on: Option<String>,
    /// Not in the lists.
    pub reputation: Option<Reputation>,
}

impl Server {
    /// The hostname, or the address when the server reports none.
    pub fn name(&self) -> &str {
        self.hostname
            .as_deref()
            .map(str::trim)
            .filter(|name| !name.is_empty())
            .unwrap_or(&self.address)
    }
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct Players {
    /// Without the bots the server declares.
    pub current: i64,
    pub bots: i64,
    pub max: i64,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct Country {
    pub code: Option<String>,
    pub name: Option<String>,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct ServerGame {
    pub slug: Option<String>,
    pub title: Option<String>,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct Ranking {
    /// The position among the servers of the same game.
    pub rank: Option<i64>,
}

#[derive(Debug, Clone, PartialEq, Eq, Serialize, Deserialize)]
pub struct Votes {
    pub score: i64,
    pub up: i64,
    pub down: i64,
}

#[derive(Debug, Clone, PartialEq, Serialize, Deserialize)]
pub struct Reputation {
    pub score: Option<f64>,
    pub stability: Option<f64>,
    pub redirect_risk: Option<f64>,
}

/// What is `None` is left out.
#[derive(Debug, Clone, Default, Serialize)]
pub struct Filter {
    /// A slug, like `cs16`.
    pub game: Option<String>,
    /// Two letters, like `RO`.
    pub country: Option<String>,
    /// The exact name.
    pub map: Option<String>,
    pub online: Option<bool>,
    /// At most 100; 25 without it.
    pub per_page: Option<u32>,
    pub page: Option<u32>,
}

#[derive(Debug, Clone, Deserialize)]
pub struct Page {
    #[serde(rename = "data")]
    pub servers: Vec<Server>,
    #[serde(rename = "current_page")]
    pub page: u32,
    pub last_page: u32,
    pub total: u64,
}

#[derive(Deserialize)]
struct Data<T> {
    data: T,
}

impl Client {
    /// Takes a token created under Settings > API Tokens. Only the lists of servers need one; leave it empty without.
    pub fn new(token: impl AsRef<str>) -> Result<Self, Error> {
        let http = reqwest::Client::builder()
            .timeout(Duration::from_secs(10))
            .user_agent("gametracker-api-rust")
            .build()?;
        Ok(Self {
            http,
            token: token.as_ref().trim().to_owned(),
            base_url: "https://www.gametracker.ro".to_owned(),
        })
    }

    /// Asks another address, like a fake API in tests.
    #[must_use]
    pub fn with_base_url(mut self, base_url: &str) -> Self {
        self.base_url = base_url.trim_end_matches('/').to_owned();
        self
    }

    pub async fn games(&self) -> Result<Vec<Game>, Error> {
        Ok(self
            .get::<Data<_>>("/games", &Filter::default())
            .await?
            .data)
    }

    pub async fn server(&self, id: i64) -> Result<Server, Error> {
        Ok(self
            .get::<Data<_>>(&format!("/servers/{id}"), &Filter::default())
            .await?
            .data)
    }

    /// A page of servers, best rank first. Needs a token.
    pub async fn servers(&self, filter: &Filter) -> Result<Page, Error> {
        if self.token.is_empty() {
            return Err(Error::NoToken);
        }
        self.get("/servers", filter).await
    }

    /// Every server that matches. Each 100 servers take a request. Needs a token.
    pub async fn all_servers(&self, filter: &Filter) -> Result<Vec<Server>, Error> {
        let mut filter = Filter {
            per_page: Some(MAX_PER_PAGE),
            ..filter.clone()
        };
        let mut servers = Vec::new();
        // Ranks move while the pages are read, so a server can show up twice.
        let mut seen = HashSet::new();
        for number in 1.. {
            filter.page = Some(number);
            let page = self.servers(&filter).await?;
            servers.extend(
                page.servers
                    .into_iter()
                    .filter(|server| seen.insert(server.id)),
            );
            if number >= page.last_page {
                break;
            }
        }
        Ok(servers)
    }

    /// The server at `ip:port` or `dns:port`. One that moved is found by its old address too. With a `game`, only a server
    /// of that game counts; leave it empty for any.
    pub async fn find_server(&self, address: &str, game: &str) -> Result<Option<Server>, Error> {
        let address = address.trim();
        if address.is_empty() {
            return Ok(None);
        }
        let path = format!("/servers/{}", escape(address));
        match self.get::<Data<Server>>(&path, &Filter::default()).await {
            // The API takes an id here too, which is not an address.
            Ok(Data { data }) => Ok((data.id.to_string() != address
                && (game.is_empty() || data.game.slug.as_deref() == Some(game)))
            .then_some(data)),
            Err(Error::NotFound) => Ok(None),
            Err(error) => Err(error),
        }
    }

    /// The page of a server on GameTracker.
    pub fn server_url(&self, server: &Server) -> String {
        format!("{}/server/{}", self.base_url, escape(&server.url_slug))
    }

    async fn get<T: DeserializeOwned>(&self, path: &str, filter: &Filter) -> Result<T, Error> {
        let mut request = self
            .http
            .get(format!("{}/api/v1{path}", self.base_url))
            .query(filter)
            .header(ACCEPT, "application/json");
        if !self.token.is_empty() {
            request = request.bearer_auth(&self.token);
        }
        let response = request.send().await?;
        match response.status() {
            StatusCode::OK => Ok(serde_json::from_slice(&response.bytes().await?)?),
            StatusCode::UNAUTHORIZED => Err(Error::Unauthorized),
            StatusCode::NOT_FOUND => Err(Error::NotFound),
            StatusCode::TOO_MANY_REQUESTS => {
                let seconds = response
                    .headers()
                    .get(RETRY_AFTER)
                    .and_then(|value| value.to_str().ok()?.parse().ok());
                Err(Error::RateLimited {
                    retry_after: Duration::from_secs(seconds.unwrap_or(60)),
                })
            }
            status => Err(Error::Status(status.as_u16())),
        }
    }
}

fn escape(text: &str) -> String {
    let mut escaped = String::new();
    for byte in text.bytes() {
        if byte.is_ascii_alphanumeric() || b"-._~:".contains(&byte) {
            escaped.push(byte as char);
        } else {
            escaped.push_str(&format!("%{byte:02X}"));
        }
    }
    escaped
}
