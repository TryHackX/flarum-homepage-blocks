import app from 'flarum/forum/app';
import Button from 'flarum/common/components/Button';
import Modal from 'flarum/common/components/Modal';
import classList from 'flarum/common/utils/classList';
import FilterBar from './FilterBar';
import ListTools from './ListTools';
import { applyFilters } from '../utils/apply';
import { loadFacets, totalFor } from '../utils/facets';
import { activeFilters, copyOf, defaults } from '../utils/filters';
import holdAtTop from '../utils/holdAtTop';
import { forumText } from '../../common/trans';

export default class FiltersModal extends Modal {
  oninit(vnode) {
    super.oninit(vnode);
    this.draft = copyOf(app.homepageFilters);
    this.count();
  }

  oncreate(vnode) {
    super.oncreate(vnode);
    holdAtTop(vnode.dom);
  }

  count() {
    loadFacets(this.draft, { always: true });
  }

  className() {
    return classList('Modal--large HomepageFiltersModal', {
      'HomepageSection--original': app.forum.attribute('tryhackx-homepage-blocks.style') === 'original',
    });
  }

  title() {
    return forumText('filters');
  }

  content() {
    const total = totalFor(this.draft);

    return (
      <div className="Modal-body">
        <FilterBar state={this.draft} inWindow={true} onchange={() => this.count()}>
          <ListTools />
        </FilterBar>
        <div className="HomepageFiltersModal-actions">
          <Button className="Button" disabled={!activeFilters(this.draft).length} onclick={() => this.reset()}>
            {forumText('clear_filters')}
          </Button>
          <Button className="Button Button--primary" onclick={() => this.show()}>
            {total === null ? forumText('show_results') : forumText('show_results_count', { count: total })}
          </Button>
        </div>
      </div>
    );
  }

  reset() {
    this.draft = { ...defaults(), sort: this.draft.sort };
    this.count();
  }

  show() {
    app.homepageFilters = this.draft;
    this.hide();
    applyFilters();
  }
}
