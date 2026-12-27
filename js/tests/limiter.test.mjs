import { beforeEach, test } from 'node:test';
import assert from 'node:assert/strict';
import { app, attributes, reset } from './support/flarum.mjs';

const { askLimiter } = await import('../src/forum/utils/limiter.js');

const answers = (answer) => {
  const asked = [];

  app.request = async ({ errorHandler, ...options }) => {
    asked.push(options);

    if (answer.status === undefined) return answer;

    assert.notEqual(await errorHandler(answer), false, 'the forum shows no alert of its own');
    throw answer;
  };

  return asked;
};

beforeEach(() => {
  reset();
  attributes.apiUrl = '/api';
});

test('the forum itself asks the limiter, with its own token', async () => {
  const asked = answers({ ok: true });

  assert.deepEqual(await askLimiter({ title: 'a & b', tag: ['films'] }), { ok: true });
  assert.deepEqual(asked, [
    { method: 'POST', url: '/api/tryhackx/homepage/points/check', params: { action: 'search', filter: { title: 'a & b', tag: ['films'] } } },
  ]);
});

test('only the limit makes a search wait', async () => {
  answers({ status: 429, response: { error: 'rate_limited', retry_after: 7 } });
  assert.deepEqual(await askLimiter({}), { wait: 7 });

  answers({ status: 429, response: null });
  assert.deepEqual(await askLimiter({}), { wait: 1 });

  for (const status of [0, 400, 500]) {
    answers({ status, response: null });
    assert.deepEqual(await askLimiter({}), {}, 'status ' + status);
  }
});
