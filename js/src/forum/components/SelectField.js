import Component from 'flarum/common/Component';
import Icon from 'flarum/common/components/Icon';
import classList from 'flarum/common/utils/classList';

const showValue = ({ dom, attrs }) => {
  if (dom.value !== String(attrs.value)) dom.value = attrs.value;
};

export default class SelectField extends Component {
  view(vnode) {
    const { id, label, options, value, onchange, disabled, active, className } = this.attrs;

    return (
      <div className={classList('HomepageField', className, { 'is-active': active })}>
        <label for={id}>{label}</label>
        <div className="HomepageField-control">
          <span className="Select">
            <select
              id={id}
              className="Select-input FormControl"
              value={value}
              disabled={disabled}
              onupdate={showValue}
              onchange={(e) => onchange(e.target.value)}
            >
              {options.map(([key, text]) => (
                <option value={key}>{text}</option>
              ))}
            </select>
            <Icon name="fas fa-sort" className="Select-caret" />
          </span>
          {vnode.children}
        </div>
      </div>
    );
  }
}
