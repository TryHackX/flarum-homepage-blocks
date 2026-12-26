<?php

namespace TryHackX\HomepageBlocks\Provider;

use Flarum\Foundation\AbstractServiceProvider;
use Flarum\Foundation\Paths;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\FileStore as IlluminateFileStore;
use Illuminate\Cache\NullStore;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository;
use Psr\Log\LoggerInterface;
use TryHackX\HomepageBlocks\Api\FieldLengthModifier;
use TryHackX\HomepageBlocks\Cache\CacheStore;
use TryHackX\HomepageBlocks\Cache\FileStore;
use TryHackX\HomepageBlocks\Cache\Store;
use TryHackX\HomepageBlocks\Http\TrackerWhitelistClient;
use TryHackX\HomepageBlocks\Service\MagnetSender;
use TryHackX\HomepageBlocks\Service\PostTrackerState;
use TryHackX\HomepageBlocks\Service\SentTopics;
use TryHackX\HomepageBlocks\Service\SubmitRight;
use TryHackX\HomepageBlocks\Service\TrackerHashes;
use TryHackX\HomepageBlocks\Service\TrackerQueue;
use TryHackX\HomepageBlocks\Service\TrackerSync;
use TryHackX\HomepageBlocks\Service\VisiblePosts;

class StoreProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(FieldLengthModifier::class);
        $this->container->singleton(TrackerWhitelistClient::class);
        $this->container->singleton(VisiblePosts::class);
        $this->container->singleton(MagnetSender::class);
        $this->container->singleton(TrackerQueue::class);
        $this->container->singleton(SentTopics::class);
        $this->container->singleton(TrackerHashes::class);
        $this->container->singleton(TrackerSync::class);
        $this->container->singleton(PostTrackerState::class);
        $this->container->singleton(SubmitRight::class);

        $this->container->singleton(Store::class, function ($container) {
            $fileStore = fn () => new FileStore($container->make(Paths::class), $container->make(LoggerInterface::class));

            try {
                $repo = $container->make('cache.store');
                if (!$repo instanceof Repository) {
                    return $fileStore();
                }

                $underlying = $repo->getStore();

                $isShared = $underlying instanceof LockProvider
                    && !($underlying instanceof IlluminateFileStore)
                    && !($underlying instanceof ArrayStore)
                    && !($underlying instanceof NullStore);

                return $isShared ? new CacheStore($repo, $container->make(LoggerInterface::class)) : $fileStore();
            } catch (\Throwable $e) {
                return $fileStore();
            }
        });
    }
}
