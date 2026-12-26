import app from 'flarum/admin/app';
import Extend from 'flarum/common/extenders';
import LinkButton from 'flarum/common/components/LinkButton';
import ConnectionTest from './components/ConnectionTest';
import FilterSwitches from './components/FilterSwitches';
import IndexPanel from './components/IndexPanel';
import ScanPanel from './components/ScanPanel';
import SecretField from './components/SecretField';
import SyncState from './components/SyncState';
import { PREFIX, t } from './utils/settings';
import { libText } from '../common/trans';

const README = 'https://github.com/TryHackX/flarum-homepage-blocks#support-the-project';
const known = (key) => PREFIX + 'admin.' + key in app.translator.translations;
const optional = (key) => (known(key) ? t(key) : undefined);

const tab = (id, icon) => () => ({ id, icon, label: t('tabs.' + id) });
const section = (id, parent) => () => ({ id, tab: parent, label: t('sections.' + id), description: optional(`sections.${id}_help`) });

/**
 * @param {string|null} requires name of the switch without which the setting changes nothing
 */
const setting =
  (name, section, build = () => ({ type: 'boolean' }), requires = null) =>
  () => {
    const { type, ...more } = build(name);

    return {
      setting: PREFIX + name,
      section,
      label: t('settings.' + name),
      help: optional(`settings.${name}_help`),
      ...(requires ? { type: PREFIX + 'depends', as: type, requires: PREFIX + requires } : { type }),
      ...more,
    };
  };

const number = (min, max, placeholder, step) => () => ({ type: 'number', min, max, placeholder, step });
const text = (placeholder) => () => ({ type: 'text', placeholder: placeholder?.() });
const area = (rows, placeholder) => () => ({ type: 'textarea', rows, placeholder });
const select = (values) => (name) => ({
  type: 'select',
  options: Object.fromEntries(values.map((value) => [value, t(`settings.${name}_${value}`)])),
});
const custom = (type) => () => ({ type: PREFIX + type });
const rule = (name) => ({ type: 'text', placeholder: app.data.homepageBlocks?.defaults?.[name.replace('meta_', '')], maxlength: 600 });
const words = (name) => ({ ...rule(name), type: 'textarea', rows: 6, maxlength: 2000 });
const LABELS = ['size_labels', 'kind_labels', 'series_values', 'other_values', 'seasons_labels', 'episodes_labels', 'year_labels', 'duration_labels'];

const component = (Part) =>
  function () {
    return <Part page={this} />;
  };

const admin = new Extend.Admin()
  .tab(tab('look', 'fas fa-palette'), 50)
  .tab(tab('more', 'fas fa-sliders-h'), 40)
  .tab(tab('tracker', 'fas fa-chart-bar'), 30)
  .tab(tab('limits', 'fas fa-tachometer-alt'), 20)
  .tab(tab('sync', 'fas fa-exchange-alt'), 10)

  .section(section('blocks', 'look'), 50)
  .section(section('bar', 'look'), 40)
  .section(section('people', 'look'), 30)
  .section(section('switches', 'more'), 50)
  .section(section('index', 'more'), 40)
  .section(section('reading', 'more'), 30)
  .section(section('addresses', 'tracker'), 50)
  .section(section('stats', 'tracker'), 40)
  .section(section('search', 'limits'), 50)
  .section(section('length', 'limits'), 40)
  .section(section('connection', 'sync'), 50)
  .section(section('sent', 'sync'), 40)
  .section(section('state', 'sync'), 30)
  .section(section('scan', 'sync'), 20)

  .setting(setting('section1_enabled', 'blocks'))
  .setting(
    setting(
      'section1_title',
      'blocks',
      text(() => libText('section1_title')),
      'section1_enabled'
    )
  )
  .setting(setting('section1_collapsed', 'blocks', undefined, 'section1_enabled'))
  .setting(setting('section2_enabled', 'blocks'))
  .setting(
    setting(
      'section2_title',
      'blocks',
      text(() => libText('section2_title')),
      'section2_enabled'
    )
  )
  .setting(setting('collapse_on_phone', 'blocks'))
  .setting(setting('phone_window', 'blocks', undefined, 'section2_enabled'))
  .setting(setting('hide_hero', 'blocks'))
  .setting(setting('style', 'blocks', select(['fitted', 'original'])))
  .setting(setting('theme_mode', 'blocks', select(['auto', 'light', 'dark'])))

  .setting(setting('show_tag_count', 'bar'))
  .setting(setting('show_only_used_tags', 'bar'))
  .setting(
    setting(
      'category_label',
      'bar',
      text(() => libText('category'))
    )
  )
  .setting(
    setting(
      'resolution_label',
      'bar',
      text(() => libText('resolution'))
    )
  )
  .setting(setting('tag_groups', 'bar', custom('tag-groups')))

  .setting(setting('saved_views', 'people'))
  .setting(setting('feed_enabled', 'people'))
  .setting(setting('duplicates_enabled', 'people'))
  .setting(setting('corrections_enabled', 'people'))

  .setting(setting('adv_enabled', 'switches'))
  .customSetting(component(FilterSwitches), undefined, 'switches')
  .setting(setting('adv_type_placement', 'switches', select(['button', 'main', 'panel']), 'adv_f_type'))
  .setting(
    setting(
      'adv_type_label',
      'switches',
      text(() => libText('type')),
      'adv_f_type'
    )
  )
  .setting(setting('adv_sort_size', 'switches', undefined, 'adv_enabled'))
  .setting(setting('adv_sort_year', 'switches', undefined, 'adv_enabled'))
  .setting(setting('adv_open_default', 'switches', undefined, 'adv_enabled'))
  .customSetting(component(IndexPanel), undefined, 'index')
  .setting(setting('meta_size_sources', 'reading', custom('size-sources'), 'adv_enabled'))
  .setting(setting('meta_size_units', 'reading', select(['binary', 'decimal']), 'adv_enabled'))
  .setting(setting('meta_series_from_counts', 'reading', undefined, 'adv_enabled'))
  .setting(setting('meta_series_from_pattern', 'reading', undefined, 'adv_enabled'))
  .setting(setting('meta_seasons_from_pattern', 'reading', undefined, 'adv_enabled'));

LABELS.forEach((name) => admin.setting(setting('meta_' + name, 'reading', rule, 'adv_enabled')));

admin
  .setting(setting('meta_language_words', 'reading', words, 'adv_enabled'))

  .setting(setting('tracker_message', 'addresses', text()))
  .setting(setting('tracker_sub_message', 'addresses', text()))
  .setting(setting('tracker_urls', 'addresses', area(3, 'udp://tracker.example.org:6969/announce')))
  .setting(setting('stats_enabled', 'stats'))
  .setting(
    setting(
      'stats_title',
      'stats',
      text(() => libText('stats_title'))
    )
  )
  .setting(setting('external_stats_enabled', 'stats'))
  .setting(
    setting(
      'external_stats_native_url',
      'stats',
      text(() => 'http://203.0.113.10:6969/stats?mode=everything'),
      'external_stats_enabled'
    )
  )
  .setting(setting('external_stats_refresh', 'stats', number(5, 3600, '30'), 'external_stats_enabled'))
  .setting(setting('external_stats_cache_ttl', 'stats', number(1, 3600, '30'), 'external_stats_enabled'))
  .setting(setting('external_stats_max_time', 'stats', number(1, 120, '30'), 'external_stats_enabled'))

  .setting(setting('search_debounce_ms', 'search', number(100, 5000, '900', 50)))
  .setting(setting('ratelimit_enabled', 'search'))
  .setting(setting('ratelimit_start', 'search', number(0, 10000, '40', 'any'), 'ratelimit_enabled'))
  .setting(setting('ratelimit_refill_amount', 'search', number(0, 10000, '1', 'any'), 'ratelimit_enabled'))
  .setting(setting('ratelimit_refill_seconds', 'search', number(1, 86400, '3'), 'ratelimit_enabled'))
  .setting(setting('ratelimit_cost_search', 'search', number(0, 10000, '3', 'any'), 'ratelimit_enabled'))
  .setting(setting('ratelimit_guest_extra', 'search', number(0, 10000, '1', 'any'), 'ratelimit_enabled'))
  .setting(setting('ratelimit_block_seconds', 'search', number(1, 86400, '60'), 'ratelimit_enabled'))
  .setting(setting('ratelimit_block_reset', 'search', select(['full', 'empty']), 'ratelimit_enabled'))
  .setting(setting('title_length_enabled', 'length'))
  .setting(setting('title_min_length', 'length', number(1, 200, '3'), 'title_length_enabled'))
  .setting(setting('title_max_length', 'length', number(1, 200, '200'), 'title_length_enabled'))
  .setting(setting('content_length_enabled', 'length'))
  .setting(setting('content_min_length', 'length', number(0, 16000000, '1'), 'content_length_enabled'))
  .setting(setting('content_max_length', 'length', number(1, 16000000, '500000'), 'content_length_enabled'))

  .setting(setting('whitelist_sync_enabled', 'connection'))
  .setting(
    setting(
      'whitelist_api_url',
      'connection',
      text(() => 'https://tracker.example.org'),
      'whitelist_sync_enabled'
    )
  )
  .setting(
    setting(
      'whitelist_api_key_id',
      'connection',
      () => ({ type: 'text', placeholder: '0123456789abcdef', maxlength: 64, autocomplete: 'off' }),
      'whitelist_sync_enabled'
    )
  )
  .customSetting(component(SecretField), undefined, 'connection')
  .customSetting(component(ConnectionTest), undefined, 'connection')
  .setting(setting('whitelist_timeout_seconds', 'connection', number(1, 10, '3'), 'whitelist_sync_enabled'))
  .setting(setting('tracker_mail', 'connection', undefined, 'whitelist_sync_enabled'))
  .setting(setting('whitelist_describe_enabled', 'sent', undefined, 'whitelist_sync_enabled'))
  .setting(setting('whitelist_audience', 'sent', select(['guests', 'members']), 'whitelist_sync_enabled'))
  .setting(setting('whitelist_image_copy', 'sent', undefined, 'whitelist_describe_enabled'))
  .setting(setting('whitelist_require_tracker', 'sent', undefined, 'whitelist_sync_enabled'))
  .setting(
    setting(
      'whitelist_tracker_hosts',
      'sent',
      text(() => 'tracker.example.org, 203.0.113.10'),
      'whitelist_require_tracker'
    )
  )
  .setting(setting('whitelist_detect_bare_hashes', 'sent', undefined, 'whitelist_sync_enabled'))
  .customSetting(component(SyncState), undefined, 'state')
  .customSetting(component(ScanPanel), undefined, 'scan')

  .customSetting(
    () => (
      <LinkButton className="Button HomepageBlocks-support" icon="fas fa-heart" href={README} external={true} target="_blank">
        {t('support')}
      </LinkButton>
    ),
    undefined,
    'people'
  )

  .permission(() => ({ icon: 'fas fa-magnet', permission: PREFIX + 'trackerSubmit', label: t('permissions.submit') }), 'start', 40)
  .permission(() => ({ icon: 'fas fa-table-list', permission: PREFIX + 'correctData', label: t('permissions.correct') }), 'moderate', 40);

export default [admin];
