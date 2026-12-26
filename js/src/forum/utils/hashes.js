const MAGNET = /btih:([a-f0-9]{40}|[a-z2-7]{32})(?![a-z0-9])/gi;
const MOST = 20;

export function hashesIn(text) {
  return [...new Set([...String(text || '').matchAll(MAGNET)].map(([, hash]) => hash.toLowerCase()))].slice(0, MOST);
}
