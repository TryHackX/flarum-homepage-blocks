import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import Progress from './Progress';
import TopicPreview from './TopicPreview';
import Batches from '../utils/batches';
import { FROM_INDEX } from './FilterSwitches';
import { PREFIX, amount, hasUnsaved, isOn, saved, t } from '../utils/settings';
import truthy from '../../common/truthy';

const job = new Batches({ url: '/tryhackx/homepage/meta/reindex' });
const index = { status: null, rules: null, loading: false, failed: false };
const rulesNow = () => JSON.stringify(Object.entries(app.data.settings).filter(([key]) => key.startsWith(PREFIX + 'meta_')));

async function load() {
  if (index.loading) return;

  Object.assign(index, { loading: true, failed: false, rules: rulesNow() });

  try {
    index.status = await app.request({
      method: 'GET',
      url: app.forum.attribute('apiUrl') + '/tryhackx/homepage/meta/status',
      errorHandler: () => {},
    });
  } catch {
    index.failed = true;
  }

  index.loading = false;
  m.redraw();
}

export default class IndexPanel extends Component {
  view() {
    const { page } = this.attrs;
    const on = truthy(saved('adv_enabled'));

    if (on && !index.loading && !index.failed && index.rules !== rulesNow()) setTimeout(load);

    return (
      <div className="HomepageBlocks-panel" inert={!isOn(page, 'adv_enabled')}>
        {on ? this.status() : <div className="HomepageBlocks-warn">{t('index.save_first')}</div>}
        {hasUnsaved(page, 'meta_') ? <div className="HomepageBlocks-warn">{t('index.unsaved')}</div> : null}
        <div className="HomepageBlocks-actions">{this.actions(on)}</div>
        <Progress job={job} unit="topics" />
        <p className="helpText">{t('index.console', { command: <code>php flarum homepage-blocks:reindex</code> })}</p>
        <TopicPreview />
      </div>
    );
  }

  status() {
    const { status, failed } = index;

    if (failed) return <div className="HomepageBlocks-err">{t('index.failed')}</div>;
    if (!status) return <LoadingIndicator size="small" display="inline" />;

    const kept = FROM_INDEX.some((name) => truthy(saved(name)));

    return (
      <div className="HomepageBlocks-state">
        <div>
          {t('index.line', {
            indexed: amount(status.indexed),
            total: amount(status.total),
            size: amount(status.with_size),
            series: amount(status.series),
            movies: amount(status.movies),
          })}
        </div>
        {status.missing ? <div className="HomepageBlocks-warn">{t('index.missing', { count: amount(status.missing) })}</div> : null}
        {status.stale ? <div className="HomepageBlocks-warn">{t('index.stale', { count: amount(status.stale) })}</div> : null}
        {!status.missing && !status.stale && status.total ? <div className="HomepageBlocks-ok">{t('index.complete')}</div> : null}
        {kept ? null : <div className="helpText">{t('index.unused')}</div>}
      </div>
    );
  }

  actions(on) {
    const { status } = index;
    const old = status ? status.missing + status.stale : 0;
    const run = async (onlyStale, resume) => {
      if (!resume) job.reset({ options: { only_stale: onlyStale }, total: onlyStale ? old : (status?.total ?? null) });

      await job.go();
      load();
    };

    return [
      <Button
        className="Button Button--primary"
        icon="fas fa-sync-alt"
        loading={job.running}
        disabled={!on || job.running}
        onclick={() => run(false)}
      >
        {t('index.rebuild')}
      </Button>,
      <Button className="Button" disabled={!on || job.running || !old} onclick={() => run(true)}>
        {t('index.rebuild_old')}
      </Button>,
      job.running ? (
        <Button className="Button" disabled={job.stopping} onclick={() => job.stop()}>
          {t('progress.stop')}
        </Button>
      ) : null,
      job.resumable ? (
        <Button className="Button" onclick={() => run(null, true)}>
          {t('progress.resume')}
        </Button>
      ) : null,
      <Button className="Button Button--link" disabled={!on || index.loading} onclick={load}>
        {t('refresh')}
      </Button>,
    ];
  }
}
