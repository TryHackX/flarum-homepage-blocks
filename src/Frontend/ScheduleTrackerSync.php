<?php

namespace TryHackX\HomepageBlocks\Frontend;

use Flarum\Frontend\Document;
use TryHackX\HomepageBlocks\Meta\ExtractorConfig;
use TryHackX\HomepageBlocks\Service\TrackerHealth;
use TryHackX\HomepageBlocks\Service\TrackerSync;

class ScheduleTrackerSync
{
    public function __construct(private TrackerSync $sync, private TrackerHealth $health)
    {
    }

    public function __invoke(Document $document): void
    {
        try {
            $document->payload['homepageBlocks'] = ['trouble' => $this->health->trouble(), 'defaults' => ExtractorConfig::DEFAULTS];
            $this->sync->schedule(false);
        } catch (\Throwable) {
        }
    }
}
