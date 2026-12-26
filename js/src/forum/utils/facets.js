import app from 'flarum/forum/app';
import { filterParams, isHeavy } from './filters';
import { listKey, pageTag, tagIn, tagLists, tagsAskedFor } from './tagLists';

const FRESH = 60000;
let asked = 0;

export const facets = { data: null, key: null, at: 0, loading: false };

export const countsShown = () => !!app.forum.attribute('tryhackx-homepage-blocks.show_tag_count');
const usedOnly = () => !!app.forum.attribute('tryhackx-homepage-blocks.show_only_used_tags');

function countable() {
  const { sort, tags, hb, filter, ...rest } = app.search.state.params();

  return !Object.values(rest).some(Boolean) && !Object.keys(filter || {}).length && (!tags || !!listKey(tags));
}

function query(state) {
  const slugs = tagsAskedFor(state.tags, pageTag());
  const picked = tagLists().map((list) => [list.key, tagIn(list, slugs)?.slug()]);

  return { filter: filterParams(state), ...Object.fromEntries(picked.filter(([, slug]) => slug)) };
}

export const totalFor = (state) => (facets.data && facets.key === JSON.stringify(query(state)) ? facets.data.total : null);

/**
 * @param {boolean} entering only the page was opened: a count that is still fresh, or a heavy search, is not asked for again
 */
export function loadFacets(state, { entering = false, always = false } = {}) {
  if (!always && !countsShown() && !usedOnly()) return;

  const number = ++asked;

  if (!countable()) {
    Object.assign(facets, { data: null, key: null, loading: false });

    return;
  }

  const params = query(state);
  const key = JSON.stringify(params);

  if (entering && ((facets.key === key && Date.now() - facets.at < FRESH) || isHeavy(params.filter))) return;

  facets.loading = true;
  app
    .request({ method: 'GET', url: app.forum.attribute('apiUrl') + '/tryhackx/homepage/facets', params, errorHandler: () => {} })
    .then((data) => {
      if (number === asked) Object.assign(facets, { data, key, at: Date.now() });
    })
    .catch(() => {})
    .finally(() => {
      if (number !== asked) return;

      facets.loading = false;
      m.redraw();
    });
}

/**
 * @returns {Array<[string, string]>} options of a list, with counts when they are turned on
 */
export function withCounts(options, facet, selected) {
  const count = (value) => (value === '' ? facet?.total : facet?.counts[value] || 0);

  return options
    .filter(([value]) => !value || !facet || !usedOnly() || value === selected || count(value))
    .map(([value, text]) => [value, countsShown() && facet ? `${text} (${count(value)})` : text]);
}
