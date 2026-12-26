import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import classList from 'flarum/common/utils/classList';
import humanSize from '../../common/humanSize';
import { libText } from '../../common/trans';
import { t } from '../utils/settings';

const FIELDS = [
  'is_series',
  'quality',
  'source',
  'video',
  'language',
  'size_bytes',
  'size_source',
  'year_start',
  'year_end',
  'duration_min',
  'seasons',
  'episodes',
  'imdb_rating',
  'filmweb_rating',
];

export default class TopicPreview extends Component {
  view() {
    const { id = '', busy, error, result } = this;

    return (
      <form className="HomepageBlocks-preview" onsubmit={(e) => this.check(e)}>
        <label for="HomepageBlocks-previewId">{t('preview.title')}</label>
        <div className="HomepageBlocks-inline">
          <input
            id="HomepageBlocks-previewId"
            className="FormControl"
            inputmode="numeric"
            placeholder={t('preview.id')}
            value={id}
            oninput={(e) => (this.id = (/\/d\/(\d+)/.exec(e.target.value)?.[1] || e.target.value).replace(/\D+/g, ''))}
          />
          <Button className="Button" type="submit" loading={busy} disabled={!id}>
            {t('preview.check')}
          </Button>
        </div>
        {error ? <div className="HomepageBlocks-err">{t('preview.' + error)}</div> : null}
        {result ? this.table(result) : null}
      </form>
    );
  }

  table({ id, title, extracted, stored }) {
    return (
      <table className="HomepageBlocks-table">
        <caption>
          #{id} {title}
        </caption>
        <thead>
          <tr>
            <th>{t('preview.field')}</th>
            <th>{t('preview.now')}</th>
            <th>{t('preview.stored')}</th>
          </tr>
        </thead>
        <tbody>
          {FIELDS.map((name) => {
            const now = show(name, extracted[name]);
            const kept = show(name, stored?.[name]);

            return (
              <tr className={classList({ 'is-different': stored && now !== kept })}>
                <th scope="row">{name === 'is_series' ? libText('type') : t('preview.' + name)}</th>
                <td>{now}</td>
                <td>{kept}</td>
              </tr>
            );
          })}
        </tbody>
      </table>
    );
  }

  async check(e) {
    e.preventDefault();
    Object.assign(this, { busy: true, error: null, result: null });

    try {
      this.result = await app.request({
        method: 'GET',
        url: app.forum.attribute('apiUrl') + '/tryhackx/homepage/meta/preview',
        params: { id: this.id },
        errorHandler: () => {},
      });
    } catch ({ status }) {
      this.error = status === 404 ? 'not_found' : 'failed';
    }

    this.busy = false;
    m.redraw();
  }
}

function show(name, value) {
  if (value === null || value === undefined || value === '') return '—';
  if (name === 'size_bytes') return humanSize(Number(value), app.translator.getLocale());
  if (name === 'is_series') return t('preview.' + (Number(value) ? 'series' : 'movie'));
  if (name === 'size_source') return t('settings.meta_size_sources_' + value);
  if (name === 'year_end' && Number(value) === 9999) return t('preview.running');
  if (name === 'language') return String(value).replace(/^,|,$/g, '');

  return String(value);
}
