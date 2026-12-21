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
  assert.equal(await api.findServer('192.0.2.251:27015', 'cs16'), null);
});

test('failures', async () => {
  await assert.rejects(api.server(999), { status: 404 });
  for (const [token, status, retryAfter] of [['bad', 401, null], ['limited', 429, 7], ['broken', 500, null], ['html', 200, null]]) {
    await assert.rejects(new GameTracker(token, { baseUrl }).games(), { name: 'GameTrackerError', status, retryAfter });
  }
  await assert.rejects(new GameTracker('good', { baseUrl: 'http://127.0.0.1:1' }).games(), GameTrackerError);
  assert.throws(() => new GameTracker(' '), TypeError);
});
