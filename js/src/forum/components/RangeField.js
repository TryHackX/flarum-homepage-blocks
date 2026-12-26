import Component from 'flarum/common/Component';
import Icon from 'flarum/common/components/Icon';
import classList from 'flarum/common/utils/classList';
import { SIZE_UNITS, fieldValue } from '../utils/advanced';
import { forumText } from '../../common/trans';

export default class RangeField extends Component {
  view() {
    const { id, field, label, state, onchange } = this.attrs;
    const { value, problem, limit } = fieldValue(field, state);

    return (
      <fieldset className={classList('HomepageField HomepageField--range', { 'is-active': value !== undefined, 'is-invalid': problem })}>
        <legend>{label}</legend>
        <div className="HomepageField-control">
          {this.input('From', label, problem)}
          <span className="HomepageField-dash" aria-hidden="true">
            –
          </span>
          {this.input('To', label, problem)}
          {field.kind === 'size' ? (
            <span className="Select HomepageField-unit">
              <select
                className="Select-input FormControl"
                aria-label={forumText('adv_unit')}
                value={state.sizeUnit}
                onchange={(e) => {
                  state.sizeUnit = e.target.value;
                  onchange(true);
                }}
              >
                {SIZE_UNITS.map((unit) => (
                  <option value={unit}>{unit}</option>
                ))}
              </select>
              <Icon name="fas fa-sort" className="Select-caret" />
            </span>
          ) : null}
        </div>
        <div className="HomepageField-note" id={id + '-note'} aria-live="polite">
          {problem ? forumText('adv_problem_' + problem, { limit }) : ''}
        </div>
      </fieldset>
    );
  }

  input(side, label, problem) {
    const { id, field, state, onchange } = this.attrs;
    const isDate = field.kind === 'date';
    const word = forumText(side === 'From' ? 'adv_from' : 'adv_to');
    const key = field.id + side;

    return (
      <input
        type={isDate ? 'date' : 'text'}
        className="FormControl"
        min={isDate ? '1970-01-01' : undefined}
        inputmode={isDate ? undefined : field.kind === 'int' ? 'numeric' : 'decimal'}
        maxlength={isDate ? undefined : 16}
        autocomplete="off"
        placeholder={isDate ? undefined : word}
        value={state[key]}
        aria-label={`${label}: ${word}`}
        aria-invalid={problem ? 'true' : undefined}
        aria-describedby={id + '-note'}
        oninput={(e) => {
          state[key] = e.target.value;
          onchange(isDate);
        }}
        onkeydown={(e) => e.key === 'Enter' && onchange(true)}
      />
    );
  }
}
