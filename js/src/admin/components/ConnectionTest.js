import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import { typed } from './SecretField';
import { PREFIX, amount, errorText, t } from '../utils/settings';
import { loadSync } from '../utils/sync';

export default class ConnectionTest extends Component {
  view() {
    return (
      <div className="Form-group">
        <div className="HomepageBlocks-actions">
          <Button className="Button" icon="fas fa-plug" loading={this.busy} onclick={() => this.test()}>
            {t('test.button')}
          </Button>
        </div>
        {this.error ? <div className="HomepageBlocks-err">{t('test.failed', { error: this.error })}</div> : null}
        {this.result ? this.answer(this.result) : null}
        <div className="helpText">{t('test.help')}</div>
      </div>
    );
  }

  answer({ mode, whitelist_count: count, elapsed_ms: ms, skew_seconds: skew, describe, images, image_domains: domains }) {
    return (
      <ul className="HomepageBlocks-list" role="status">
        <li className="HomepageBlocks-ok">{t('test.connected', { count: count === null ? '?' : amount(count), ms })}</li>
        {mode && mode !== 'whitelist' ? <li className="HomepageBlocks-warn">{t('test.mode', { mode })}</li> : null}
        {Math.abs(skew || 0) > 60 ? <li className="HomepageBlocks-warn">{t('test.clock', { seconds: skew })}</li> : null}
        <li>{t(describe ? 'test.describe_' + describe : 'test.describe_unknown')}</li>
        {images ? <li>{t('test.images_' + images, { domains: domains.join(', ') || '—' })}</li> : null}
      </ul>
    );
  }

  async test() {
    const value = (name) =>
      this.attrs.page
        .setting(PREFIX + name)()
        .trim();

    Object.assign(this, { busy: true, error: null, result: null });

    try {
      const result = await app.request({
        method: 'POST',
        url: app.forum.attribute('apiUrl') + '/tryhackx/homepage/whitelist/test',
        body: { api_url: value('whitelist_api_url'), api_key_id: value('whitelist_api_key_id'), api_secret: typed.secret.trim() },
        errorHandler: () => {},
      });

      if (result.ok) this.result = result;
      else this.error = errorText(result.error);
    } catch {
      this.error = errorText('network');
    }

    this.busy = false;
    m.redraw();
    loadSync();
  }
}
