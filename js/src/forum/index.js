import app from 'flarum/forum/app';
import { extend, override } from 'flarum/common/extend';
import IndexPage from 'flarum/forum/components/IndexPage';
import FilterBar from './components/FilterBar';
import FilterChips from './components/FilterChips';
import ListTools from './components/ListTools';
import PhoneFilters from './components/PhoneFilters';
import Section from './components/Section';
import TrackerInfo, { hasTrackerInfo } from './components/TrackerInfo';
import TrackerStats from './components/TrackerStats';
import listState, { barOn } from './utils/listState';
import topicParts from './utils/topicParts';
import { applyFilters } from './utils/apply';
import { activeFilters } from './utils/filters';
import { hasStats } from './utils/stats';
import { isCollapsed, usesWindow } from './utils/sections';
import { libText } from '../common/trans';

const setting = (name) => app.forum.attribute('tryhackx-homepage-blocks.' + name);

function applyTheme() {
  const mode = setting('theme_mode');

  ['light', 'dark'].forEach((name) => document.documentElement.classList.toggle('HomepageBlocks--' + name, mode === name));
}

app.initializers.add('tryhackx-homepage-blocks', () => {
  listState();
  topicParts();

  extend(IndexPage.prototype, 'oninit', applyTheme);

  override(IndexPage.prototype, 'hero', function (original) {
    return setting('hide_hero') && !app.currentTag?.() ? null : original();
  });

  extend(IndexPage.prototype, 'viewItems', function (items) {
    if (barOn() && !isCollapsed('list') && items.has('sort')) items.remove('sort');
  });

  extend(IndexPage.prototype, 'contentItems', function (items) {
    if (setting('section1_enabled') && (hasTrackerInfo() || hasStats())) {
      items.add(
        'homepage-main-block',
        <Section name="stats" title={setting('section1_title') || libText('section1_title')}>
          {hasTrackerInfo() ? <TrackerInfo /> : null}
          {hasTrackerInfo() && hasStats() ? <div className="HomepageSection-divider" /> : null}
          {hasStats() ? <TrackerStats /> : null}
        </Section>,
        200
      );
    }

    if (barOn()) {
      const state = app.homepageFilters;

      items.add(
        'homepage-section-header',
        <Section
          name="list"
          title={setting('section2_title') || libText('section2_title')}
          badge={activeFilters(state).length || null}
          summary={<FilterChips state={state} />}
        >
          {usesWindow() ? (
            <PhoneFilters />
          ) : (
            <FilterBar state={state} onchange={() => applyFilters()}>
              <ListTools />
            </FilterBar>
          )}
        </Section>,
        150
      );
    }
  });
});
