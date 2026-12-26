import Component from 'flarum/common/Component';
import Icon from 'flarum/common/components/Icon';
import { forumText } from '../../common/trans';

export default class DuplicateList extends Component {
  view() {
    const { topics, text } = this.attrs;

    return (
      <div className="HomepageDuplicates">
        <Icon name="fas fa-clone" />
        <span>{forumText(text)}</span>
        <ul>
          {topics.map(({ title, url }) => (
            <li>
              <a href={url} target="_blank" rel="noopener">
                {title}
              </a>
            </li>
          ))}
        </ul>
      </div>
    );
  }
}
