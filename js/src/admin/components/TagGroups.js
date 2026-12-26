import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import classList from 'flarum/common/utils/classList';
import { t } from '../utils/settings';

const MOST = 8;

function read(stream) {
  try {
    const groups = JSON.parse(stream() || '[]');

    return Array.isArray(groups) ? groups : [];
  } catch {
    return [];
  }
}

export default class TagGroups extends Component {
  oninit(vnode) {
    super.oninit(vnode);
    this.groups = read(this.attrs.stream);
    this.written = this.attrs.stream();
    app.tagList.load(['parent']).then(
      () => m.redraw(),
      () => {}
    );
  }

  onbeforeupdate(vnode) {
    super.onbeforeupdate(vnode);

    if (vnode.attrs.stream() !== this.written) {
      this.groups = read(vnode.attrs.stream);
      this.written = vnode.attrs.stream();
    }
  }

  write() {
    this.written = this.groups.length ? JSON.stringify(this.groups) : '';
    this.attrs.stream(this.written);
  }

  view() {
    const tags = app.store
      .all('tags')
      .filter((tag) => !tag.isChild())
      .sort((a, b) => (a.position() ?? 1e9) - (b.position() ?? 1e9) || a.name().localeCompare(b.name()));

    return (
      <div className="Form-group HomepageBlocks-tagGroups">
        <label>{this.attrs.label}</label>
        <div className="helpText">{this.attrs.help}</div>
        {this.groups.map((group, index) => this.group(group, index, tags))}
        <Button className="Button" icon="fas fa-plus" disabled={this.groups.length >= MOST} onclick={() => this.add()}>
          {t('groups.add')}
        </Button>
      </div>
    );
  }

  group(group, index, tags) {
    const elsewhere = this.groups.filter((other) => other !== group).flatMap((other) => other.tags);

    return (
      <div className="HomepageBlocks-tagGroup">
        <div className="HomepageBlocks-tagGroupHead">
          <input
            className="FormControl"
            maxlength="40"
            placeholder={t('groups.name')}
            aria-label={t('groups.name')}
            value={group.name}
            oninput={(e) => {
              group.name = e.target.value;
              this.write();
            }}
          />
          <Button
            className="Button Button--icon"
            icon="fas fa-arrow-up"
            aria-label={t('groups.up')}
            title={t('groups.up')}
            disabled={!index}
            onclick={() => this.move(index)}
          />
          <Button
            className="Button Button--icon"
            icon="fas fa-trash-alt"
            aria-label={t('groups.delete')}
            title={t('groups.delete')}
            onclick={() => this.remove(index)}
          />
        </div>
        <div className="HomepageBlocks-tagGroupTags">
          {tags
            .filter((tag) => !elsewhere.includes(Number(tag.id())))
            .map((tag) => {
              const id = Number(tag.id());
              const on = group.tags.includes(id);

              return (
                <button type="button" className={classList({ 'is-on': on })} aria-pressed={String(on)} onclick={() => this.toggle(group, id, on)}>
                  {tag.name()}
                </button>
              );
            })}
        </div>
      </div>
    );
  }

  add() {
    this.groups.push({ name: '', tags: [] });
    this.write();
  }

  remove(index) {
    this.groups.splice(index, 1);
    this.write();
  }

  move(index) {
    this.groups.splice(index - 1, 0, ...this.groups.splice(index, 1));
    this.write();
  }

  toggle(group, id, on) {
    group.tags = on ? group.tags.filter((one) => one !== id) : [...group.tags, id];
    this.write();
  }
}
