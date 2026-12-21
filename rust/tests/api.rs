//! Run with `../test.sh rust`, which starts the fake API.

use std::time::Duration;

use gametracker_api::{Client, Error, Filter};

fn client(token: &str) -> Client {
    let url = std::env::var("GAMETRACKER_TEST_URL").expect("run ../test.sh rust");
    Client::new(token).unwrap().with_base_url(&url)
}

fn cs16() -> Filter {
    Filter {
        game: Some("cs16".into()),
        ..Filter::default()
    }
}

#[tokio::test]
async fn games() {
    assert_eq!(client("good").games().await.unwrap()[0].slug, "cs16");
}

#[tokio::test]
async fn filters_and_pages() {
    let filter = Filter {
        country: Some("RO".into()),
        online: Some(false),
        per_page: Some(2),
        page: Some(2),
        ..cs16()
    };
    let page = client("good").servers(&filter).await.unwrap();
    assert_eq!(
        page.servers
            .iter()
            .map(|server| server.id)
            .collect::<Vec<_>>(),
        [6, 8]
    );
    assert_eq!((page.page, page.last_page, page.total), (2, 63, 125));
}

#[tokio::test]
async fn every_server_once() {
    assert_eq!(
        client("good").all_servers(&cs16()).await.unwrap().len(),
        250
    );
}

#[tokio::test]
async fn one_server_also_when_it_reports_little() {
    let server = client("good").server(1).await.unwrap();
    assert_eq!(server.reputation.unwrap().score, Some(88.4));
    let bare = client("good").server(3).await.unwrap();
    assert_eq!(
        (bare.name(), bare.map.as_deref(), bare.ranking.rank),
        ("192.0.2.3:27015", None, None)
    );
}

#[tokio::test]
async fn finding_by_address() {
    let client = client("good");
    let server = client
        .find_server(" play.example.com:27015", "cs16")
        .await
        .unwrap()
        .unwrap();
    assert_eq!(server.id, 2);
    assert!(
        client
            .server_url(&server)
            .ends_with("/server/Play.Example.com:27015")
    );
    assert!(
        client
            .find_server("192.0.2.251:27015", "cs16")
            .await
            .unwrap()
            .is_none()
    );
}

#[tokio::test]
async fn failures() {
    assert!(matches!(
        client("good").server(999).await,
        Err(Error::NotFound)
    ));
    assert!(matches!(
        client("bad").games().await,
        Err(Error::Unauthorized)
    ));
    assert!(matches!(
        client("limited").games().await,
        Err(Error::RateLimited { retry_after }) if retry_after == Duration::from_secs(7)
    ));
    assert!(matches!(
        client("broken").games().await,
        Err(Error::Status(500))
    ));
    assert!(matches!(
        client("html").games().await,
        Err(Error::Unreadable(_))
    ));
    let unreachable = client("good").with_base_url("http://127.0.0.1:1");
    assert!(matches!(
        unreachable.games().await,
        Err(Error::Connection(_))
    ));
    assert!(matches!(Client::new(" "), Err(Error::NoToken)));
    assert!(!format!("{:?}", client("secret-token")).contains("secret-token"));
}
