import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import Icon from 'flarum/common/components/Icon';
import classList from 'flarum/common/utils/classList';
import RangeField from './RangeField';
import SelectField from './SelectField';
import TextField from './TextField';
import {
  GROUPS,
  TYPE_FIELD,
  advConfig,
  activePanelCount,
  fieldValue,
  isPanelOpen,
  panelFields,
  setPanelOpen,
  typePlacement,
} from '../utils/advanced';
import { choiceName, choicesOf } from '../utils/choices';
import { facets, withCounts } from '../utils/facets';
import { INTERVALS, intervalName } from '../utils/filters';
import { hasRating, sortView } from '../utils/sorts';
import { listKey, pageTag, pickTag, tagIn, tagLists, tagsAskedFor } from '../utils/tagLists';
import { forumText, libText } from '../../common/trans';

const DEFAULT_WAIT = 900;

export default class FilterBar extends Component {
  onremove(vnode) {
    super.onremove(vnode);
    clearTimeout(this.timer);
  }

  id(name) {
    return `Homepage-${this.attrs.inWindow ? 'window' : 'bar'}-${name}`;
  }

  changed(now = true) {
    const wait = Number(app.forum.attribute('tryhackx-homepage-blocks.search_debounce_ms')) || DEFAULT_WAIT;

    clearTimeout(this.timer);

    if (now) this.attrs.onchange();
    else this.timer = setTimeout(() => this.attrs.onchange(), Math.min(5000, Math.max(100, wait)));
  }

  view(vnode) {
    const { state, inWindow } = this.attrs;

    return (
      <div className={classList('HomepageFilters', { 'is-updating': facets.loading, 'HomepageFilters--window': inWindow })}>
        <div className="HomepageFilters-row">
          {this.text('title', 'HomepageField--wide')}
          {this.text('user')}
          {hasRating() ? this.interval('ratingInterval', 'filter_rating_interval') : null}
          {this.interval('dateInterval', 'filter_date_interval')}
        </div>
        <div className="HomepageFilters-row">
          {[...tagLists().map((list) => this.tags(list, state)), ...(typePlacement() === 'main' ? [this.choice(TYPE_FIELD)] : []), this.sort(state)]}
        </div>
        {this.footer(vnode.children)}
        {this.panel(state)}
      </div>
    );
  }

  text(name, className) {
    const { state } = this.attrs;

    return (
      <TextField
        id={this.id(name)}
        className={className}
        label={forumText('filter_' + name)}
        placeholder={forumText(`filter_${name}_placeholder`)}
        value={state[name]}
        onchange={(value, now) => {
          state[name] = value;
          this.changed(now);
        }}
      />
    );
  }

  interval(name, label) {
    const { state } = this.attrs;

    return (
      <SelectField
        id={this.id(name)}
        label={forumText(label)}
        active={!!state[name]}
        value={state[name]}
        options={[['', forumText('interval_all')], ...INTERVALS.map((value) => [value, intervalName(value)])]}
        onchange={(value) => {
          state[name] = value;
          this.changed();
        }}
      />
    );
  }

  tags(list, state) {
    const page = pageTag();
    const fixed = !!page && listKey(page) === list.key;
    const selected = tagIn(list, tagsAskedFor(state.tags, page))?.slug() || '';
    const facet = facets.data?.[list.key];
    const counts = facet && { ...facet, counts: Object.fromEntries(list.tags.map((tag) => [tag.slug(), facet.counts[tag.id()] || 0])) };

    return (
      <SelectField
        key={list.key}
        id={this.id('list-' + list.key)}
        className="HomepageField--counted"
        label={list.label}
        active={!!selected}
        disabled={fixed}
        value={selected}
        options={withCounts([['', forumText('filter_all')], ...list.tags.map((tag) => [tag.slug(), tag.name()])], counts, selected)}
        onchange={(slug) => {
          pickTag(state, list, slug);
          this.changed();
        }}
      />
    );
  }

  sort(state) {
    const { value, options, ascending, pick, turn } = sortView(state);
    const order = forumText(ascending ? 'sort_asc' : 'sort_desc');

    return (
      <SelectField
        key="sort"
        id={this.id('sort')}
        className="HomepageField--sort"
        label={forumText('filter_sort_by')}
        value={value}
        options={options}
        onchange={(id) => {
          pick(id);
          this.changed();
        }}
      >
        <button
          type="button"
          className="HomepageField-turn"
          disabled={!turn}
          title={order}
          aria-label={forumText('filter_direction') + ': ' + order}
          onclick={() => {
            turn();
            this.changed();
          }}
        >
          <Icon name={ascending ? 'fas fa-arrow-up-short-wide' : 'fas fa-arrow-down-wide-short'} />
        </button>
      </SelectField>
    );
  }

  footer(tools) {
    const { state, inWindow } = this.attrs;
    const panel = panelFields().length > 0 && !inWindow;
    const type = typePlacement() === 'button';
    const active = activePanelCount(state.adv);
    const open = isPanelOpen();

    if (!panel && !type && !tools.length) return null;

    return (
      <div className="HomepageFilters-footer">
        {tools.length ? <div className="HomepageFilters-tools">{tools}</div> : null}
        {type ? this.typeSwitch(state) : null}
        {panel ? (
          <button
            type="button"
            className={classList('HomepageFilters-more', { 'is-open': open, 'has-active': active })}
            aria-expanded={String(open)}
            aria-controls={this.id('panel')}
            onclick={() => setPanelOpen(!open)}
          >
            <Icon name="fas fa-sliders-h" />
            <span>{forumText('adv_more')}</span>
            {active ? (
              <span className="HomepageSection-badge" aria-label={forumText('adv_active', { count: active })}>
                {active}
              </span>
            ) : null}
            <Icon name="fas fa-chevron-down" className="HomepageFilters-chevron" />
          </button>
        ) : null}
      </div>
    );
  }

  typeOptions() {
    const facet = facets.data?.mediaType;
    const counts = facet && { total: facet.total, counts: facet };
    const { mediaType } = this.attrs.state.adv;

    return withCounts(
      [['', forumText('adv_type_all')], ...['movie', 'series'].map((type) => [type, forumText('adv_type_' + type)])],
      counts,
      mediaType === 'all' ? '' : mediaType
    );
  }

  typeSwitch(state) {
    return (
      <div className="HomepageFilters-type" role="group" aria-label={this.label(TYPE_FIELD)}>
        {this.typeOptions().map(([value, text]) => {
          const type = value || 'all';

          return (
            <button
              type="button"
              className={classList({ 'is-active': state.adv.mediaType === type })}
              aria-pressed={String(state.adv.mediaType === type)}
              onclick={() => {
                state.adv.mediaType = type;
                this.changed();
              }}
            >
              {text}
            </button>
          );
        })}
      </div>
    );
  }

  panel(state) {
    const fields = panelFields();
    const { inWindow } = this.attrs;
    const open = inWindow || isPanelOpen();

    if (!fields.length) return null;

    return (
      <div className={classList('HomepageFilters-panel', { 'is-open': open })} id={this.id('panel')} role="group" aria-label={forumText('adv_more')}>
        <div className="HomepageFilters-panelInner" inert={!open}>
          {GROUPS.map((group) => [group, fields.filter((field) => field.group === group)])
            .filter(([, members]) => members.length)
            .map(([group, members]) => (
              <div className="HomepageFilters-group">
                <h3>{libText('group_' + group)}</h3>
                <div className="HomepageFilters-grid">{members.map((field) => this.field(field, state))}</div>
              </div>
            ))}
        </div>
      </div>
    );
  }

  label(field) {
    return field.kind === 'type' ? advConfig().typeLabel || libText('type') : libText('field_' + field.id);
  }

  field(field, state) {
    return ['type', 'magnet', 'choice'].includes(field.kind) ? (
      this.choice(field)
    ) : (
      <RangeField
        key={field.id}
        id={this.id(field.id)}
        field={field}
        label={this.label(field)}
        state={state.adv}
        onchange={(now) => this.changed(now)}
      />
    );
  }

  choice(field) {
    const { adv } = this.attrs.state;
    const name = { type: 'mediaType', magnet: 'hasMagnet' }[field.kind] || field.id;
    const value = adv[name] === 'all' ? '' : adv[name];
    const facet = facets.data?.[field.key];
    const options = {
      type: () => this.typeOptions(),
      magnet: () => [
        ['', forumText('adv_magnet_any')],
        ['1', forumText('adv_magnet_yes')],
        ['0', forumText('adv_magnet_no')],
      ],
      choice: () =>
        withCounts([['', forumText('filter_all')], ...choicesOf(field.id, facet).map((one) => [one, choiceName(field.id, one)])], facet, value),
    };

    return (
      <SelectField
        key={field.id}
        id={this.id(field.id)}
        className={field.kind === 'magnet' ? '' : 'HomepageField--counted'}
        label={this.label(field)}
        active={fieldValue(field, adv).value !== undefined}
        value={value}
        options={options[field.kind]()}
        onchange={(next) => {
          adv[name] = field.kind === 'type' ? next || 'all' : next;
          this.changed();
        }}
      />
    );
  }
}
