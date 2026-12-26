import Component from 'flarum/common/Component';
import Icon from 'flarum/common/components/Icon';
import classList from 'flarum/common/utils/classList';
import { forumText } from '../../common/trans';

const ICONS = { ok: 'fas fa-check-circle', pending: 'fas fa-hourglass-half', unknown: 'fas fa-question-circle' };

export default class PostTracker extends Component {
  view() {
    const { hashes } = this.attrs;
    const states = [...new Set(hashes.map(({ state }) => state))];

    return (
      <div className="HomepagePostTracker">
        <span className="HomepagePostTracker-name">{forumText('tracker')}</span>
        {states.map((state) => {
          const count = hashes.filter((one) => one.state === state).length;

          return (
            <span className={classList('HomepagePostTracker-state', `is-${state}`)}>
              <Icon name={ICONS[state] || 'fas fa-times-circle'} />
              {forumText('tracker_' + state) + (hashes.length > 1 ? ` (${count})` : '')}
            </span>
          );
        })}
        {hashes
          .filter(({ note }) => note)
          .map(({ hash, note }) => (
            <div className="HomepagePostTracker-note">{hashes.length > 1 ? `${hash.slice(0, 8)}…: ${note}` : note}</div>
          ))}
      </div>
    );
  }
}
