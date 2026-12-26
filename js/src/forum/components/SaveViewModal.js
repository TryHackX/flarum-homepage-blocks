import app from 'flarum/forum/app';
import Button from 'flarum/common/components/Button';
import Form from 'flarum/common/components/Form';
import FormModal from 'flarum/common/components/FormModal';
import Stream from 'flarum/common/utils/Stream';
import { saveViews, savedViews } from '../utils/views';
import { activeFilters, toQuery } from '../utils/filters';
import { forumText } from '../../common/trans';

export default class SaveViewModal extends FormModal {
  oninit(vnode) {
    super.oninit(vnode);
    this.name = Stream(
      activeFilters(app.homepageFilters)
        .map(({ text }) => text)
        .join(', ')
        .slice(0, 40)
    );
  }

  className() {
    return 'Modal--small HomepageSaveView';
  }

  title() {
    return forumText('view_save_title');
  }

  content() {
    return (
      <div className="Modal-body">
        <Form className="Form--centered">
          <div className="Form-group">
            <label for="HomepageSaveView-name">{forumText('view_name')}</label>
            <input id="HomepageSaveView-name" className="FormControl" maxlength="40" required bidi={this.name} />
          </div>
          <div className="Form-group Form-controls">
            <Button className="Button Button--primary Button--block" type="submit" loading={this.loading} disabled={!this.name().trim()}>
              {forumText('view_save_button')}
            </Button>
          </div>
        </Form>
      </div>
    );
  }

  onsubmit(e) {
    e.preventDefault();
    this.loading = true;
    saveViews([...savedViews(), { name: this.name().trim(), query: toQuery(app.homepageFilters) }]).then(
      () => this.hide(),
      () => this.loaded()
    );
  }
}
