import app from 'flarum/forum/app';
import RateLimitAlert from '../components/RateLimitAlert';

let shown = null;

export const limiterOn = () => !!app.forum.attribute('tryhackx-homepage-blocks.ratelimit_enabled');

export function showLimit(seconds, again) {
  if (shown !== null) app.alerts.dismiss(shown);

  const key = app.alerts.show(
    RateLimitAlert,
    {
      type: 'error',
      seconds,
      onfinish: () => {
        app.alerts.dismiss(key);
        if (shown === key) shown = null;
        if (again) again();
      },
    },
    null
  );

  shown = key;
}

/**
 * @returns {Promise<{ok?: boolean, wait?: number}>} nothing when the limit could not be asked about
 */
export async function askLimiter(filter) {
  try {
    const response = await fetch(
      app.forum.attribute('apiUrl') + '/tryhackx/homepage/points/check?' + m.buildQueryString({ action: 'search', filter }),
      {
        method: 'POST',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-CSRF-Token': app.session.csrfToken },
      }
    );
    const body = await response.json().catch(() => ({}));

    if (response.ok) return { ok: true };

    return response.status === 429 ? { wait: Math.max(1, Number(body.retry_after) || 1) } : {};
  } catch {
    return {};
  }
}
