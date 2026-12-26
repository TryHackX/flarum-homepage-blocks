import app from 'flarum/admin/app';
import truthy from '../../common/truthy';
import { adminText } from '../../common/trans';

export const PREFIX = 'tryhackx-homepage-blocks.';

export const saved = (name) => app.data.settings[PREFIX + name];
export const isOn = (page, name) => truthy(page.setting(PREFIX + name)());
export const hasUnsaved = (page, start) => Object.keys(page.dirty()).some((key) => key.startsWith(PREFIX + start));

export const when = (timestamp) => (timestamp ? dayjs.unix(timestamp).format('lll') : '—');
export const amount = (number) => Number(number || 0).toLocaleString(app.translator.getLocale());

const SAME = {
  forbidden: 'auth',
  invalid_json: 'not_json',
  transport: 'unreachable',
  http_429: 'rate',
  describe_disabled: 'describe_off',
  invalid_secret: 'invalid_credentials',
  invalid_key_id: 'invalid_credentials',
  missing_key_id: 'missing_credentials',
};
const KNOWN = [
  'auth',
  'unreachable',
  'redirect',
  'not_json',
  'private_address',
  'curl_missing',
  'rate',
  'http',
  'empty_hosts',
  'queue',
  'invalid_url',
  'insecure_url',
  'missing_credentials',
  'invalid_credentials',
  'secret_for_other_host',
  'describe_off',
  'describe_enabled',
  'withdraw_unsupported',
  'not_configured',
  'unsupported',
  'not_found',
  'paced',
  'network',
];

export function errorText(code, detail = '') {
  const [name, ...rest] = String(code || 'network').split(':');
  const extra = detail || rest.join(':').trim();
  const found = SAME[name] || (/^http_\d/.test(name) ? 'http' : name);
  const text = KNOWN.includes(found) ? app.translator.trans(`${PREFIX}lib.tracker_error.${found}`, {}, true) : String(code);
  const more = found === 'http' && !extra ? name.replace('http_', '') : extra;

  return more ? `${text} (${more})` : text;
}

export const t = adminText;
