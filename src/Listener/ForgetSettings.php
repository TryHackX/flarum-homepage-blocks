<?php

namespace TryHackX\HomepageBlocks\Listener;

use Flarum\Settings\Event\Reset;
use Flarum\Settings\SettingsRepositoryInterface;

class ForgetSettings
{
    public function __construct(protected SettingsRepositoryInterface $settings)
    {
    }

    public function handle(Reset $event): void
    {
        if ($event->extensionId !== 'tryhackx-homepage-blocks') {
            return;
        }

        foreach (preg_grep('/^tryhackx-homepage-blocks\./', array_keys($this->settings->all())) as $key) {
            $this->settings->delete($key);
        }
    }
}
