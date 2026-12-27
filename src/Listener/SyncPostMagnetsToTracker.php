<?php

namespace TryHackX\HomepageBlocks\Listener;

use Flarum\Discussion\Discussion;
use Flarum\Discussion\Event\Deleted as DiscussionDeleted;
use Flarum\Discussion\Event\Deleting as DiscussionDeleting;
use Flarum\Discussion\Event\Hidden as DiscussionHidden;
use Flarum\Discussion\Event\Restored as DiscussionRestored;
use Flarum\Post\CommentPost;
use Flarum\Post\Event\Deleted as PostDeleted;
use Flarum\Post\Event\Hidden as PostHidden;
use Flarum\Post\Event\Posted;
use Flarum\Post\Event\Restored as PostRestored;
use Flarum\Post\Event\Revised;
use Flarum\Settings\Event\Saved;
use Flarum\User\Event\Deleted as UserDeleted;
use Flarum\User\Event\Deleting as UserDeleting;
use Flarum\User\Event\Renamed as UserRenamed;
use Illuminate\Contracts\Events\Dispatcher;
use Psr\Log\LoggerInterface;
use TryHackX\HomepageBlocks\Http\TrackerWhitelistClient;
use TryHackX\HomepageBlocks\Service\MagnetExtractor;
use TryHackX\HomepageBlocks\Service\MagnetSender;
use TryHackX\HomepageBlocks\Service\PostSource;
use TryHackX\HomepageBlocks\Service\SentTopics;
use TryHackX\HomepageBlocks\Service\TopicSync;
use TryHackX\HomepageBlocks\Service\TrackerHashes;
use TryHackX\HomepageBlocks\Service\TrackerQueue;
use TryHackX\HomepageBlocks\Service\TrackerSync;

class SyncPostMagnetsToTracker
{
    private const DISCUSSION_EVENTS = [
        'Flarum\Tags\Event\DiscussionWasTagged',
        'FoF\Byobu\Events\RecipientsChanged',
        'FoF\Byobu\Events\DiscussionMadePublic',
        'FoF\Byobu\Events\RemovedSelf',
        'FoF\Byobu\Events\AllRecipientsLeft',
    ];

    private static bool $loggedThisRequest = false;

    private array $leaving = [];

    public function __construct(
        private TrackerWhitelistClient $client,
        private TrackerQueue $queue,
        private TrackerSync $sync,
        private TopicSync $topics,
        private MagnetSender $magnets,
        private LoggerInterface $logger,
        private SentTopics $sent,
        private TrackerHashes $hashes,
    ) {
    }

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(Posted::class, [$this, 'handle']);
        $events->listen(Revised::class, [$this, 'handle']);
        $events->listen(PostRestored::class, [$this, 'handle']);
        if (class_exists('Flarum\Approval\Event\PostWasApproved')) {
            $events->listen('Flarum\Approval\Event\PostWasApproved', [$this, 'handle']);
        }
        $events->listen(PostHidden::class, [$this, 'postHidden']);
        $events->listen(PostDeleted::class, [$this, 'postDeleted']);
        $events->listen(DiscussionHidden::class, [$this, 'discussionHidden']);
        $events->listen(DiscussionDeleted::class, [$this, 'discussionHidden']);
        $events->listen(DiscussionDeleting::class, [$this, 'discussionDeleting']);
        $events->listen(DiscussionRestored::class, [$this, 'discussionChanged']);
        foreach (self::DISCUSSION_EVENTS as $class) {
            if (class_exists($class)) $events->listen($class, [$this, 'discussionChanged']);
        }
        $events->listen(Saved::class, [$this, 'settingsSaved']);
        $events->listen(UserDeleting::class, fn (UserDeleting $e) => $this->safely(fn () => $this->leaving = $this->client->isEnabled() ? $this->sent->ofUser((int) $e->user->id) : []));
        $events->listen(UserDeleted::class, fn () => $this->describeAgain($this->leaving));
        $events->listen(UserRenamed::class, fn (UserRenamed $e) => $this->describeAgain($this->sent->ofUser((int) $e->user->id)));
    }

    public function handle(object $event): void
    {
        $this->safely(function () use ($event) {
            $post = $event->post ?? null;
            if (!$post instanceof CommentPost || !$this->client->isEnabled()) return;
            if (!$this->isFirstPost($post) && !MagnetExtractor::extract(PostSource::raw($post), $this->client->detectBareHashes())) return;
            $approved = is_a($event, 'Flarum\Approval\Event\PostWasApproved') && $this->isFirstPost($post);
            $this->queue->enqueue((int) $post->discussion_id, $approved ? TrackerQueue::ALL : TrackerQueue::POST, (int) $post->id);
            $this->sync->schedule();
        });
        if ($event instanceof Revised) $this->safely(fn () => $this->editedOut($event));
    }

    public function postHidden(PostHidden $event): void
    {
        $this->safely(function () use ($event) {
            if (!$this->client->isEnabled() || !$this->isFirstPost($event->post)) return;
            $this->queue->enqueue((int) $event->post->discussion_id, TrackerQueue::DESCRIBE);
            $this->sync->schedule();
        });
        $this->safely(fn () => $this->lookFor($this->gone($event->post)));
    }

    public function postDeleted(PostDeleted $event): void
    {
        $this->safely(function () use ($event) {
            $post = $event->post;
            if (!$post instanceof CommentPost || !$this->client->isEnabled() || !$this->isFirstPost($post)) return;
            $this->topics->rememberFirstPost((int) $post->discussion_id, $post);
            $this->queue->enqueue((int) $post->discussion_id, TrackerQueue::DESCRIBE);
            $this->sync->schedule();
        });
        $this->safely(fn () => $this->lookFor($this->gone($event->post)));
    }

    public function discussionDeleting(DiscussionDeleting $event): void
    {
        $this->safely(function () use ($event) {
            $discussion = $event->discussion;
            if (!$this->client->isEnabled() || !$discussion->exists) return;
            $first = $discussion->first_post_id
                ? CommentPost::query()->where('posts.type', 'comment')->whereKey($discussion->first_post_id)->first()
                : null;
            $this->topics->rememberFirstPost((int) $discussion->id, $first);
            $this->queue->enqueue((int) $discussion->id, TrackerQueue::DESCRIBE);
        });
        $this->safely(fn () => $this->goneTopic($event->discussion));
    }

    public function discussionHidden(object $event): void
    {
        if ($event instanceof DiscussionHidden) $this->safely(fn () => $this->goneTopic($event->discussion));
        $this->enqueueDiscussion($event->discussion ?? null, TrackerQueue::DESCRIBE);
    }

    public function discussionChanged(object $event): void
    {
        $this->enqueueDiscussion($event->discussion ?? null, TrackerQueue::ALL);
    }

    public function settingsSaved(Saved $event): void
    {
        $this->safely(function () use ($event) {
            $prefix = TrackerWhitelistClient::S . '.whitelist_';
            $keys = array_keys($event->settings);
            if (array_intersect($keys, [$prefix . 'api_url', $prefix . 'api_key_id'])) $this->sync->forgetConsent();
            if (in_array($prefix . 'api_url', $keys, true)) {
                $this->client->forgetTracker();
                $this->sent->forgetFingerprints();
            }
            if (!array_intersect($keys, [$prefix . 'image_copy', $prefix . 'sync_enabled', $prefix . 'api_url', $prefix . 'api_key_id', $prefix . 'audience'])) return;
            $this->sync->schedule();
        });
    }

    private function lookFor(bool $removed): void
    {
        if ($removed) $this->sync->schedule();
    }

    private function gone(mixed $post): bool
    {
        if (!$post instanceof CommentPost || !$this->client->isEnabled() || !empty($post->is_private) || !empty($post->is_approved_silently)) return false;
        $hashes = $this->magnets->hashesIn(PostSource::raw($post));
        $this->hashes->removed((int) $post->discussion_id, (int) $post->id, $hashes);
        return $hashes !== [];
    }

    private function editedOut(Revised $event): void
    {
        $post = $event->post;
        if (!$this->client->isEnabled() || $post->hidden_at !== null || !empty($post->is_private)) return;
        $hashes = array_diff($this->magnets->hashesIn($event->oldContent), $this->magnets->hashesIn((string) $post->content));
        $this->hashes->removed((int) $post->discussion_id, (int) $post->id, $hashes);
        $this->lookFor($hashes !== []);
    }

    private function goneTopic(Discussion $discussion): void
    {
        if (!$this->client->isEnabled() || !empty($discussion->is_private)) return;
        CommentPost::query()->where('posts.type', 'comment')->where('discussion_id', $discussion->id)->whereNull('hidden_at')
            ->chunkById(50, function ($posts) {
                foreach ($posts as $post) $this->gone($post);
            }, 'posts.id', 'id');
    }

    private function describeAgain(array $discussionIds): void
    {
        $this->safely(function () use ($discussionIds) {
            if (!$discussionIds || !$this->client->isEnabled()) return;
            foreach ($discussionIds as $id) $this->queue->enqueue($id, TrackerQueue::DESCRIBE);
            $this->sync->schedule();
        });
    }

    private function enqueueDiscussion(mixed $discussion, string $reason): void
    {
        $this->safely(function () use ($discussion, $reason) {
            if (!$discussion instanceof Discussion || !$this->client->isEnabled()) return;
            $this->queue->enqueue((int) $discussion->id, $reason);
            $this->sync->schedule();
        });
    }

    private function isFirstPost(CommentPost $post): bool
    {
        if ($post->number !== null && (int) $post->number === 1) return true;
        $firstPostId = $post->discussion?->first_post_id;
        return $firstPostId === null || (int) $firstPostId === (int) $post->id;
    }

    private function safely(callable $fn): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            $this->logOnce('whitelist sync error: ' . $e->getMessage());
        }
    }

    private function logOnce(string $message): void
    {
        if (self::$loggedThisRequest) return;
        self::$loggedThisRequest = true;
        try { $this->logger->warning('[tryhackx-homepage-blocks] ' . $message); } catch (\Throwable $ignored) {}
    }
}
