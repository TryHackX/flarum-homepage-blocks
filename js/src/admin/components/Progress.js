import Component from 'flarum/common/Component';
import classList from 'flarum/common/utils/classList';
import { amount, t } from '../utils/settings';

export default class Progress extends Component {
  view(vnode) {
    const { job, unit } = this.attrs;
    const { processed, total, percent, waiting, stopping, running, error, done, off } = job;

    if (!job.started && !job.resumable) return null;

    return (
      <div className="HomepageBlocks-progress">
        <div className="HomepageBlocks-progressBar" role="progressbar" aria-valuenow={percent} aria-valuemin="0" aria-valuemax="100">
          <div className={classList('HomepageBlocks-progressFill', { 'is-error': error, 'is-done': done })} style={{ width: percent + '%' }} />
        </div>
        <div className="HomepageBlocks-progressText" aria-live="polite">
          {t('progress.' + unit, { processed: amount(processed), total: total === null ? '?' : amount(total) })}
        </div>
        {vnode.children}
        {waiting && !stopping ? <div className="HomepageBlocks-progressText">{t('progress.waiting', { seconds: waiting })}</div> : null}
        {stopping && running ? <div className="HomepageBlocks-warn">{t('progress.stopping')}</div> : null}
        {off ? <div className="HomepageBlocks-warn">{t('progress.off')}</div> : null}
        {error ? <div className="HomepageBlocks-err">{t('progress.error', { error })}</div> : null}
        {done ? <div className="HomepageBlocks-ok">{t('progress.done')}</div> : null}
        {job.resumable && !error && !off ? <div className="HomepageBlocks-warn">{t('progress.stopped')}</div> : null}
      </div>
    );
  }
}
