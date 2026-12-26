import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import Icon from 'flarum/common/components/Icon';
import classList from 'flarum/common/utils/classList';
import { isCollapsed, toggleSection } from '../utils/sections';

export default class Section extends Component {
  view(vnode) {
    const { name, title, className, badge, summary } = this.attrs;
    const collapsed = isCollapsed(name);
    const id = 'HomepageSection-' + name;

    return (
      <section
        className={classList('HomepageSection', `HomepageSection--${name}`, className, {
          'HomepageSection--collapsed': collapsed,
          'HomepageSection--original': app.forum.attribute('tryhackx-homepage-blocks.style') === 'original',
        })}
      >
        <div className="HomepageSection-header">
          <h2 className="HomepageSection-title">
            <button type="button" aria-expanded={String(!collapsed)} aria-controls={id} onclick={() => toggleSection(name)}>
              {title}
            </button>
          </h2>
          {badge ? <span className="HomepageSection-badge">{badge}</span> : null}
          <Icon name="fas fa-chevron-up" className="HomepageSection-toggle" />
        </div>
        {summary}
        <div className="HomepageSection-body" id={id} hidden={collapsed}>
          {collapsed ? null : vnode.children}
        </div>
      </section>
    );
  }
}
