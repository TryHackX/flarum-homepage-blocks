import app from 'flarum/forum/app';
import IndexPage from 'flarum/forum/components/IndexPage';
import { libText } from '../../common/trans';

const isPrimary = (tag) => tag.position() !== null && tag.position() !== undefined;
const byName = (a, b) => a.name().localeCompare(b.name());

/**
 * @returns {Array<{key: string, label: string, tags: Array}>} the lists of tags of the filter bar
 */
export function tagLists() {
  const tags = app.store.all('tags').filter((tag) => !tag.isChild());
  const groups = (app.forum.attribute('tryhackxHomepageTagGroups') || []).map(({ key, name, tags: ids }) => ({
    key,
    label: name,
    tags: tags.filter((tag) => ids.includes(Number(tag.id()))),
  }));
  const free = tags.filter((tag) => !groups.some((group) => group.tags.includes(tag)));
  const label = (name) => app.forum.attribute(`tryhackx-homepage-blocks.${name}_label`) || libText(name);

  return [
    { key: 'category', label: label('category'), tags: free.filter(isPrimary) },
    ...groups,
    { key: 'resolution', label: label('resolution'), tags: free.filter((tag) => !isPrimary(tag)) },
  ]
    .map((list) => ({ ...list, tags: list.tags.sort(byName) }))
    .filter((list) => list.tags.length);
}

const find = (list, slug) => list.tags.find((tag) => tag.slug().toLowerCase() === String(slug).toLowerCase());

export const tagIn = (list, slugs) => slugs.map((slug) => find(list, slug)).find(Boolean);
export const listKey = (slug) => tagLists().find((list) => find(list, slug))?.key;

export function pickTag(state, list, slug) {
  state.tags = state.tags.filter((one) => !find(list, one)).concat(slug || []);
}

export function pageTag() {
  const slug = app.current.matches(IndexPage) ? m.route.param('tags') : null;

  return slug === undefined || slug === null ? null : String(slug);
}

/**
 * @returns {Array<string>} tags of the list; the tag of an open tag page replaces a choice from the same list
 */
export function tagsAskedFor(slugs, page) {
  const fixed = page ? listKey(page) : undefined;

  return [...new Set([...(page ? [page] : []), ...slugs.filter((slug) => !fixed || listKey(slug) !== fixed)])];
}

let loading = null;

/**
 * @returns {Promise<void>} settled when every tag is known, or cannot be
 */
export function loadAllTags() {
  loading ??= app.tagList
    ? app.tagList.load(['parent']).then(
        () => m.redraw(),
        () => (loading = null)
      )
    : Promise.resolve();

  return loading;
}
