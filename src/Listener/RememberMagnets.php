<?php

namespace TryHackX\HomepageBlocks\Listener;

use Flarum\Post\CommentPost;
use Flarum\Post\Event\Posted;
use Flarum\Post\Event\Revised;
use Illuminate\Contracts\Events\Dispatcher;
use Psr\Log\LoggerInterface;
use TryHackX\HomepageBlocks\Service\ForumMagnets;

class RememberMagnets
{
    public function __construct(protected ForumMagnets $magnets, protected LoggerInterface $logger)
    {
    }

    public function subscribe(Dispatcher $events): void
    {
        $events->listen([Posted::class, Revised::class], [$this, 'handle']);
    }

    public function handle(Posted|Revised $event): void
    {
        if (! $event->post instanceof CommentPost || ! $this->magnets->enabled()) {
            return;
        }

        try {
            $this->magnets->remember($event->post);
        } catch (\Throwable $e) {
            $this->logger->warning('[tryhackx-homepage-blocks] list of magnets: '.$e->getMessage());
        }
    }
}
