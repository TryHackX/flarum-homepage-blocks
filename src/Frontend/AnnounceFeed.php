<?php

namespace TryHackX\HomepageBlocks\Frontend;

use Flarum\Frontend\Document;
use Flarum\Http\UrlGenerator;
use Flarum\Settings\SettingsRepositoryInterface;
use TryHackX\HomepageBlocks\Http\FeedController;

class AnnounceFeed
{
    public function __construct(protected SettingsRepositoryInterface $settings, protected UrlGenerator $url)
    {
    }

    public function __invoke(Document $document): void
    {
        if ($this->settings->get(FeedController::SETTING)) {
            $document->head[] = '<link rel="alternate" type="application/rss+xml" title="'.e((string) $this->settings->get('forum_title')).'" href="'.e($this->url->to('forum')->route('tryhackx-homepage-blocks.feed')).'">';
        }
    }
}
