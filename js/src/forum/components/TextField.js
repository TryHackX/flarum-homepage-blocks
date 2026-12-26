import Component from 'flarum/common/Component';
import Icon from 'flarum/common/components/Icon';
import classList from 'flarum/common/utils/classList';
import { tooShort } from '../utils/filters';
import { forumText } from '../../common/trans';

export default class TextField extends Component {
  view() {
    const { id, label, placeholder, value, onchange, className } = this.attrs;
    const short = tooShort(value);

    return (
      <div className={classList('HomepageField', className, { 'is-active': value && !short })}>
        <label for={id}>{label}</label>
        <div className="HomepageField-control HomepageField-control--text">
          <input
            id={id}
            type="text"
            className="FormControl"
            placeholder={placeholder}
            maxlength="100"
            autocomplete="off"
            enterkeyhint="search"
            value={value}
            aria-describedby={id + '-note'}
            oninput={(e) => onchange(e.target.value, false)}
            onkeydown={(e) => e.key === 'Enter' && onchange(e.target.value, true)}
          />
          {value ? (
            <button
              type="button"
              className="HomepageField-clear"
              aria-label={forumText('clear_field')}
              title={forumText('clear_field')}
              onclick={(e) => this.clear(e)}
            >
              <Icon name="fas fa-times" />
            </button>
          ) : null}
        </div>
        <div className="HomepageField-note" id={id + '-note'} aria-live="polite">
          {short ? forumText('too_short') : ''}
        </div>
      </div>
    );
  }

  clear(e) {
    const input = e.currentTarget.parentElement.querySelector('input');

    this.attrs.onchange('', true);
    input.focus();
  }
}
