import app from 'flarum/forum/app';

export const MOST_VIEWS = 10;

export const savedViews = () => app.session.user.preferences().tryhackxHomepageViews || [];
export const saveViews = (views) => app.session.user.savePreferences({ tryhackxHomepageViews: views }).then(() => m.redraw());
