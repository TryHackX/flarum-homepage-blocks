<?php

namespace TryHackX\HomepageBlocks\Listener;

use Flarum\Discussion\Event\Deleted;
use Flarum\Discussion\Event\Renamed;
use Flarum\Discussion\Event\Started;
use Flarum\Post\Event\Revised;
use Illuminate\Contracts\Events\Dispatcher;
use Psr\Log\LoggerInterface;
use TryHackX\HomepageBlocks\Advanced\AdvancedSettings;
use TryHackX\HomepageBlocks\Meta\MetaIndexer;

class IndexDiscussionMeta
{
    public function __construct(
        private AdvancedSettings $adv,
        private MetaIndexer $indexer,
        private LoggerInterface $logger,
    ) {
    }

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(Started::class, fn (Started $e) => $this->index((int) $e->discussion->id));
        $events->listen(Renamed::class, fn (Renamed $e) => $this->index((int) $e->discussion->id));
        $events->listen(Revised::class, function (Revised $e) {
            $post = $e->post;
            $discussion = $post->discussion;
            if ($discussion && ((int) $discussion->first_post_id === (int) $post->id || (int) $post->number === 1)) {
                $this->index((int) $discussion->id);
            }
        });
        $events->listen(Deleted::class, function (Deleted $e) {
            $this->safely(fn () => $this->indexer->forget((int) $e->discussion->id));
        });
    }

    private function index(int $discussionId): void
    {
        if (! $this->adv->indexingEnabled()) {
            return;
        }
        $this->safely(fn () => $this->indexer->indexDiscussion($discussionId));
    }

    private function safely(callable $fn): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            try {
                $this->logger->warning('[tryhackx-homepage-blocks] advanced filters index: ' . $e->getMessage());
            } catch (\Throwable) {
            }
        }
    }
}
