import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import isExtensionEnabled from 'flarum/admin/utils/isExtensionEnabled';
import classList from 'flarum/common/utils/classList';
import { libText } from '../../common/trans';
import { PREFIX, isOn, t } from '../utils/settings';

const RATING = 'tryhackx-topic-rating';
const MAGNET = 'tryhackx-magnet-link';
const GROUPS = {
  release: ['type', 'quality', 'source', 'video', 'language', 'size', 'year', 'duration', 'seasons', 'episodes', 'imdb', 'filmweb'],
  community: ['steam', 'rating', 'rating_count', 'rated', 'views', 'replies', 'magnet', 'seeders', 'clicks', 'clicks_top', 'clicked'],
  dates: ['created', 'active'],
};
const NEEDS = {
  steam: RATING,
  rating: RATING,
  rating_count: RATING,
  rated: RATING,
  views: 'fof-discussion-views',
  clicks: MAGNET,
  clicks_top: MAGNET,
  clicked: MAGNET,
  magnet: MAGNET,
  seeders: MAGNET,
};

export const FROM_INDEX = [...GROUPS.release.map((id) => 'adv_f_' + id), 'adv_sort_size', 'adv_sort_year'];

export default class FilterSwitches extends Component {
  view() {
    const { page } = this.attrs;

    return (
      <div className="HomepageBlocks-filters" inert={!isOn(page, 'adv_enabled')}>
        {Object.entries(GROUPS).map(([group, ids]) => (
          <fieldset className="HomepageBlocks-filterGroup">
            <legend>{libText('group_' + group)}</legend>
            <div className="HomepageBlocks-filterGrid">{ids.map((id) => this.filter(id))}</div>
          </fieldset>
        ))}
      </div>
    );
  }

  filter(id) {
    const { page } = this.attrs;
    const needs = NEEDS[id];
    const missing = needs && !isExtensionEnabled(needs);

    return (
      <label className={classList('HomepageBlocks-filter', { 'is-missing': missing })}>
        <input
          type="checkbox"
          disabled={missing}
          checked={!missing && isOn(page, 'adv_f_' + id)}
          onchange={(e) => page.setting(PREFIX + 'adv_f_' + id)(e.target.checked ? '1' : '0')}
        />
        <span>
          <strong>{id === 'type' ? libText('type') : libText('field_' + id)}</strong>
          <small>
            {missing ? t('filters.needs', { extension: app.data.extensions[needs]?.extra['flarum-extension'].title || needs }) : t('filters.' + id)}
          </small>
        </span>
      </label>
    );
  }
}
