import app from 'flarum/forum/app';
import Button from 'flarum/common/components/Button';
import Form from 'flarum/common/components/Form';
import FormModal from 'flarum/common/components/FormModal';
import Select from 'flarum/common/components/Select';
import { CHOICES, choiceName } from '../utils/choices';
import holdAtTop from '../utils/holdAtTop';
import { forumText, libText } from '../../common/trans';

const GB = 1024 ** 3;
const COLUMNS = { kind: 'is_series', size: 'size_bytes' };
const LIMITS = {
  year_start: [1870, 2100],
  year_end: [1870, 2100],
  size: [0.001, 100000],
  duration_min: [1, 6000],
  seasons: [1, 500],
  episodes: [1, 100000],
};

export default class TopicDataModal extends FormModal {
  oninit(vnode) {
    super.oninit(vnode);

    const { values = {}, manual = [] } = this.attrs.discussion.attribute('homepageData') || {};

    this.manual = manual;
    this.values = Object.fromEntries(
      ['year_start', 'year_end', 'duration_min', 'seasons', 'episodes', 'quality', 'source', 'video', 'language'].map((name) => [name, values[name] ?? ''])
    );
    this.values.size = values.size_bytes ? String(Math.round((values.size_bytes / GB) * 100) / 100) : '';
    this.values.kind = values.is_series === 1 ? 'series' : values.is_series === 0 ? 'movie' : manual.includes('is_series') ? 'other' : '';
    this.before = { ...this.values };
  }

  oncreate(vnode) {
    super.oncreate(vnode);
    holdAtTop(vnode.dom);
  }

  className() {
    return 'HomepageTopicDataModal';
  }

  title() {
    return forumText('data_title');
  }

  content() {
    return (
      <div className="Modal-body">
        <Form description={forumText('data_help')}>
          <div className="HomepageTopicDataModal-grid">
            {this.choice('kind', libText('type'), {
              movie: forumText('data_movie'),
              series: forumText('data_series'),
              other: forumText('data_other'),
            })}
            {['size', 'year_start', 'year_end'].map((name) => this.number(name))}
            {['quality', 'source', 'video'].map((id) =>
              this.choice(id, libText('field_' + id), Object.fromEntries(CHOICES[id].map((value) => [value, choiceName(id, value)])))
            )}
            {this.field(
              'language',
              libText('field_language'),
              <input
                id="HomepageTopicData-language"
                className="FormControl"
                placeholder="pl, en"
                maxlength="40"
                value={this.values.language}
                oninput={(e) => (this.values.language = e.target.value)}
              />
            )}
            {['duration_min', 'seasons', 'episodes'].map((name) => this.number(name))}
          </div>
          <div className="Form-group Form-controls">
            <Button className="Button Button--primary" type="submit" loading={this.loading}>
              {forumText('data_save')}
            </Button>
            {this.manual.length ? (
              <Button className="Button" disabled={this.loading} onclick={() => this.save({})}>
                {forumText('data_reset')}
              </Button>
            ) : null}
          </div>
        </Form>
      </div>
    );
  }

  field(name, label, control) {
    return (
      <div className="Form-group">
        <label for={'HomepageTopicData-' + name}>{label}</label>
        {control}
      </div>
    );
  }

  number(name) {
    const [min, max] = LIMITS[name];

    return this.field(
      name,
      forumText('data_field_' + name),
      <input
        id={'HomepageTopicData-' + name}
        className="FormControl"
        type="number"
        min={min}
        max={max}
        step={name === 'size' ? 'any' : 1}
        value={this.values[name]}
        oninput={(e) => (this.values[name] = e.target.value)}
      />
    );
  }

  choice(name, label, options) {
    return this.field(
      name,
      label,
      <Select
        id={'HomepageTopicData-' + name}
        value={this.values[name]}
        options={{ '': '—', ...options }}
        onchange={(value) => (this.values[name] = value)}
      />
    );
  }

  onsubmit(e) {
    e.preventDefault();

    const typed = Object.entries(this.values).filter(
      ([name, value]) => String(value) !== String(this.before[name]) || this.manual.includes(COLUMNS[name] || name)
    );
    const { size, ...values } = Object.fromEntries(typed);

    this.save({ ...values, ...(size ? { size_bytes: Math.round(Number(size) * GB) } : {}) });
  }

  save(values) {
    const { discussion, onsave } = this.attrs;

    this.loading = true;
    app
      .request({
        method: 'POST',
        url: `${app.forum.attribute('apiUrl')}/tryhackx/homepage/topics/${discussion.id()}/data`,
        body: { values },
        errorHandler: this.onerror.bind(this),
      })
      .then(({ data }) => {
        discussion.pushAttributes({ homepageData: data });
        onsave();
        this.hide();
      })
      .catch(() => {})
      .finally(() => this.loaded());
  }
}
