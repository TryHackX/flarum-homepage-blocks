import Component from 'flarum/common/Component';
import Icon from 'flarum/common/components/Icon';
import { activeFilters } from '../utils/filters';
import { applyFilters, clearFilters } from '../utils/apply';
import { totalFor } from '../utils/facets';
import { forumText } from '../../common/trans';

export default class FilterChips extends Component {
  view() {
    const { state } = this.attrs;
    const active = activeFilters(state);
    const total = totalFor(state);

    if (!active.length) return null;

    return (
      <div className="HomepageChips">
        <ul className="HomepageChips-list" aria-label={forumText('chips')}>
          {active.map(({ key, text, remove }) => (
            <li key={key}>
              <button
                type="button"
                className="HomepageChips-chip"
                title={forumText('chip_remove', { text })}
                aria-label={forumText('chip_remove', { text })}
                onclick={() => {
                  remove();
                  applyFilters();
                }}
              >
                <span>{text}</span>
                <Icon name="fas fa-times" />
              </button>
            </li>
          ))}
        </ul>
        {total === null ? null : (
          <span className="HomepageChips-total" aria-live="polite">
            {forumText('found', { count: total })}
          </span>
        )}
        <button type="button" className="HomepageChips-clear" onclick={clearFilters}>
          {forumText('clear_filters')}
        </button>
      </div>
    );
  }
}
