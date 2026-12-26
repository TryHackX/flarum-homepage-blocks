import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import TextField from './TextField';
import { applyFilters } from '../utils/apply';
import { activeFilters } from '../utils/filters';
import { forumText } from '../../common/trans';

export default class PhoneFilters extends Component {
  onremove(vnode) {
    super.onremove(vnode);
    clearTimeout(this.timer);
  }

  view() {
    const others = activeFilters(app.homepageFilters).filter(({ key }) => key !== 'title').length;

    return (
      <div className="HomepageFilters HomepageFilters--phone">
        <TextField
          id="Homepage-phone-title"
          label={forumText('filter_title')}
          placeholder={forumText('filter_title_placeholder')}
          value={app.homepageFilters.title}
          onchange={(value, now) => {
            app.homepageFilters.title = value;
            clearTimeout(this.timer);

            if (now) applyFilters();
            else this.timer = setTimeout(() => applyFilters(), 900);
          }}
        />
        <Button className="Button" icon="fas fa-sliders-h" onclick={() => app.modal.show(() => import('./FiltersModal'))}>
          {others ? forumText('filters_count', { count: others }) : forumText('filters')}
        </Button>
      </div>
    );
  }
}
