<?php

namespace TryHackX\HomepageBlocks\Service;

use Carbon\Carbon;
use Flarum\Group\Group;
use Flarum\Http\UrlGenerator;
use Flarum\Mail\Job\SendInformationalEmailJob;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Database\ConnectionInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use TryHackX\HomepageBlocks\Cache\Store;
use TryHackX\HomepageBlocks\Http\TrackerWhitelistClient;

class TrackerHealth
{
    public const MAIL_SETTING = 'tryhackx-homepage-blocks.tracker_mail';

    protected const KEY = 'whitelist:trouble';
    protected const DAY = 86400;
    protected const SERIOUS = ['auth', 'unreachable', 'redirect', 'not_json', 'private_address', 'curl_missing', 'http'];

    public function __construct(
        protected TrackerWhitelistClient $client,
        protected ConnectionInterface $db,
        protected Store $store,
        protected SettingsRepositoryInterface $settings,
        protected Queue $queue,
        protected TranslatorInterface $translator,
        protected UrlGenerator $url
    ) {
    }

    /**
     * @return array{code: string, since: int}|null what has stood in the way for a day or longer
     */
    public function trouble(): ?array
    {
        $known = $this->known();

        return $known && $this->client->isEnabled() && time() - $known['since'] >= self::DAY ? ['code' => $known['code'], 'since' => $known['since']] : null;
    }

    public function check(): void
    {
        $code = $this->client->isEnabled() ? $this->code() : null;
        $known = $this->known();

        if ($code === null) {
            if ($known) {
                $this->store->write(self::KEY, [], 5);
            }

            return;
        }

        $since = $known['since'] ?? time();
        $mailed = $known['mailed'] ?? 0;

        if (time() - $since >= self::DAY && time() - $mailed >= self::DAY && $this->settings->get(self::MAIL_SETTING)) {
            $this->mail($code, $since);
            $mailed = time();
        }

        $this->store->write(self::KEY, compact('code', 'since', 'mailed'), 30 * self::DAY);
    }

    protected function known(): ?array
    {
        return ($this->store->read(self::KEY)['value'] ?? null) ?: null;
    }

    protected function code(): ?string
    {
        $error = $this->client->lastError()['code'] ?? null;

        return $this->client->problem()
            ?? (in_array($error, self::SERIOUS, true) ? $error : null)
            ?? ($this->db->table(TrackerQueue::TABLE)->where('attempts', '>', 0)->where('created_at', '<', Carbon::now()->subDay())->exists() ? 'queue' : null);
    }

    protected function mail(string $code, int $since): void
    {
        $forum = (string) $this->settings->get('forum_title');
        $text = fn (string $key, array $parameters = []): string => $this->translator->trans("tryhackx-homepage-blocks.email.stuck.$key", $parameters);
        $body = $text('body', [
            '{since}' => Carbon::createFromTimestamp($since)->toDateTimeString().' UTC',
            '{reason}' => $this->translator->trans("tryhackx-homepage-blocks.lib.tracker_error.$code"),
            '{url}' => $this->url->to('admin')->base().'#/extension/tryhackx-homepage-blocks?tab=sync',
        ]);

        foreach (User::query()->whereHas('groups', fn ($query) => $query->where('id', Group::ADMINISTRATOR_ID))->where('is_email_confirmed', true)->get() as $admin) {
            $this->queue->push(new SendInformationalEmailJob($admin->email, $admin->display_name, $text('subject', ['{forum}' => $forum]), $body, $forum, $text('subject', ['{forum}' => $forum])));
        }
    }
}
