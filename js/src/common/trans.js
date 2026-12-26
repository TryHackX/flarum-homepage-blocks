import app from 'flarum/common/app';

const PREFIX = 'tryhackx-homepage-blocks.';

export const forumText = (key, params) => app.translator.trans(PREFIX + 'forum.' + key, params, true);
export const libText = (key, params) => app.translator.trans(PREFIX + 'lib.' + key, params, true);
export const adminText = (key, params) => app.translator.trans(PREFIX + 'admin.' + key, params);
