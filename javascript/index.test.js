import assert from 'node:assert/strict';
import { test } from 'node:test';
import { GameTracker, GameTrackerError } from './index.js';

const baseUrl = process.env.GAMETRACKER_TEST_URL;
const api = new GameTracker('good', { baseUrl });

test('games', async () => assert.equal((await api.games())[0].slug, 'cs16'));

test('filters and pages', async () => {
  const page = await api.servers({ game: 'cs16', country: 'RO', online: false, perPage: 2, page: 2 });
  assert.deepEqual(page.servers.map((server) => server.id), [6, 8]);
  assert.deepEqual([page.page, page.lastPage, page.total], [2, 63, 125]);
});

test('every server once', async () => {
  const ids = new Set();
  for await (const server of api.allServers({ game: 'cs16' })) ids.add(server.id);
  assert.equal(ids.size, 250);
});

test('one server, also when it reports little', async () => {
  assert.equal((await api.server(1)).reputation.score, 88.4);
  const bare = await api.server(3);
  assert.deepEqual([bare.hostname, bare.map, bare.ranking.rank], [null, null, null]);
});

test('finding by address', async () => {
  const server = await api.findServer(' play.example.com:27015', 'cs16');
  assert.equal(server.id, 2);
  assert.equal(server.url, `${baseUrl}/server/Play.Example.com:27015`);
  assert.equal(server.reputation.score, 88.4);
  for (const [address, game] of [['192.0.2.251:27015', 'cs16'], ['192.0.2.2:27015', 'cs2'], ['2'], [' '], ['../games']]) {
    assert.equal(await api.findServer(address, game), null);
  }
});

test('without a token', async () => {
  const open = new GameTracker(undefined, { baseUrl });
  assert.equal((await open.games()).length, 1);
  assert.equal((await open.findServer('192.0.2.1:27015')).id, 1);
  assert.equal((await open.findServer('192.0.2.254:27015')).id, 4);
  await assert.rejects(open.servers(), { status: 401 });
  await assert.rejects(new GameTracker(' ', { baseUrl }).servers(), { status: 401 });
});

test('failures', async () => {
  await assert.rejects(api.server(999), { status: 404 });
  for (const [token, status, retryAfter] of [['bad', 401, null], ['limited', 429, 7], ['broken', 500, null], ['html', 200, null]]) {
    await assert.rejects(new GameTracker(token, { baseUrl }).games(), { name: 'GameTrackerError', status, retryAfter });
  }
  await assert.rejects(new GameTracker('good', { baseUrl: 'http://127.0.0.1:1' }).games(), GameTrackerError);
  await assert.rejects(new GameTracker('bad', { baseUrl }).findServer('192.0.2.1:27015'), { status: 401 });
});
