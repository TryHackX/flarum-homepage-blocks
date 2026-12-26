import { beforeEach, test } from 'node:test';
import assert from 'node:assert/strict';
import { app, attributes, page, reset } from './support/flarum.mjs';

const { FIELDS, fieldValue, emptyAdvState } = await import('../src/forum/utils/advanced.js');
const { activeFilters, defaults, fromQuery, isHeavy, isOurs, listParams, toQuery, withoutOurs } = await import('../src/forum/utils/filters.js');
const { addSorts, sortView } = await import('../src/forum/utils/sorts.js');
const { pickTag, tagLists, tagsAskedFor } = await import('../src/forum/utils/tagLists.js');
const { hashesIn } = await import('../src/forum/utils/hashes.js');

const field = (id) => FIELDS.find((one) => one.id === id);
const range = (id, from, to, more = {}) => fieldValue(field(id), { ...emptyAdvState(), [id + 'From']: from, [id + 'To']: to, ...more });

beforeEach(() => {
  reset();
  app.addedSorts = {};
  addSorts(app.addedSorts);
});

test('a range says what is wrong with it', () => {
  assert.deepEqual(range('year', '1990', '2000'), { value: '1990..2000' });
  assert.deepEqual(range('year', '1 990', ''), { value: '1990..' });
  assert.deepEqual(range('year', '', ''), {});
  assert.deepEqual(range('year', '2001', '1999'), { problem: 'order' });
  assert.deepEqual(range('year', '1999,5', ''), { problem: 'integer' });
  assert.deepEqual(range('year', 'abc', ''), { problem: 'number' });
  assert.deepEqual(range('imdb', '', '11'), { problem: 'max', limit: 10 });
  assert.deepEqual(range('imdb', '7,5', ''), { value: '7.5..' });
  assert.deepEqual(range('size', '700', '1500', { sizeUnit: 'MB' }), { value: '700MB..1500MB' });
});

test('days begin and end where the reader lives', () => {
  const [from, to] = range('created', '2026-01-05', '2026-01-05').value.split('..').map(Number);

  assert.equal(from * 1000, new Date(2026, 0, 5).getTime());
  assert.equal(to * 1000, new Date(2026, 0, 6).getTime() - 1000);
  assert.deepEqual(range('created', '2026-13-45x', ''), { problem: 'date' });
});

test('nothing chosen asks for nothing', () => {
  assert.equal(listParams(defaults()), null);
  assert.equal(toQuery(defaults()), '');
  assert.deepEqual(activeFilters(defaults()), []);
});

test('a title is trimmed and needs two letters, or one of a script with whole words in a letter', () => {
  assert.deepEqual(listParams({ ...defaults(), title: 'matrix ' }).filter, { title: 'matrix' });
  assert.equal(listParams({ ...defaults(), title: ' a ' }), null);
  assert.deepEqual(listParams({ ...defaults(), title: '愛' }).filter, { title: '愛' });
});

test('today is the start of the day of the reader in a request and a word in an address', () => {
  const state = { ...defaults(), dateInterval: 'today' };

  assert.equal(listParams(state).filter.dateInterval, 'since:' + new Date().setHours(0, 0, 0, 0) / 1000);
  assert.equal(new URLSearchParams(toQuery(state)).get('filter[dateInterval]'), 'today');
});

test('an address gives back every filter it was made from', () => {
  const state = { ...defaults(), title: 'a & b', tags: ['films', 'pl'], sort: 'hb_year_asc', dateInterval: '1w' };

  Object.assign(state.adv, {
    mediaType: 'series',
    sizeFrom: '1.5',
    sizeTo: '20',
    sizeUnit: 'TB',
    yearFrom: '1990',
    createdFrom: '2026-01-05',
    quality: '1080p',
    language: 'pl',
    hasMagnet: '0',
  });

  const back = fromQuery('?q=other&' + toQuery(state));

  assert.deepEqual(listParams(back), listParams(state));
  assert.equal(back.adv.createdFrom, '2026-01-05');
  assert.equal(back.adv.sizeUnit, 'TB');
});

test('an address of someone else changes nothing', () => {
  assert.equal(fromQuery('?q=matrix&page=2'), null);
  assert.equal(fromQuery('?filter[author]=someone'), null);
  assert.equal(fromQuery('?sort=nonsense'), null);
  assert.equal(fromQuery('?sort=latest'), null);
  assert.equal(fromQuery('?filter[quality]=best&sort=az').adv.quality, '');
  assert.deepEqual(withoutOurs({ title: 'x', author: 'y' }), { author: 'y' });
  assert.deepEqual(['sort', 'filter[tag][0]', 'filter[author]', 'page'].map(isOurs), [true, true, false, false]);
});

test('only searches in texts and in counted clicks are heavy', () => {
  assert.equal(isHeavy({ title: 'x' }), true);
  assert.equal(isHeavy({ steamRange: '50..' }), true);
  assert.equal(isHeavy({ sizeRange: '1GB..', tag: ['films'] }), false);
});

test('every label takes off its own filter', () => {
  const state = { ...defaults(), title: 'matrix', tags: ['films', 'gone'] };

  Object.assign(state.adv, { mediaType: 'movie', yearFrom: '1990', yearTo: '1990' });

  const labels = activeFilters(state);

  assert.deepEqual(
    labels.map(({ key }) => key),
    ['title', 'tag-films', 'tag-gone', 'type', 'year']
  );
  labels.forEach(({ remove }) => remove());
  assert.equal(listParams(state), null);
});

test('groups take their tags out of the common lists', () => {
  attributes.tryhackxHomepageTagGroups = [{ key: 'g1', name: 'Language', tags: [10, 11] }];

  assert.deepEqual(
    tagLists().map(({ key, tags }) => [key, tags.map((tag) => tag.slug())]),
    [
      ['category', ['films', 'series']],
      ['g1', ['en', 'pl']],
      ['resolution', ['1080p']],
    ]
  );

  const state = { ...defaults(), tags: ['pl', '1080p'] };

  pickTag(state, tagLists()[1], 'en');
  assert.deepEqual(state.tags, ['1080p', 'en']);
});

test('the tag of an open page replaces a choice from the same list', () => {
  assert.deepEqual(tagsAskedFor(['films', 'pl'], 'series'), ['series', 'pl']);
  assert.deepEqual(tagsAskedFor(['films'], null), ['films']);

  page.tags = 'series';
  assert.deepEqual(
    activeFilters({ ...defaults(), tags: ['films', 'pl'] }).map(({ key }) => key),
    ['tag-pl']
  );
});

test('the bar shows the order of the list and turns it', () => {
  const state = defaults();
  const view = sortView(state);

  assert.deepEqual([view.value, view.ascending], ['latest', false]);
  view.pick('title');
  assert.equal(state.sort, 'az');
  sortView(state).turn();
  assert.equal(state.sort, 'za');
  sortView(state).pick('latest');
  assert.equal(state.sort, null);
});

test('an order added by another extension is listed by its own name', () => {
  app.addedSorts.hot = { label: 'Hot' };

  const state = { ...defaults(), sort: 'hot' };
  const view = sortView(state);

  assert.equal(view.value, 'hot');
  assert.ok(view.options.some(([key, name]) => key === 'hot' && name === 'Hot'));
  assert.equal(view.turn, undefined);
});

test('hashes are found in magnets only', () => {
  const hash = 'A'.repeat(40);

  assert.deepEqual(hashesIn(`magnet:?xt=urn:btih:${hash}&dn=x magnet:?xt=urn:btih:${hash.toLowerCase()} ${'b'.repeat(40)}`), ['a'.repeat(40)]);
  assert.deepEqual(hashesIn(null), []);
});
