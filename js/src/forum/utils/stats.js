import app from 'flarum/forum/app';

const setting = (name) => app.forum.attribute('tryhackx-homepage-blocks.' + name);
const LONGEST_PAUSE = 300000;
const FIRST_ANSWER_WAIT = 3000;

export const sources = {
  forum: { on: () => setting('stats_enabled'), query: '', data: null, state: 'new' },
  tracker: {
    on: () => setting('external_stats_enabled'),
    query: '?source=external',
    data: null,
    state: 'new',
    failures: 0,
    asked: 0,
    waitingSince: null,
  },
};

export const hasStats = () => Object.values(sources).some(({ on }) => on());

export const refreshEvery = () =>
  Math.max(1, Number(setting('external_stats_refresh')) || 30, Number(setting('external_stats_cache_ttl')) || 0) * 1000;

function giveUpAfter() {
  return Math.max(15000, ((Number(setting('external_stats_max_time')) || 30) + 20) * 1000);
}

/**
 * @returns {Promise<number|null>} milliseconds to the next question, null when there is nothing more to ask for
 */
export async function ask(source) {
  source.asked = Date.now();

  try {
    const answer = await app.request({
      method: 'GET',
      url: app.forum.attribute('apiUrl') + '/tryhackx/homepage/stats' + source.query,
      errorHandler: () => {},
    });
    const data = source.query ? answer.external : answer.data;

    if (!data && answer.external_pending) {
      source.waitingSince ??= Date.now();

      if (Date.now() - source.waitingSince < giveUpAfter()) return FIRST_ANSWER_WAIT;

      throw new Error('no answer');
    }

    Object.assign(source, { data: data || null, state: data ? 'ready' : 'none', failures: 0, waitingSince: null });

    return data ? refreshEvery() : null;
  } catch {
    source.failures = (source.failures || 0) + 1;
    source.waitingSince = null;
    if (!source.data) source.state = 'error';

    return Math.min(LONGEST_PAUSE, refreshEvery() * 2 ** source.failures);
  } finally {
    m.redraw();
  }
}
