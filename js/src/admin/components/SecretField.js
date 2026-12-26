import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import classList from 'flarum/common/utils/classList';
import truthy from '../../common/truthy';
import { PREFIX, errorText, saved, t } from '../utils/settings';

export const typed = { secret: '' };

export default class SecretField extends Component {
  view() {
    const set = truthy(saved('whitelist_api_secret_set'));

    return (
      <div className="Form-group">
        <label for="HomepageBlocks-secret">{t('secret.label')}</label>
        <div className="helpText" id="HomepageBlocks-secretHelp">
          {t('secret.help')}
        </div>
        <div className="HomepageBlocks-inline">
          <input
            id="HomepageBlocks-secret"
            type="password"
            className="FormControl"
            autocomplete="new-password"
            aria-describedby="HomepageBlocks-secretHelp"
            placeholder={t(set ? 'secret.kept' : 'secret.paste')}
            value={typed.secret}
            oninput={(e) => (typed.secret = e.target.value)}
          />
          <Button className="Button Button--primary" loading={this.busy} disabled={!typed.secret.trim()} onclick={() => this.save()}>
            {t('secret.save')}
          </Button>
          {set ? (
            <Button className="Button" disabled={this.busy} onclick={() => this.clear()}>
              {t('secret.clear')}
            </Button>
          ) : null}
        </div>
        {typed.secret.trim() ? <div className="HomepageBlocks-warn">{t('secret.unsaved')}</div> : null}
        {this.message ? (
          <div className={classList({ 'HomepageBlocks-ok': this.message.ok, 'HomepageBlocks-err': !this.message.ok })} role="status">
            {this.message.text}
          </div>
        ) : (
          <div className={set ? 'HomepageBlocks-ok' : 'HomepageBlocks-warn'}>{t(set ? 'secret.is_set' : 'secret.is_missing')}</div>
        )}
      </div>
    );
  }

  save() {
    const value = (name) =>
      this.attrs.page
        .setting(PREFIX + name)()
        .trim();

    return this.send({ secret: typed.secret.trim(), key_id: value('whitelist_api_key_id'), api_url: value('whitelist_api_url') }, 'secret.saved');
  }

  clear() {
    if (window.confirm(app.translator.trans(PREFIX + 'admin.secret.confirm', {}, true))) this.send({ clear: true }, 'secret.cleared');
  }

  async send(body, message) {
    this.busy = true;

    try {
      const { set, key_id: keyId } = await app.request({
        method: 'POST',
        url: app.forum.attribute('apiUrl') + '/tryhackx/homepage/whitelist/secret',
        body,
        errorHandler: () => {},
      });

      app.data.settings[PREFIX + 'whitelist_api_secret_set'] = set ? '1' : '0';

      if (keyId) {
        app.data.settings[PREFIX + 'whitelist_api_key_id'] = keyId;
        this.attrs.page.setting(PREFIX + 'whitelist_api_key_id')(keyId);
      }

      typed.secret = '';
      this.message = { ok: true, text: t(message) };
    } catch ({ response }) {
      this.message = { ok: false, text: errorText(response?.error) };
    }

    this.busy = false;
    m.redraw();
  }
}
