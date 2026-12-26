import app from 'flarum/forum/app';
import Application from 'flarum/common/Application';
import { extend, override } from 'flarum/common/extend';
import IndexPage from 'flarum/forum/components/IndexPage';
import DiscussionListState from 'flarum/forum/states/DiscussionListState';
import GlobalSearchState from 'flarum/forum/states/GlobalSearchState';
import { defaults, fromQuery, listParams, sortFrom, withoutOurs } from './filters';
import { addSorts } from './sorts';
import { applyFilters, writeAddress } from './apply';
import { loadFacets } from './facets';
import { showLimit } from './limiter';
import { loadAllTags, tagsAskedFor } from './tagLists';

export const barOn = () => !!app.forum.attribute('tryhackx-homepage-blocks.section2_enabled');
const onList = () => barOn() && app.current.matches(IndexPage);

function needsOwnList({ filter, tags }) {
  return [filter.dateInterval, filter.ratingInterval].some((value) => value?.startsWith('since:')) || (tags.length && m.route.param('tags'));
}

function enterPage() {
  const query = window.location.search;
  const written = fromQuery(query);

  if (/[?&]filter/.test(query) && written) app.homepageFilters = written;
  else if (sortFrom(query)) app.homepageFilters.sort = sortFrom(query);

  app.homepageApplied = listParams(app.homepageFilters);

  if (app.homepageApplied && needsOwnList(app.homepageApplied)) app.preloadedApiDocument();
}

export default function listState() {
  let plain = false;

  app.homepageFilters = defaults();
  app.homepageApplied = null;

  override(IndexPage.prototype, 'oninit', function (original, vnode) {
    if (!barOn()) return original(vnode);

    const wait = app.data.apiDocument?.meta?.rateLimited;

    enterPage();
    original(vnode);
    writeAddress(true);
    loadAllTags().then(() => onList() && loadFacets(app.homepageFilters, { entering: true }));

    if (wait) showLimit(wait, () => app.current.matches(IndexPage) && app.discussions.refresh());
  });

  override(GlobalSearchState.prototype, 'stickyParams', function (original) {
    const params = original();

    return onList() ? { ...params, sort: app.homepageApplied?.sort || undefined, filter: withoutOurs(params.filter) } : params;
  });

  extend(GlobalSearchState.prototype, 'params', function (params) {
    if (!plain && onList()) params.hb = app.homepageApplied;
  });

  override(GlobalSearchState.prototype, 'clearInitialSearch', function (original) {
    plain = true;

    try {
      return original();
    } finally {
      plain = false;
    }
  });

  override(GlobalSearchState.prototype, 'changeSort', function (original, sort) {
    if (!onList()) return original(sort);

    app.homepageFilters.sort = sort === this.defaultSort() ? null : sort;
    applyFilters();
  });

  extend(DiscussionListState.prototype, 'sortMap', addSorts);

  extend(DiscussionListState.prototype, 'requestParams', function (params) {
    const { hb, tags } = this.params;

    if (!hb) return;

    const asked = tagsAskedFor(hb.tags, tags);

    params.filter = { ...params.filter, ...hb.filter, ...(asked.length ? { tag: asked } : {}) };
  });

  override(Application.prototype, 'requestErrorDefaultHandler', function (original, error, ...rest) {
    if (error?.status === 429 && error.response?.error === 'rate_limited') return showLimit(Number(error.response.retry_after) || 1);

    return original(error, ...rest);
  });
}
