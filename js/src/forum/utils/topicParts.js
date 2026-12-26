import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import CommentPost from 'flarum/forum/components/CommentPost';
import DuplicateList from '../components/DuplicateList';
import DuplicateNotice from '../components/DuplicateNotice';
import PostTracker from '../components/PostTracker';
import TopicData from '../components/TopicData';

export default function topicParts() {
  extend(CommentPost.prototype, 'footerItems', function (items) {
    const { post } = this.attrs;
    const hashes = post.attribute('homepageTracker');
    const discussion = post.number() === 1 && !post.isHidden() ? post.discussion() : null;

    if (hashes?.length) items.add('homepageTracker', <PostTracker hashes={hashes} />, -20);
    if (discussion?.attribute('homepageDuplicates')?.length) {
      items.add('homepageDuplicates', <DuplicateList topics={discussion.attribute('homepageDuplicates')} text="duplicate_topic" />, -21);
    }
    if (discussion && discussion.attribute('homepageData') !== undefined)
      items.add('homepageData', <TopicData discussion={discussion} post={post} />, -22);
  });

  extend('flarum/forum/components/ComposerBody', 'headerItems', function (items) {
    if (!app.session.user || !app.forum.attribute('tryhackx-homepage-blocks.duplicates_enabled')) return;

    const discussion = this.attrs.discussion || this.attrs.post?.discussion();

    items.add('homepageDuplicates', <DuplicateNotice content={this.composer.fields.content()} except={discussion ? discussion.id() : null} />, -100);
  });
}
