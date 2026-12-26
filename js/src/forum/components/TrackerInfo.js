import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import copyText from '../../common/copyText';
import { forumText } from '../../common/trans';

const setting = (name) => app.forum.attribute('tryhackx-homepage-blocks.' + name);
const addresses = () => (setting('tracker_urls') || '').split('\n').flatMap((url) => url.trim() || []);

export const hasTrackerInfo = () => !!setting('tracker_message') || addresses().length > 0;

export default class TrackerInfo extends Component {
  view() {
    const urls = addresses();
    const message = setting('tracker_message');
    const details = setting('tracker_sub_message');

    return (
      <div className="TrackerInfo">
        {message ? <strong className="TrackerInfo-message">{message}</strong> : null}
        {details ? <div className="TrackerInfo-subMessage">{details}</div> : null}
        {urls.length ? (
          <ul className="TrackerInfo-urls">
            {urls.map((url) => (
              <li className="TrackerInfo-url">{url}</li>
            ))}
          </ul>
        ) : null}
        {urls.length ? (
          <Button className="Button TrackerInfo-copyBtn" icon={this.done ? 'fas fa-check' : 'fas fa-copy'} onclick={() => this.copy(urls.join('\n'))}>
            {forumText(this.done ? 'copied' : 'copy')}
          </Button>
        ) : null}
      </div>
    );
  }

  copy(text) {
    copyText(text).then(
      () => this.show(),
      () => app.alerts.show({ type: 'error' }, forumText('copy_failed'))
    );
  }

  show() {
    this.done = true;
    m.redraw();
    setTimeout(() => {
      this.done = false;
      m.redraw();
    }, 2000);
  }
}
