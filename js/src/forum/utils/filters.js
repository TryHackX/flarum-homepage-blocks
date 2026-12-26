import app from 'flarum/forum/app';
import { TYPE_FIELD, FIELDS, advConfig, advFilterParams, allFields, clearField, emptyAdvState, fieldValue, readField } from './advanced';
import { choiceName } from './choices';
import { listKey, pageTag, tagIn, tagLists } from './tagLists';
import { hasRating } from './sorts';
import { forumText, libText } from '../../common/trans';

export const INTERVALS = ['today', '1d', '1w', '2w', '1m', '3m', '6m', '1y'];
const HEAVY = ['title', 'user', 'steamRange', 'clicksRange', 'clicksTopRange', 'clickedRange'];
const OURS = ['title', 'user', 'ratingInterval', 'dateInterval', 'tag', ...[TYPE_FIELD, ...FIELDS].map(({ key }) => key)];
const WIDE_SCRIPT = /[\u3040-\u30ff\u3400-\u9fff\uac00-\ud7af]/;

export function defaults() {
  return { title: '', user: '', ratingInterval: '', dateInterval: '', tags: [], sort: null, adv: emptyAdvState() };
}

export const copyOf = (state) => ({ ...state, tags: [...state.tags], adv: { ...state.adv } });

export const tooShort = (text) => {
  const { length } = text.trim();

  return length > 0 && length < (WIDE_SCRIPT.test(text) ? 1 : 2);
};

const usable = (text) => (text.trim() && !tooShort(text) ? text.trim() : undefined);
const localMidnight = () => Math.floor(new Date().setHours(0, 0, 0, 0) / 1000);

/**
 * @param {boolean} forAddress "today" stays a word in an address; the server gets the start of the reader's day
 */
export function filterParams(state, forAddress = false) {
  const interval = (value) => (value === 'today' && !forAddress ? 'since:' + localMidnight() : value || undefined);
  const params = {
    title: usable(state.title),
    user: usable(state.user),
    ratingInterval: hasRating() ? interval(state.ratingInterval) : undefined,
    dateInterval: interval(state.dateInterval),
    ...(advConfig() ? advFilterParams(state.adv) : {}),
  };

  return Object.fromEntries(Object.entries(params).filter(([, value]) => value !== undefined));
}

/**
 * @returns {{filter: object, tags: Array<string>, sort: string|null}|null} what the list is asked for, null when nothing is set
 */
export function listParams(state) {
  const filter = filterParams(state);
  const tags = [...state.tags].sort();

  return Object.keys(filter).length || tags.length || state.sort ? { filter, tags, sort: state.sort } : null;
}

export const isHeavy = (filter) => HEAVY.some((key) => filter[key] !== undefined);

export function toQuery(state) {
  const filter = { ...filterParams(state, true), ...(state.tags.length ? { tag: state.tags } : {}) };

  return m.buildQueryString({ ...(Object.keys(filter).length ? { filter } : {}), ...(state.sort ? { sort: state.sort } : {}) });
}

/**
 * @returns {object|null} the filters written in an address, null when it has none of ours
 */
export function fromQuery(query) {
  const found = {};

  for (const [name, value] of new URLSearchParams(query)) {
    const [, key] = /^filter\[(\w+)\](?:\[\d*\])?$/.exec(name) || [];

    if (OURS.includes(key)) found[key] = key === 'tag' ? [...(found.tag || []), value] : value;
  }

  const sort = sortFrom(query);

  if (!Object.keys(found).length && !sort) return null;

  const state = defaults();

  state.title = found.title || '';
  state.user = found.user || '';
  ['ratingInterval', 'dateInterval'].forEach((key) => (state[key] = INTERVALS.includes(found[key]) ? found[key] : ''));
  state.tags = [...new Set(found.tag || [])];
  allFields().forEach((field) => found[field.key] && readField(field, found[field.key], state.adv));
  state.sort = sort;

  return state;
}

export function sortFrom(query) {
  const sort = new URLSearchParams(query).get('sort');

  return sort && sort in app.discussions.sortMap() && sort !== app.search.state.defaultSort() ? sort : null;
}

export const isOurs = (name) => name === 'sort' || OURS.some((key) => name === `filter[${key}]` || name.startsWith(`filter[${key}][`));
export const withoutOurs = (filter) => Object.fromEntries(Object.entries(filter || {}).filter(([key]) => !OURS.includes(key)));

export const intervalName = (value) => forumText('interval_' + value);

/**
 * @returns {Array<{key: string, text: string, remove: () => void}>} one entry for every filter that works now
 */
export function activeFilters(state) {
  const active = [];
  const add = (key, text, remove) => active.push({ key, text, remove });
  const named = (label, value) => forumText('chip', { label, value });
  const fixed = pageTag() && listKey(pageTag());
  const lists = tagLists();

  if (usable(state.title)) add('title', named(forumText('filter_title'), state.title.trim()), () => (state.title = ''));
  if (usable(state.user)) add('user', named(forumText('filter_user'), state.user.trim()), () => (state.user = ''));

  state.tags.forEach((slug) => {
    const list = lists.find((one) => tagIn(one, [slug]));

    if (!list || list.key !== fixed) {
      add('tag-' + slug, list ? tagIn(list, [slug]).name() : slug, () => (state.tags = state.tags.filter((one) => one !== slug)));
    }
  });

  if (state.ratingInterval && hasRating()) {
    add('rated-in', named(forumText('filter_rating_interval'), intervalName(state.ratingInterval)), () => (state.ratingInterval = ''));
  }

  if (state.dateInterval)
    add('added-in', named(forumText('filter_date_interval'), intervalName(state.dateInterval)), () => (state.dateInterval = ''));

  if (advConfig()) {
    allFields().forEach((field) => {
      const { value } = fieldValue(field, state.adv);

      if (value !== undefined) add(field.id, chipText(field, state.adv, value), () => clearField(field, state.adv));
    });
  }

  return active;
}

function chipText(field, state, value) {
  if (field.kind === 'type') return forumText('adv_type_' + value);
  if (field.kind === 'choice') return choiceName(field.id, value);
  if (field.kind === 'magnet') return forumText(value === 'yes' ? 'adv_magnet_yes' : 'adv_magnet_no');

  const show = (text) => (text && field.kind === 'date' ? dayjs(text).format('ll') : text);
  const [from, to] = [show(state[field.id + 'From']), show(state[field.id + 'To'])];
  const range = from && to ? (from === to ? from : `${from} – ${to}`) : forumText(from ? 'chip_from' : 'chip_to', { value: from || to });

  return forumText('chip', { label: libText('field_' + field.id), value: field.kind === 'size' ? `${range} ${state.sizeUnit}` : range });
}
