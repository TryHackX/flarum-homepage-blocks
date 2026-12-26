import app from 'flarum/forum/app';
import { isEnabled, sortEnabled } from './advanced';
import { forumText } from '../../common/trans';

export const hasRating = () => app.forum.attribute('tryhackxHomepageHasRating') !== undefined;
const hasViews = () => app.forum.attribute('tryhackxHomepageHasViews') !== undefined;
const hasMagnets = () => app.forum.attribute('magnetClickTracking') !== undefined;

const SORTS = [
  { id: 'latest', desc: 'latest', asc: 'latest_asc' },
  { id: 'created', desc: 'newest', asc: 'oldest' },
  { id: 'title', desc: 'za', asc: 'az', first: 'asc' },
  { id: 'replies', desc: 'top', asc: 'hb_replies_asc' },
  { id: 'views', desc: 'most_viewed', asc: 'least_viewed', when: hasViews },
  { id: 'steamdb', desc: 'steamdb', asc: 'steamdb_asc', when: hasRating },
  { id: 'avg_rating', desc: 'most_rated', asc: 'least_rated', when: hasRating },
  { id: 'rating_count', desc: 'most_rating_count', asc: 'least_rating_count', when: hasRating },
  { id: 'recently_rated', desc: 'recently_rated', asc: 'oldest_rated', when: hasRating },
  { id: 'seeders', desc: 'most_magnet_seeders', asc: 'least_magnet_seeders', when: () => isEnabled('seeders') },
  { id: 'magnet_sum', desc: 'most_magnet_clicks', asc: 'least_magnet_clicks', when: hasMagnets },
  { id: 'magnet_max', desc: 'most_magnet_clicks_single', asc: 'least_magnet_clicks_single', when: hasMagnets },
  { id: 'recently_clicked', desc: 'recently_magnet_clicked', asc: 'oldest_magnet_clicked', when: hasMagnets },
  { id: 'size', desc: 'hb_size_desc', asc: 'hb_size_asc', when: () => sortEnabled('size') },
  { id: 'year', desc: 'hb_year_desc', asc: 'hb_year_asc', when: () => sortEnabled('year') },
];

const API = {
  latest_asc: 'lastPostedAt',
  hb_replies_asc: 'commentCount',
  most_rated: '-rating_average',
  least_rated: 'rating_average',
  most_rating_count: '-rating_count',
  least_rating_count: 'rating_count',
  recently_rated: '-last_rated_at',
  oldest_rated: 'last_rated_at',
  steamdb: '-steamRating',
  steamdb_asc: 'steamRating',
  most_magnet_seeders: '-magnetSeeders',
  least_magnet_seeders: 'magnetSeeders',
  most_magnet_clicks: '-magnetClicksTotal',
  least_magnet_clicks: 'magnetClicksTotal',
  most_magnet_clicks_single: '-magnetClicksMax',
  least_magnet_clicks_single: 'magnetClicksMax',
  recently_magnet_clicked: '-magnetLastClicked',
  oldest_magnet_clicked: 'magnetLastClicked',
  hb_size_desc: '-hbSize',
  hb_size_asc: 'hbSize',
  hb_year_desc: '-hbYear',
  hb_year_asc: 'hbYear',
};

const sorts = () => SORTS.filter(({ when }) => !when || when());

export function addSorts(map) {
  sorts().forEach(({ desc, asc }) =>
    [desc, asc].filter((key) => API[key] && !map[key]).forEach((key) => (map[key] = { sort: API[key], label: forumText('index_sort.' + key) }))
  );
}

const chosen = (key) => (key === app.search.state.defaultSort() ? null : key);

export function sortView(state) {
  const key = state.sort || app.search.state.defaultSort();
  const pairs = sorts();
  const pair = pairs.find(({ desc, asc }) => [desc, asc].includes(key));
  const others = Object.entries(app.discussions.sortMap()).filter(([name]) => !pairs.some(({ desc, asc }) => [desc, asc].includes(name)));

  return {
    value: pair ? pair.id : key,
    ascending: !!pair && pair.asc === key,
    options: [
      ...pairs.map(({ id }) => [id, forumText('sort_' + id)]),
      ...others.map(([name, sort]) => [
        name,
        typeof sort === 'string' ? app.translator.trans(`core.forum.index_sort.${name}_button`, {}, true) : sort.label,
      ]),
    ],
    pick: (value) => {
      const next = pairs.find(({ id }) => id === value);

      state.sort = chosen(next ? next[next.first || 'desc'] : value);
    },
    turn: pair && (() => (state.sort = chosen(pair.asc === key ? pair.desc : pair.asc))),
  };
}
