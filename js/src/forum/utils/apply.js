import app from 'flarum/forum/app';
import IndexPage from 'flarum/forum/components/IndexPage';
import { defaults, fromQuery, isHeavy, isOurs, listParams, toQuery } from './filters';
import { askLimiter, limiterOn, showLimit } from './limiter';
import { loadFacets } from './facets';

const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);
let last = 0;

export function writeAddress(keepPage = false) {
  const others = [...new URLSearchParams(window.location.search)]
    .filter(([name]) => !isOurs(name) && (keepPage || name !== 'page'))
    .map((pair) => pair.map(encodeURIComponent).join('='));
  const query = [...others, toQuery(app.homepageFilters)].filter(Boolean).join('&');

  window.history.replaceState(window.history.state, '', window.location.pathname + (query ? '?' + query : '') + window.location.hash);
}

const linkTo = (path) => {
  const query = toQuery(app.homepageFilters);

  return app.forum.attribute('baseUrl') + path + (query ? '?' + query : '');
};

export const listLink = () => window.location.origin + window.location.pathname + window.location.search;
export const feedLink = () => linkTo('/discussions.rss');

export async function applyFilters({ retried = false } = {}) {
  const next = listParams(app.homepageFilters);
  const number = ++last;
  let counts = true;

  if (same(next, app.homepageApplied) && !app.discussions.isEmpty()) return;

  if (limiterOn() && next && isHeavy(next.filter)) {
    const answer = await askLimiter(next.filter);

    if (number !== last) return;

    if (answer.wait) {
      showLimit(answer.wait, () => !retried && app.current.matches(IndexPage) && applyFilters({ retried: true }));

      return;
    }

    counts = !!answer.ok;
  }

  app.homepageApplied = next;
  app.discussions.refreshParams(app.search.state.params(), 1);
  writeAddress();

  if (counts) loadFacets(app.homepageFilters);
}

export function clearFilters() {
  app.homepageFilters = { ...defaults(), sort: app.homepageFilters.sort };
  applyFilters();
}

export function openView(query) {
  app.homepageFilters = fromQuery(query) || defaults();
  applyFilters();
}
