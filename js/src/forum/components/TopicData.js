import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import Icon from 'flarum/common/components/Icon';
import classList from 'flarum/common/utils/classList';
import { shownValues } from '../utils/topicValues';
import { forumText } from '../../common/trans';

export default class TopicData extends Component {
  view() {
    const { discussion, post } = this.attrs;
    const data = discussion.attribute('homepageData');
    const values = data ? shownValues(data) : [];

    return (
      <div className="HomepageTopicData">
        <Icon name="fas fa-table-list" />
        <div className="HomepageTopicData-values">
          {values.length ? (
            values.map(({ text, manual }) => (
              <span className={classList('HomepageTopicData-value', { 'is-manual': manual })} title={manual ? forumText('data_manual') : undefined}>
                {text}
              </span>
            ))
          ) : (
            <span>{forumText('data_none')}</span>
          )}
          <Button
            className="Button Button--ua-reset HomepageTopicData-value HomepageTopicData-correct"
            icon="fas fa-pen"
            onclick={() => app.modal.show(() => import('./TopicDataModal'), { discussion, onsave: () => (post.freshness = new Date()) })}
          >
            {forumText('data_correct')}
          </Button>
        </div>
      </div>
    );
  }
}
