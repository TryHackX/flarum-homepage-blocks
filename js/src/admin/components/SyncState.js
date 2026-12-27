import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import Progress from './Progress';
import copyText from '../../common/copyText';
import truthy from '../../common/truthy';
import { runScan } from './ScanPanel';
import { amount, errorText, saved, t, when } from '../utils/settings';
import { anyRunning, loadSync, scans, sync } from '../utils/sync';

const TOPICS = ['published', 'waiting', 'proposed', 'unchanged', 'withdrawn', 'declined', 'error'];
const FEW = 5;

export default class SyncState extends Component {
  oninit(vnode) {
    super.oninit(vnode);

    if (truthy(saved('whitelist_sync_enabled'))) loadSync();
  }

  view() {
    const { status, loading, failed } = sync;

    if (!truthy(saved('whitelist_sync_enabled'))) return <p className="helpText">{t('state.off')}</p>;

    return (
      <div className="HomepageBlocks-panel">
        <div className="HomepageBlocks-actions">
          <Button className="Button" icon="fas fa-sync-alt" loading={loading} onclick={() => loadSync()}>
            {t('refresh')}
          </Button>
        </div>
        {failed ? <div className="HomepageBlocks-err">{t('state.failed')}</div> : null}
        {status ? this.state(status) : loading ? <LoadingIndicator size="small" display="inline" /> : null}
      </div>
    );
  }

  state(status) {
    const removed = status.hashes.latest.filter(({ state }) => state === 'removed');
    const refused = status.hashes.latest.filter(({ state }) => state !== 'removed');

    return [
      this.warnings(status),
      <div>
        {status.queue.pending
          ? t('state.queue', { count: amount(status.queue.pending), failing: amount(status.queue.failing), next: when(status.queue.next_at) })
          : t('state.queue_empty')}
      </div>,
      status.describe.enabled ? this.topics(status) : null,
      this.list('problems', status.problems, (row) => [this.topic(row), ' — ', problemText(row), ' · ', when(row.at)]),
      this.list('refused', refused, (row) => [
        <code>{row.hash}</code>,
        ' — ',
        t('hash.' + row.state),
        row.note || row.detail ? ` (${row.note || row.detail})` : '',
        ' · ',
        this.topic(row),
      ]),
      status.hashes.waiting ? <div className="helpText">{t('state.removed_waiting', { count: amount(status.hashes.waiting) })}</div> : null,
      this.removed(removed, status.hashes.counts.removed),
      this.checks(status),
    ];
  }

  warnings({ trouble, problem, last_error: last, cooldown, describe, consent }) {
    const wanted = consent.wanted && consent.confirmed !== true ? 'consent' : !consent.wanted && consent.confirmed === true ? 'no_consent' : null;

    return [
      trouble ? (
        <div className="HomepageBlocks-err">{t('state.trouble', { since: when(trouble.since), reason: errorText(trouble.code) })}</div>
      ) : null,
      problem ? <div className="HomepageBlocks-err">{errorText(problem)}</div> : null,
      last && !problem ? (
        <div className="HomepageBlocks-warn">{t('state.last_error', { error: errorText(last.code, last.detail), at: when(last.at) })}</div>
      ) : null,
      cooldown ? (
        <div className="HomepageBlocks-warn">{t('state.cooldown', { seconds: cooldown.retry_after, reason: errorText(cooldown.reason) })}</div>
      ) : null,
      describe.paused_until ? <div className="HomepageBlocks-warn">{t('state.describe_paused', { at: when(describe.paused_until) })}</div> : null,
      describe.enabled && describe.withdraw === false ? <div className="HomepageBlocks-warn">{t('state.no_withdraw')}</div> : null,
      wanted ? <div className="HomepageBlocks-warn">{t('state.' + wanted)}</div> : null,
    ];
  }

  topics({ topics }) {
    const known = TOPICS.filter((state) => topics[state]);

    return (
      <div>
        {t('state.topics')}{' '}
        {known.length
          ? known.map((state) => t('state.topics_' + state, { count: amount(topics[state]) })).flatMap((text, i) => (i ? [' · ', text] : [text]))
          : t('state.topics_none')}
        {topics.declined ? (
          <div className="HomepageBlocks-declined">
            <div className="helpText">{t('state.declined_help')}</div>
            <Button
              className="Button"
              icon="fas fa-undo"
              disabled={anyRunning()}
              onclick={() => runScan('describe', { restore: true, only: 'declined' })}
            >
              {t('state.bring_back', { count: amount(topics.declined) })}
            </Button>
          </div>
        ) : null}
      </div>
    );
  }

  topic({ url, title, discussion_id: id }) {
    return url ? (
      <a href={url} target="_blank" rel="noopener">
        {title || '#' + id}
      </a>
    ) : (
      t('state.deleted_topic', { id })
    );
  }

  list(name, rows, line) {
    if (!rows.length) return null;

    const all = this[name];

    return (
      <div>
        <strong>{t('state.' + name)}</strong>
        <ul className="HomepageBlocks-list">
          {(all ? rows : rows.slice(0, FEW)).map((row) => (
            <li>{line(row)}</li>
          ))}
        </ul>
        {rows.length > FEW ? (
          <Button className="Button Button--link" onclick={() => (this[name] = !all)}>
            {all ? t('state.less') : t('state.all', { count: rows.length })}
          </Button>
        ) : null}
      </div>
    );
  }

  removed(rows, total) {
    if (!rows.length) return null;

    return (
      <div>
        {this.list('removed', rows, (row) => [
          <code>{row.hash}</code>,
          ' · ',
          when(row.at),
          ' ',
          row.asked ? (
            <span className="HomepageBlocks-ok">{t('state.asked')}</span>
          ) : (
            <Button className="Button Button--link" loading={this.asking === row.hash} disabled={!!this.asking} onclick={() => this.ask(row)}>
              {t('state.ask')}
            </Button>
          ),
        ])}
        <div className="helpText">{t('state.removed_help')}</div>
        <div className="HomepageBlocks-actions">
          <Button className="Button" icon="fas fa-copy" onclick={() => this.copy(rows)}>
            {t('state.copy')}
          </Button>
          {total > rows.length ? (
            <Button className="Button Button--link" onclick={() => loadSync({ hashes: 'removed' })}>
              {t('state.load_all', { count: amount(total) })}
            </Button>
          ) : null}
        </div>
      </div>
    );
  }

  checks({ describe }) {
    const busy = anyRunning();

    return (
      <div className="HomepageBlocks-job">
        <div className="HomepageBlocks-actions">
          <Button className="Button" icon="fas fa-eye" loading={scans.check.running} disabled={busy} onclick={() => runScan('check', {})}>
            {t('state.check')}
          </Button>
          {describe.enabled ? null : (
            <Button
              className="Button Button--danger"
              icon="fas fa-eraser"
              loading={scans.withdraw.running}
              disabled={busy}
              onclick={() => window.confirm(t('state.withdraw_confirm').toString()) && runScan('withdraw', {})}
            >
              {t('state.withdraw')}
            </Button>
          )}
        </div>
        <div className="helpText">{t('state.check_help')}</div>
        {['check', 'withdraw'].map((name) => (
          <Progress job={scans[name]} unit="topics">
            {scans[name].sums.queued ? <div>{t('scan.queued', { count: amount(scans[name].sums.queued) })}</div> : null}
          </Progress>
        ))}
      </div>
    );
  }

  copy(rows) {
    copyText(rows.map(({ hash }) => hash).join('\n')).then(
      () => app.alerts.show({ type: 'success' }, t('state.copied')),
      () => app.alerts.show({ type: 'error' }, t('state.copy_failed'))
    );
  }

  async ask(row) {
    const reason = window.prompt(app.translator.trans('tryhackx-homepage-blocks.admin.state.ask_reason', {}, true), '');

    if (reason === null) return;

    this.asking = row.hash;

    try {
      await app.request({
        method: 'POST',
        url: app.forum.attribute('apiUrl') + '/tryhackx/homepage/whitelist/removal',
        body: { hash: row.hash, reason },
        errorHandler: () => {},
      });
      row.asked = true;
    } catch ({ response }) {
      app.alerts.show({ type: 'error' }, errorText(response?.error || 'network'));
    }

    this.asking = null;
    m.redraw();
  }
}

const KNOWN = [
  'too_long',
  'too_big',
  'invalid',
  'error',
  'failed',
  'not_registered',
  'registered_elsewhere',
  'banned',
  'other_topic',
  'removed',
  'declined',
];

function problemText({ status, detail, attempts, next_at: next }) {
  const [length, limit] = /^(\d+)\/(\d+)$/.exec(detail || '')?.slice(1) || [];

  if (status === 'too_long' && limit) return t('problem.too_long_chars', { length: amount(length), limit: amount(limit) });
  if (status === 'failed') return t('problem.failed', { error: errorText((detail || '').replace(/^describe: /, '')), attempts, next: when(next) });

  return KNOWN.includes(status) ? t('problem.' + status) : t('problem.other');
}
