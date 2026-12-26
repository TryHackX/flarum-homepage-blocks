import Alert from 'flarum/common/components/Alert';
import { forumText } from '../../common/trans';

const LINGER = 1200;

export default class RateLimitAlert extends Alert {
  oninit(vnode) {
    super.oninit(vnode);
    this.end = Date.now() + this.attrs.seconds * 1000;
    this.timer = setInterval(() => {
      if (Date.now() >= this.end) {
        clearInterval(this.timer);
        setTimeout(this.attrs.onfinish, LINGER);
      }

      m.redraw();
    }, 1000);
  }

  onremove(vnode) {
    super.onremove(vnode);
    clearInterval(this.timer);
  }

  view(vnode) {
    const left = Math.max(0, Math.ceil((this.end - Date.now()) / 1000));

    vnode.children = [left ? forumText('rate_limited', { seconds: left }) : forumText('rate_limited_ready')];

    return super.view(vnode);
  }
}
