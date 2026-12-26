import app from 'flarum/admin/app';
import { extend } from 'flarum/common/extend';
import AlertWidget from 'flarum/admin/components/AlertWidget';
import DashboardPage from 'flarum/admin/components/DashboardPage';
import FormGroup from 'flarum/common/components/FormGroup';
import Link from 'flarum/common/components/Link';
import SizeSources from './components/SizeSources';
import TagGroups from './components/TagGroups';
import truthy from '../common/truthy';
import { PREFIX, errorText, t, when } from './utils/settings';

export { default as extend } from './extend';

app.initializers.add('tryhackx-homepage-blocks', () => {
  extend(FormGroup.prototype, 'customFieldComponents', (items) => {
    items.add(PREFIX + 'tag-groups', (attrs) => <TagGroups {...attrs} />);
    items.add(PREFIX + 'size-sources', (attrs) => <SizeSources {...attrs} />);
    items.add(PREFIX + 'depends', ({ as, requires, bidi, ...attrs }) => (
      <div className="HomepageBlocks-depends" inert={!truthy(attrs.getSetting(requires)())}>
        <FormGroup {...attrs} type={as} />
      </div>
    ));
  });

  extend('flarum/admin/components/ResetExtensionSettingsModal', 'content', function (content) {
    if (this.attrs.extensionId === 'tryhackx-homepage-blocks') content.children.splice(1, 0, <p>{t('reset_note')}</p>);
  });

  extend(DashboardPage.prototype, 'availableWidgets', (items) => {
    const { trouble } = app.data.homepageBlocks || {};

    if (!trouble) return;

    const link = (
      <Link className="Button Button--link" href={app.route('extension', { id: 'tryhackx-homepage-blocks', tab: 'sync' })}>
        {t('trouble_open')}
      </Link>
    );

    items.add(
      'tryhackx-homepage-blocks',
      <AlertWidget alert={{ type: 'warning', dismissible: false, title: t('trouble_title'), icon: 'fas fa-exchange-alt', controls: [link] }}>
        {t('state.trouble', { since: when(trouble.since), reason: errorText(trouble.code) })}
      </AlertWidget>,
      92
    );
  });
});
