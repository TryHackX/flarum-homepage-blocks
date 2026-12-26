import { test } from 'node:test';
import assert from 'node:assert/strict';
import { app } from './support/flarum.mjs';

const { default: Batches } = await import('../src/admin/utils/batches.js');

const answers = (...list) => {
  const asked = [];

  app.request = async ({ body }) => {
    asked.push(body);

    const answer = list.shift();

    if (answer.status) throw answer;

    return answer;
  };

  return asked;
};

const batch = (cursor, more = {}) => ({ next_cursor: cursor, processed: 10, done: false, ...more });

test('goes on from the place the last answer gave', async () => {
  const asked = answers(batch(10, { total_posts: 30, added: 2 }), batch(20, { added: 1 }), batch(30, { done: true }));
  const job = new Batches({ url: '/x', body: () => ({ mode: 'describe' }), counters: ['added'] });

  assert.equal(await job.start({ restore: true }), true);
  assert.deepEqual(
    asked.map(({ cursor }) => cursor),
    [0, 10, 20]
  );
  assert.deepEqual(asked[1], { cursor: 10, mode: 'describe', restore: true });
  assert.deepEqual([job.processed, job.total, job.sums.added, job.percent], [30, 30, 3, 100]);
});

test('an error stops it, and it can go on from the same batch', async () => {
  const asked = answers(
    batch(10),
    { status: 503, response: { error: 'cooldown', reason: 'auth', last_error: { code: 'auth', detail: '403' } } },
    batch(20, { done: true })
  );
  const job = new Batches({ url: '/x' });

  assert.equal(await job.start(), false);
  assert.match(job.error, /tracker_error\.auth.*403/);
  assert.equal(job.resumable, true);
  assert.equal(await job.go(), true);
  assert.deepEqual(
    asked.map(({ cursor }) => cursor),
    [0, 10, 10]
  );
});

test('stopping does not wait for the end of a pause', async () => {
  answers(batch(10, { wait: 60 }), batch(20, { done: true }));

  const job = new Batches({ url: '/x' });
  const started = Date.now();
  const end = job.start();

  setTimeout(() => job.stop(), 20);
  assert.equal(await end, false);
  assert.ok(Date.now() - started < 3000);
  assert.equal(job.resumable, true);
});
