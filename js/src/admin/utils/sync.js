import app from 'flarum/admin/app';
import Batches from './batches';

const COUNTERS = ['hashes_found', 'skipped_no_tracker', 'skipped_no_right', 'added', 'exists', 'pending', 'banned', 'invalid', 'queued'];
const SCAN = '/tryhackx/homepage/whitelist/scan';

export const scans = {
  magnets: new Batches({ url: SCAN, counters: COUNTERS }),
  describe: new Batches({ url: SCAN, body: () => ({ mode: 'describe' }), counters: COUNTERS }),
  check: new Batches({ url: SCAN, body: () => ({ mode: 'check' }), counters: COUNTERS }),
  withdraw: new Batches({ url: SCAN, body: () => ({ mode: 'withdraw' }), counters: COUNTERS }),
};

export const anyRunning = () => Object.values(scans).some(({ running }) => running);

export const sync = { status: null, loading: false, failed: false };

export async function loadSync(params = {}) {
  if (sync.loading) return;

  sync.loading = true;

  try {
    sync.status = await app.request({
      method: 'GET',
      url: app.forum.attribute('apiUrl') + '/tryhackx/homepage/whitelist/status',
      params,
      errorHandler: () => {},
    });
    sync.failed = false;

    const { scan } = sync.status;

    if (scan && !anyRunning() && !scans[scan.mode].started)
      scans[scan.mode].reset({ cursor: scan.cursor, processed: scan.processed, total: scan.total });
  } catch {
    sync.failed = true;
  }

  sync.loading = false;
  m.redraw();
}
