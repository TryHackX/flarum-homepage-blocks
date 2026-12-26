import app from 'flarum/admin/app';
import { errorText } from './settings';

const second = () => new Promise((resolve) => setTimeout(resolve, 1000));

export default class Batches {
  constructor({ url, body = () => ({}), counters = [] }) {
    Object.assign(this, { url, body, counters, running: false });
    this.reset();
  }

  reset(from = {}) {
    Object.assign(
      this,
      { cursor: 0, processed: 0, total: null, sums: {}, off: false, done: false, stopping: false, waiting: 0, error: null, options: {} },
      from
    );
  }

  get started() {
    return this.running || this.processed > 0 || !!this.error || this.off || this.done;
  }

  get resumable() {
    return !this.running && !this.done && (this.cursor > 0 || !!this.error || this.off);
  }

  get percent() {
    if (this.done) return 100;

    return this.total ? Math.min(100, Math.round((100 * this.processed) / this.total)) : 0;
  }

  stop() {
    this.stopping = true;
  }

  async start(options = {}) {
    this.reset({ options });

    return this.go();
  }

  /**
   * @returns {Promise<boolean>} whether the job reached the end
   */
  async go() {
    if (this.running) return false;

    Object.assign(this, { running: true, stopping: false, error: null, off: false });

    while (!this.done && !this.stopping && !this.error && !this.off) {
      m.redraw();

      const wait = await this.step();

      if (wait && !this.done) await this.wait(wait);
    }

    this.running = false;
    m.redraw();

    return this.done;
  }

  async step() {
    let answer;

    try {
      answer = await app.request({
        method: 'POST',
        url: app.forum.attribute('apiUrl') + this.url,
        body: { cursor: this.cursor, ...this.body(), ...this.options },
        errorHandler: () => {},
      });
    } catch (e) {
      return this.failed(e);
    }

    if (answer.total_posts !== undefined) this.total = answer.total_posts;

    if (answer.ok === false) {
      this.error = errorText(answer.error || 'network');

      return 0;
    }

    this.cursor = answer.next_cursor;
    this.processed += answer.processed;
    this.done = !!answer.done;
    this.last = answer;
    this.counters.forEach((name) => (this.sums[name] = (this.sums[name] || 0) + (answer[name] || 0)));
    Object.entries(answer.describe || {}).forEach(
      ([name, value]) => name !== 'off' && (this.sums[name + '_topics'] = (this.sums[name + '_topics'] || 0) + value)
    );
    this.off = !!answer.describe?.off && !!this.options.mode;

    return answer.wait || 0;
  }

  failed({ status, response }) {
    if (status === 409) return 3;
    if (status === 503 && response?.reason === 'http_429') return Math.max(1, Number(response.retry_after) || 60);

    const { code, detail } = response?.last_error || {};

    this.error =
      response?.error && response.error !== 'cooldown' ? errorText(response.error) : errorText(code || response?.reason || 'network', detail);

    return 0;
  }

  async wait(seconds) {
    for (this.waiting = Math.ceil(seconds); this.waiting > 0 && !this.stopping; this.waiting--) {
      m.redraw();
      await second();
    }

    this.waiting = 0;
  }
}
