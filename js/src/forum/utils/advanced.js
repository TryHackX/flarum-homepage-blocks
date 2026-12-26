import app from 'flarum/forum/app';
import { CHOICES } from './choices';

export const GROUPS = ['release', 'community', 'dates'];

export const FIELDS = [
  { id: 'quality', key: 'quality', kind: 'choice', group: 'release' },
  { id: 'source', key: 'mediaSource', kind: 'choice', group: 'release' },
  { id: 'video', key: 'videoCodec', kind: 'choice', group: 'release' },
  { id: 'language', key: 'mediaLanguage', kind: 'choice', group: 'release' },
  { id: 'size', key: 'sizeRange', kind: 'size', group: 'release' },
  { id: 'year', key: 'yearRange', kind: 'int', group: 'release', placeholderFrom: '1990', placeholderTo: '2025' },
  { id: 'duration', key: 'durationRange', kind: 'int', group: 'release' },
  { id: 'seasons', key: 'seasonsRange', kind: 'int', group: 'release' },
  { id: 'episodes', key: 'episodesRange', kind: 'int', group: 'release' },
  { id: 'imdb', key: 'imdbRange', kind: 'decimal', group: 'release' },
  { id: 'filmweb', key: 'filmwebRange', kind: 'decimal', group: 'release' },
  { id: 'steam', key: 'steamRange', kind: 'decimal', group: 'community' },
  { id: 'rating', key: 'ratingRange', kind: 'decimal', group: 'community' },
  { id: 'rating_count', key: 'ratingCountRange', kind: 'int', group: 'community' },
  { id: 'rated', key: 'ratedRange', kind: 'date', group: 'community' },
  { id: 'views', key: 'viewsRange', kind: 'int', group: 'community' },
  { id: 'replies', key: 'repliesRange', kind: 'int', group: 'community' },
  { id: 'seeders', key: 'seedersRange', kind: 'int', group: 'community', placeholderFrom: '1' },
  { id: 'clicks', key: 'clicksRange', kind: 'int', group: 'community' },
  { id: 'clicks_top', key: 'clicksTopRange', kind: 'int', group: 'community' },
  { id: 'clicked', key: 'clickedRange', kind: 'date', group: 'community' },
  { id: 'magnet', key: 'hasMagnet', kind: 'magnet', group: 'community' },
  { id: 'created', key: 'createdRange', kind: 'date', group: 'dates' },
  { id: 'active', key: 'activeRange', kind: 'date', group: 'dates' },
];

export const TYPE_FIELD = { id: 'type', key: 'mediaType', kind: 'type', group: 'release' };

export const SIZE_UNITS = ['MB', 'GB', 'TB'];

export function advConfig() {
  const cfg = app.forum.attribute('tryhackxHomepageAdv');
  return cfg && typeof cfg === 'object' ? cfg : null;
}

export function isEnabled(id) {
  const cfg = advConfig();
  return !!cfg && Array.isArray(cfg.filters) && cfg.filters.indexOf(id) !== -1;
}

export function typePlacement() {
  if (!isEnabled('type')) return null;
  const p = advConfig().typePlacement;
  return p === 'main' || p === 'panel' ? p : 'button';
}

export function panelFields() {
  const fields = FIELDS.filter((f) => isEnabled(f.id));
  return typePlacement() === 'panel' ? [TYPE_FIELD].concat(fields) : fields;
}

export function sortEnabled(id) {
  const cfg = advConfig();
  return !!cfg && Array.isArray(cfg.sorts) && cfg.sorts.indexOf(id) !== -1;
}

export function emptyAdvState() {
  const state = { mediaType: 'all', sizeUnit: 'GB', hasMagnet: '' };

  FIELDS.forEach(({ id, kind }) => {
    if (kind === 'choice') state[id] = '';
    else if (kind !== 'magnet') state[id + 'From'] = state[id + 'To'] = '';
  });

  return state;
}

const NUMBER = /^\d{1,15}(?:[.,]\d{1,6})?$/;
const DATE = /^(\d{4})-(\d{2})-(\d{2})$/;

const LIMITS = {
  year: 9999,
  seasons: 500,
  episodes: 100000,
  duration: 6000,
  imdb: 10,
  filmweb: 10,
  steam: 100,
  rating: 5,
};

function dayBound(value, end) {
  const [, year, month, day] = DATE.exec(value) || [];
  const time = year ? new Date(+year, +month - 1, +day + (end ? 1 : 0)).getTime() : NaN;

  return time >= 0 ? Math.floor(time / 1000) - (end ? 1 : 0) : null;
}

export function dayOf(seconds) {
  const date = new Date(seconds * 1000);

  return [date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')].join('-');
}

function numeric(raw, field) {
  const text = String(raw || '').replace(/\s/g, '');

  if (!text) return {};
  if (!NUMBER.test(text)) return { problem: 'number' };
  if (field.kind === 'int' && !/^\d+$/.test(text)) return { problem: 'integer' };

  const value = parseFloat(text.replace(',', '.'));

  return value > LIMITS[field.id] ? { problem: 'max', limit: LIMITS[field.id] } : { value, text: text.replace(',', '.') };
}

/**
 * @returns {{value?: string, problem?: string, limit?: number}} value to send, a problem to show, or neither for an empty field
 */
export function fieldValue(field, state) {
  if (field.kind === 'type') return state.mediaType === 'all' ? {} : { value: state.mediaType };
  if (field.kind === 'choice') return state[field.id] ? { value: state[field.id] } : {};
  if (field.kind === 'magnet') return state.hasMagnet === '' ? {} : { value: state.hasMagnet === '1' ? 'yes' : 'no' };

  const raw = [state[field.id + 'From'], state[field.id + 'To']];

  if (field.kind === 'date') {
    const [from, to] = raw.map((day, i) => (day ? dayBound(day, i === 1) : undefined));

    if (from === null || to === null) return { problem: 'date' };
    if (from === undefined && to === undefined) return {};

    return from > to ? { problem: 'order' } : { value: `${from ?? ''}..${to ?? ''}` };
  }

  const [from, to] = raw.map((number) => numeric(number, field));

  if (from.problem || to.problem) return from.problem ? from : to;
  if (from.text === undefined && to.text === undefined) return {};
  if (from.value > to.value) return { problem: 'order' };

  const unit = field.kind === 'size' ? state.sizeUnit : '';
  const side = ({ text }) => (text === undefined ? '' : text + unit);

  return { value: `${side(from)}..${side(to)}` };
}

export function readField(field, value, state) {
  if (field.kind === 'type') state.mediaType = ['movie', 'series'].includes(value) ? value : 'all';
  else if (field.kind === 'choice') state[field.id] = CHOICES[field.id] && !CHOICES[field.id].includes(value) ? '' : value;
  else if (field.kind === 'magnet') state.hasMagnet = { yes: '1', no: '0' }[value] ?? '';
  else {
    const [from = '', to = ''] = value.split('..');

    if (field.kind === 'size') state.sizeUnit = SIZE_UNITS.find((unit) => (to || from).endsWith(unit)) || 'GB';

    const side = (text) => (field.kind === 'date' ? (/^\d+$/.test(text) ? dayOf(+text) : '') : text.replace(/[A-Z]+$/, ''));

    state[field.id + 'From'] = side(from);
    state[field.id + 'To'] = side(to);
  }
}

export function allFields() {
  const fields = FIELDS.filter(({ id }) => isEnabled(id));

  return typePlacement() ? [TYPE_FIELD, ...fields] : fields;
}

export function advFilterParams(state) {
  return Object.fromEntries(
    allFields()
      .map((field) => [field.key, fieldValue(field, state).value])
      .filter(([, value]) => value !== undefined)
  );
}

export function clearField(field, state) {
  const empty = emptyAdvState();

  if (field.kind === 'type') state.mediaType = 'all';
  else if (field.kind === 'choice') state[field.id] = '';
  else if (field.kind === 'magnet') state.hasMagnet = '';
  else ['From', 'To'].forEach((side) => (state[field.id + side] = empty[field.id + side]));
}

export function activePanelCount(state) {
  return panelFields().filter((field) => fieldValue(field, state).value !== undefined).length;
}

export function isPanelOpen() {
  return app.homepageAdvOpen ?? !!(advConfig() && advConfig().openDefault);
}

export function setPanelOpen(open) {
  app.homepageAdvOpen = open;
}
