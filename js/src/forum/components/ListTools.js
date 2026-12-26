import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import Tooltip from 'flarum/common/components/Tooltip';
import Icon from 'flarum/common/components/Icon';
import SavedViews from './SavedViews';
import copyText from '../../common/copyText';
import { feedLink, listLink } from '../utils/apply';
import { listParams } from '../utils/filters';
import { forumText } from '../../common/trans';

export default class ListTools extends Component {
  view() {
    return [
      app.session.user && app.forum.attribute('tryhackx-homepage-blocks.saved_views') ? <SavedViews /> : null,
      listParams(app.homepageFilters) ? (
        <Button className="Button Button--link HomepageFilters-tool" icon="fas fa-link" onclick={() => this.copy()}>
          {forumText('copy_link')}
        </Button>
      ) : null,
      app.forum.attribute('tryhackx-homepage-blocks.feed_enabled') ? (
        <Tooltip text={forumText('feed')}>
          <a
            className="Button Button--link Button--icon HomepageFilters-tool"
            href={feedLink()}
            target="_blank"
            rel="noopener"
            aria-label={forumText('feed')}
          >
            <Icon name="fas fa-rss" className="Button-icon" />
          </a>
        </Tooltip>
      ) : null,
    ];
  }

  copy() {
    copyText(listLink()).then(
      () => app.alerts.show({ type: 'success' }, forumText('link_copied')),
      () => app.alerts.show({ type: 'error' }, forumText('copy_failed'))
    );
  }
}
