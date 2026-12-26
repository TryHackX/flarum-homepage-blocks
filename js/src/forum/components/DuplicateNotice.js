import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import DuplicateList from './DuplicateList';
import { hashesIn } from '../utils/hashes';

const WAIT = 700;

export default class DuplicateNotice extends Component {
  oninit(vnode) {
    super.oninit(vnode);
    this.asked = '';
    this.topics = [];
    this.watch();
  }

  onbeforeupdate(vnode) {
    super.onbeforeupdate(vnode);
    this.watch();
  }

  onremove(vnode) {
    super.onremove(vnode);
    clearTimeout(this.timer);
  }

  watch() {
    const hashes = hashesIn(this.attrs.content);
    const key = hashes.join();

    if (key === this.asked) return;

    this.asked = key;
    clearTimeout(this.timer);

    if (hashes.length) this.timer = setTimeout(() => this.ask(hashes, key), WAIT);
    else this.topics = [];
  }

  ask(hashes, key) {
    app
      .request({
        method: 'POST',
        url: app.forum.attribute('apiUrl') + '/tryhackx/homepage/duplicates',
        body: { hashes, except: this.attrs.except },
        errorHandler: () => {},
      })
      .then(({ data }) => {
        if (key === this.asked) this.topics = data;
        m.redraw();
      })
      .catch(() => {});
  }

  view() {
    return this.topics.length ? <DuplicateList topics={this.topics} text="duplicate_writing" /> : <span hidden />;
  }
}
