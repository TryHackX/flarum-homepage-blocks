import app from 'flarum/forum/app';
import { advConfig } from './advanced';
import { forumText } from '../../common/trans';

export const CHOICES = {
  quality: ['2160p', '1440p', '1080p', '720p', '576p', '480p'],
  source: ['remux', 'bluray', 'web', 'hdtv', 'dvd', 'cam'],
};

export function choiceName(id, value) {
  if (id === 'quality') return value === '2160p' ? '2160p (4K)' : value;
  if (id === 'source') return forumText('source_' + value);
  if (value === 'multi') return forumText('language_multi');

  try {
    const name = new Intl.DisplayNames([app.translator.getLocale() || 'en'], { type: 'language' }).of(value);

    return name && name !== value ? name.charAt(0).toUpperCase() + name.slice(1) : value.toUpperCase();
  } catch {
    return value.toUpperCase();
  }
}

/**
 * @returns {Array<string>} values of the field to choose from; languages are those of the panel, then any other found in the topics
 */
export function choicesOf(id, facet) {
  return CHOICES[id] || [...new Set([...advConfig().languages, ...Object.keys(facet?.counts || {})])];
}
