import app from 'flarum/forum/app';
import humanSize from '../../common/humanSize';
import { choiceName } from './choices';
import { forumText } from '../../common/trans';

/**
 * @returns {Array<{text: string, manual: boolean}>} what the forum read from the topic, ready to show
 */
export function shownValues({ values, manual }) {
  const shown = [];
  const add = (text, ...names) => shown.push({ text, manual: names.some((name) => manual.includes(name)) });
  const { is_series: series, year_start: from, year_end: to } = values;

  if (series !== null) add(forumText(series ? 'data_series' : 'data_movie'), 'is_series');
  if (from) add(to && to !== from ? `${from}–${to}` : String(from), 'year_start', 'year_end');
  if (values.size_bytes) add(humanSize(values.size_bytes, app.translator.getLocale()), 'size_bytes');
  if (values.quality) add(choiceName('quality', values.quality), 'quality');
  if (values.source) add(choiceName('source', values.source), 'source');
  if (values.video) add(choiceName('video', values.video), 'video');
  if (values.language)
    add(
      values.language
        .split(',')
        .map((code) => choiceName('language', code))
        .join(', '),
      'language'
    );
  if (values.seasons) add(forumText('data_seasons', { count: values.seasons }), 'seasons');
  if (values.episodes) add(forumText('data_episodes', { count: values.episodes }), 'episodes');
  if (values.duration_min) add(forumText('data_minutes', { count: values.duration_min }), 'duration_min');

  return shown;
}
