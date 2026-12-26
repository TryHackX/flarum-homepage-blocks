<?php

namespace TryHackX\HomepageBlocks\Console;

use Flarum\Console\AbstractCommand;
use Symfony\Component\Console\Input\InputOption;
use TryHackX\HomepageBlocks\Cache\Store;
use TryHackX\HomepageBlocks\Http\TrackerWhitelistClient;
use TryHackX\HomepageBlocks\Service\DescribeSender;
use TryHackX\HomepageBlocks\Service\ForumScan;
use TryHackX\HomepageBlocks\Service\ScanProgress;
use TryHackX\HomepageBlocks\Service\TrackerHealth;
use TryHackX\HomepageBlocks\Service\TrackerQueue;
use TryHackX\HomepageBlocks\Service\TrackerSync;
use TryHackX\HomepageBlocks\Service\VisiblePosts;

class TrackerSyncCommand extends AbstractCommand
{
    public function __construct(
        protected TrackerSync $sync,
        protected TrackerQueue $queue,
        protected TrackerHealth $health,
        protected ForumScan $scan,
        protected VisiblePosts $posts,
        protected TrackerWhitelistClient $client,
        protected ScanProgress $progress,
        protected Store $store
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setName('homepage-blocks:tracker-sync')
            ->setDescription('Send the topics waiting in the tracker queue (magnets and descriptions) to the tracker')
            ->addOption('scan', null, InputOption::VALUE_NONE, 'Send the magnets of the whole forum, to the end')
            ->addOption('describe', null, InputOption::VALUE_NONE, 'Send the descriptions of all topics, to the end');
    }

    protected function fire(): int
    {
        if ($this->input->getOption('scan') || $this->input->getOption('describe')) {
            return $this->wholeForum($this->input->getOption('describe') ? 'describe' : 'magnets');
        }

        $r = $this->sync->drain(50.0, true);
        $this->health->check();
        $s = $this->queue->stats();
        $this->info(sprintf(
            '%s %d sent, %d to retry; %d topics in the queue.',
            $r['ran'] ? 'Done:' : 'Nothing run (the sync is off, not configured or already running):',
            $r['synced'],
            $r['retried'],
            $s['pending']
        ));

        return 0;
    }

    protected function wholeForum(string $mode): int
    {
        if (! $this->client->isEnabled() || ! $this->client->isConfigured() || ($mode === 'describe' && ! $this->client->describeEnabled())) {
            $this->error('The sync is off or not configured.');

            return 1;
        }

        $total = $this->posts->count($mode === 'describe');
        $cursor = $processed = $sent = 0;

        do {
            $cooldown = $this->client->cooldown();
            $batch = $cooldown === null
                ? $this->store->withLock(TrackerSync::LOCK, fn (): array => $mode === 'describe' ? $this->scan->descriptions($cursor) : $this->scan->magnets($cursor), false, null, (int) DescribeSender::BUDGET + 30) ?? ForumScan::batch($cursor, 5)
                : ForumScan::batch($cursor, $cooldown['reason'] === 'auth' ? 0 : $cooldown['retry_after']);

            if (! $batch['ok'] || ($cooldown['reason'] ?? null) === 'auth') {
                $this->error('Stopped: '.($batch['error'] ?? 'the tracker refuses the key').'. Run the command again to start over.');

                return 1;
            }

            $cursor = $batch['next_cursor'];
            $processed += $batch['processed'];
            $sent += $batch['sent'];
            $this->progress->note($mode, $total, $processed, $batch);
            $this->info(sprintf('%d of %d posts%s', $processed, $total, $batch['wait'] > 0 ? ", waiting {$batch['wait']} s" : ''));

            if ($batch['wait'] > 0) {
                sleep($batch['wait']);
            }
        } while (! $batch['done']);

        $this->info($mode === 'describe' ? 'Done.' : "Done: $sent magnets sent.");

        return 0;
    }
}
