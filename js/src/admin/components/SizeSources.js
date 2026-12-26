import Component from 'flarum/common/Component';
import { t } from '../utils/settings';

const SOURCES = ['magnet', 'post', 'title'];

export default class SizeSources extends Component {
  view() {
    const { stream, label, help } = this.attrs;
    const chosen = (stream() || SOURCES.join(',')).split(',');

    return (
      <fieldset className="Form-group HomepageBlocks-choices">
        <legend>{label}</legend>
        <div className="helpText">{help}</div>
        {SOURCES.map((source) => (
          <label className="checkbox">
            <input
              type="checkbox"
              checked={chosen.includes(source)}
              onchange={(e) => stream(SOURCES.filter((one) => (one === source ? e.target.checked : chosen.includes(one))).join(',') || 'none')}
            />
            {t('settings.meta_size_sources_' + source)}
          </label>
        ))}
      </fieldset>
    );
  }
}
