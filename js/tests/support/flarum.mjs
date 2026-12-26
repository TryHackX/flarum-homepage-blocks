import { registerHooks } from 'node:module';

globalThis.flarumStubs = {};

registerHooks({
  resolve(specifier, context, next) {
    if (specifier.startsWith('flarum/')) return { url: 'stub:' + specifier, shortCircuit: true };

    return next(/^\.\.?\//.test(specifier) && !/\.m?js$/.test(specifier) ? specifier + '.js' : specifier, context);
  },
  load(url, context, next) {
    if (!url.startsWith('stub:')) return next(url, context);

    return { format: 'module', shortCircuit: true, source: `export default globalThis.flarumStubs[${JSON.stringify(url.slice(5))}] ?? class {};` };
  },
});

const pairs = (value, name) =>
  value !== null && typeof value === 'object'
    ? Object.entries(value).flatMap(([key, one]) => pairs(one, name ? `${name}[${key}]` : key))
    : value === undefined
      ? []
      : [encodeURIComponent(name) + '=' + encodeURIComponent(value)];

export const page = { tags: undefined };

globalThis.m = { buildQueryString: (object) => pairs(object).join('&'), redraw() {}, route: { param: (name) => page[name] } };
globalThis.dayjs = (text) => ({ format: () => text });

const tag = (id, slug, position = null) => ({
  id: () => String(id),
  slug: () => slug,
  name: () => slug.toUpperCase(),
  position: () => position,
  isChild: () => false,
});
const SORTS = ['latest', 'top', 'newest', 'oldest', 'az', 'za'];

export const attributes = {};

export const app = {
  forum: { attribute: (name) => attributes[name] },
  store: { all: () => [tag(1, 'films', 0), tag(2, 'series', 1), tag(10, 'pl'), tag(11, 'en'), tag(12, '1080p')] },
  translator: {
    trans: (key, params) => key.split('.').slice(2).join('.') + (params && Object.keys(params).length ? JSON.stringify(params) : ''),
    getLocale: () => 'en',
  },
  current: { matches: () => true },
  search: { state: { defaultSort: () => 'latest', params: () => ({}) } },
  discussions: { sortMap: () => ({ ...Object.fromEntries(SORTS.map((name) => [name, name])), ...app.addedSorts }) },
  addedSorts: {},
  request: async () => ({}),
};

flarumStubs['flarum/forum/app'] = flarumStubs['flarum/common/app'] = flarumStubs['flarum/admin/app'] = app;

export function reset() {
  Object.keys(attributes).forEach((name) => delete attributes[name]);
  page.tags = undefined;
  attributes.tryhackxHomepageAdv = {
    filters: ['type', 'size', 'year', 'imdb', 'created', 'quality', 'language', 'magnet'],
    sorts: ['size', 'year'],
    typePlacement: 'button',
    languages: ['pl', 'en'],
  };
}

reset();
