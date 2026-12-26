import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import Dropdown from 'flarum/common/components/Dropdown';
import Separator from 'flarum/common/components/Separator';
import { openView } from '../utils/apply';
import { listParams, toQuery } from '../utils/filters';
import { MOST_VIEWS, saveViews, savedViews } from '../utils/views';
import { forumText } from '../../common/trans';

export default class SavedViews extends Component {
  view() {
    const views = savedViews();
    const now = toQuery(app.homepageFilters);
    const savable = !!listParams(app.homepageFilters) && views.length < MOST_VIEWS;

    return (
      <Dropdown
        className="HomepageViews"
        buttonClassName="Button Button--link HomepageFilters-tool"
        icon="fas fa-bookmark"
        label={forumText('views')}
      >
        {views.map((view) => (
          <div className="HomepageViews-view">
            <Button className="HomepageViews-open" icon={view.query === now ? 'fas fa-check' : 'fas fa-filter'} onclick={() => openView(view.query)}>
              {view.name}
            </Button>
            <Button
              className="HomepageViews-delete"
              icon="fas fa-trash-alt"
              aria-label={forumText('view_delete', { name: view.name })}
              title={forumText('view_delete', { name: view.name })}
              onclick={(e) => {
                e.stopPropagation();
                saveViews(views.filter((one) => one !== view));
              }}
            />
          </div>
        ))}
        {views.length ? <Separator /> : null}
        <Button icon="fas fa-plus" disabled={!savable} onclick={() => app.modal.show(() => import('./SaveViewModal'))}>
          {forumText('view_save')}
        </Button>
        {savable ? null : (
          <div className="HomepageViews-note">{forumText(views.length < MOST_VIEWS ? 'views_none' : 'views_full', { count: MOST_VIEWS })}</div>
        )}
      </Dropdown>
    );
  }
}
