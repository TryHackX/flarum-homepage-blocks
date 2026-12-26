import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import Icon from 'flarum/common/components/Icon';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import { ask, refreshEvery, sources } from '../utils/stats';
import { forumText, libText } from '../../common/trans';

const FORUM = [
  ['topics', 'fas fa-comments', 'discussions'],
  ['users', 'fas fa-users', 'users'],
  ['magnets', 'fas fa-magnet', 'magnets'],
  ['downloads', 'fas fa-download', 'magnet_clicks'],
  ['views', 'fas fa-eye', 'total_views'],
];

const TRACKER = [
  ['torrents', 'fas fa-database', 'torrents'],
  ['seeds', 'fas fa-arrow-up', 'seeds'],
  ['leechers', 'fas fa-arrow-down', 'leechers'],
  ['peers', 'fas fa-exchange-alt', 'peers'],
  ['completed', 'fas fa-check-circle', 'completed'],
];

export default class TrackerStats extends Component {
  oninit(vnode) {
    super.oninit(vnode);
    this.whenVisible = () => !document.hidden && this.late && this.refresh();
    document.addEventListener('visibilitychange', this.whenVisible);

    if (sources.forum.on() && sources.forum.state !== 'ready') ask(sources.forum);
    if (sources.tracker.on()) this.plan(Math.max(0, sources.tracker.asked + refreshEvery() - Date.now()));
  }

  onremove(vnode) {
    super.onremove(vnode);
    clearTimeout(this.timer);
    document.removeEventListener('visibilitychange', this.whenVisible);
    this.gone = true;
  }

  plan(wait) {
    clearTimeout(this.timer);
    this.late = false;
    this.timer = setTimeout(() => {
      if (document.hidden) this.late = true;
      else this.refresh();
    }, wait);
  }

  async refresh() {
    this.late = false;
    clearTimeout(this.timer);

    const wait = await ask(sources.tracker);

    if (wait !== null && !this.gone) this.plan(wait);
  }

  view() {
    const { forum, tracker } = sources;

    return (
      <div className="TrackerStats">
        <strong className="TrackerStats-title">{app.forum.attribute('tryhackx-homepage-blocks.stats_title') || libText('stats_title')}</strong>
        {forum.on()
          ? this.group(
              'stats_internal_label',
              forum,
              () => [...FORUM.map((tile) => this.tile(tile, forum.data)), this.rating(forum.data)],
              () => ask(forum)
            )
          : null}
        {forum.on() && tracker.on() ? <div className="TrackerStats-divider" /> : null}
        {tracker.on()
          ? this.group(
              'stats_external_label',
              tracker,
              () => [...TRACKER.map((tile) => this.tile(tile, tracker.data)), this.uptime(tracker.data)],
              () => this.refresh()
            )
          : null}
      </div>
    );
  }

  group(label, { state }, tiles, retry) {
    const content = {
      new: () => (
        <div className="TrackerStats-loading">
          <LoadingIndicator size="small" display="inline" />
          <span>{forumText('stats_loading')}</span>
        </div>
      ),
      ready: () => <div className="TrackerStats-grid">{tiles()}</div>,
      none: () => <div className="TrackerStats-note">{forumText('stats_none')}</div>,
      error: () => (
        <div className="TrackerStats-note">
          <span>{forumText('stats_error')}</span>
          <Button className="Button Button--link" onclick={retry}>
            {forumText('stats_retry')}
          </Button>
        </div>
      ),
    };

    return (
      <>
        <div className="TrackerStats-sectionLabel">{forumText(label)}</div>
        {content[state]()}
      </>
    );
  }

  tile([name, icon, key], data) {
    return data[key] === null || data[key] === undefined ? null : this.item(name, icon, compact(data[key]), full(data[key]));
  }

  rating(data) {
    return data.rated_count > 0 ? this.item('avg_rating', 'fas fa-star', forumText('stats_of_five', { rating: full(data.avg_rating) })) : null;
  }

  uptime(data) {
    return data.uptime ? this.item('uptime', 'fas fa-clock', duration(data.uptime)) : null;
  }

  item(name, icon, value, title) {
    return (
      <div className="TrackerStats-item" title={title === value ? undefined : title}>
        <Icon name={icon} />
        <span className="TrackerStats-value">{value}</span>
        <span className="TrackerStats-label">{forumText('stats_' + name)}</span>
      </div>
    );
  }
}

function format(number, options) {
  try {
    return new Intl.NumberFormat(app.translator.getLocale() || undefined, options).format(number);
  } catch {
    return String(number);
  }
}

const full = (number) => format(Number(number), { maximumFractionDigits: 2 });
const compact = (number) => (Number(number) < 10000 ? full(number) : format(Number(number), { notation: 'compact', maximumFractionDigits: 1 }));

function duration(seconds) {
  const [days, hours, minutes] = [Math.floor(seconds / 86400), Math.floor((seconds % 86400) / 3600), Math.floor((seconds % 3600) / 60)];

  if (days) return forumText('uptime_days', { days, hours });

  return hours ? forumText('uptime_hours', { hours, minutes }) : forumText('uptime_minutes', { minutes });
}
