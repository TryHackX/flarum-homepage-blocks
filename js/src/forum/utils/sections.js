import app from 'flarum/forum/app';

const KEYS = { stats: 'tryhackx_section1_collapsed', list: 'tryhackx_section2_collapsed' };
const phone = window.matchMedia('(max-width: 767.98px)');
const chosen = {};
const setting = (name) => app.forum.attribute('tryhackx-homepage-blocks.' + name);

phone.addEventListener('change', () => m.redraw());

export const isPhone = () => phone.matches;
export const usesWindow = () => isPhone() && !!setting('phone_window');

function remembered(name) {
  try {
    return localStorage.getItem(KEYS[name]);
  } catch {
    return null;
  }
}

export function isCollapsed(name) {
  if (name in chosen) return chosen[name];

  const stored = remembered(name);

  if (stored !== null) return stored === '1';
  if (isPhone() && setting('collapse_on_phone')) return name === 'stats' || !usesWindow();

  return name === 'stats' && !!setting('section1_collapsed');
}

export function toggleSection(name) {
  chosen[name] = !isCollapsed(name);

  try {
    localStorage.setItem(KEYS[name], chosen[name] ? '1' : '0');
  } catch {
    return;
  }
}
