import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import Progress from './Progress';
import truthy from '../../common/truthy';
import { amount, hasUnsaved, saved, t } from '../utils/settings';
import { anyRunning, loadSync, scans } from '../utils/sync';

const HASHES = ['hashes_found', 'added', 'exists', 'pending', 'banned', 'invalid', 'skipped_no_tracker', 'skipped_no_right'];
const TOPICS = ['published', 'waiting', 'proposed', 'unchanged', 'kept', 'withdrawn', 'too_long', 'invalid', 'declined', 'skipped', 'errors'];

export const runScan = async (name, options) => {
  if (anyRunning()) return;

  await (options ? scans[name].start(options) : scans[name].go());
  loadSync();
};

export default class ScanPanel extends Component {
  view() {
    const on = truthy(saved('whitelist_sync_enabled'));
    const describes = on && truthy(saved('whitelist_describe_enabled'));
    const unsaved = hasUnsaved(this.attrs.page, 'whitelist_');

    return (
      <div className="HomepageBlocks-panel">
        {unsaved || !on ? <div className="HomepageBlocks-warn">{t(unsaved ? 'scan.unsaved' : 'scan.turned_off')}</div> : null}
        {this.job('magnets', on && !unsaved, 'posts')}
        {this.job('describe', describes && !unsaved, 'topics', { restore: !!this.restore })}
        <label className="checkbox">
          <input
            type="checkbox"
            disabled={!describes || scans.describe.running}
            checked={!!this.restore}
            onchange={(e) => (this.restore = e.target.checked)}
          />
          {t('scan.restore')}
        </label>
        <p className="helpText">
          {t('scan.console', { magnets: <code>php flarum homepage-blocks:tracker-sync --scan</code>, describe: <code>--describe</code> })}
        </p>
      </div>
    );
  }

  job(name, possible, unit, options = {}) {
    const job = scans[name];

    return (
      <div className="HomepageBlocks-job">
        <div className="HomepageBlocks-actions">
          <Button
            className="Button"
            icon={name === 'magnets' ? 'fas fa-search' : 'fas fa-file-alt'}
            loading={job.running}
            disabled={!possible || anyRunning()}
            onclick={() => this.start(name, options)}
          >
            {t(`scan.${name}`)}
          </Button>
          {job.running ? (
            <Button className="Button" disabled={job.stopping} onclick={() => job.stop()}>
              {t('progress.stop')}
            </Button>
          ) : null}
          {job.resumable ? (
            <Button className="Button Button--primary" disabled={!possible || anyRunning()} onclick={() => runScan(name)}>
              {t('progress.resume')}
            </Button>
          ) : null}
        </div>
        <div className="helpText">{t(`scan.${name}_help`)}</div>
        <Progress job={job} unit={unit}>
          {this.sums(name === 'magnets' ? HASHES : [], job, 'sums.')}
          {this.sums(
            TOPICS.map((state) => state + '_topics'),
            job,
            'sums.'
          )}
          {job.sums.queued ? <div className="HomepageBlocks-warn">{t('scan.queued', { count: amount(job.sums.queued) })}</div> : null}
        </Progress>
      </div>
    );
  }

  async start(name, options) {
    await runScan(name, options);

    if (scans[name].done) this.restore = false;
  }

  sums(names, job, prefix) {
    const known = names.filter((name) => job.sums[name]);

    return known.length ? (
      <div className="HomepageBlocks-progressText">
        {known.map((name) => t(prefix + name, { count: amount(job.sums[name]) })).flatMap((text, i) => (i ? [' · ', text] : [text]))}
      </div>
    ) : null;
  }
}
