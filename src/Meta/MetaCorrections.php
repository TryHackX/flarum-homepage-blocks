<?php

namespace TryHackX\HomepageBlocks\Meta;

use Carbon\Carbon;
use Flarum\Discussion\Discussion;
use Flarum\Foundation\ValidationException;
use Flarum\Locale\TranslatorInterface;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\User;
use Illuminate\Database\ConnectionInterface;

class MetaCorrections
{
    public const TABLE = 'homepage_meta_overrides';
    public const SETTING = 'tryhackx-homepage-blocks.corrections_enabled';
    public const PERMISSION = 'tryhackx-homepage-blocks.correctData';

    protected const NUMBERS = [
        'size_bytes' => [1, MetaExtractor::MAX_SIZE_BYTES],
        'year_start' => [1870, 2100],
        'year_end' => [1870, 2100],
        'duration_min' => [1, 6000],
        'seasons' => [1, 500],
        'episodes' => [1, 100000],
    ];

    protected const NAMES = ['size_bytes' => 'lib.field_size', 'kind' => 'lib.type', 'quality' => 'lib.field_quality', 'source' => 'lib.field_source', 'video' => 'lib.field_video', 'language' => 'lib.field_language'];

    public function __construct(
        protected ConnectionInterface $db,
        protected SettingsRepositoryInterface $settings,
        protected TranslatorInterface $translator
    ) {
    }

    public function allows(User $actor, Discussion $discussion): bool
    {
        return $this->settings->get(self::SETTING) && $actor->id
            && ((int) $discussion->user_id === (int) $actor->id || $actor->hasPermission(self::PERMISSION));
    }

    /**
     * @param array<int, int> $discussionIds
     * @return array<int, array<string, int|string|null>>
     */
    public function of(array $discussionIds): array
    {
        return $this->db->table(self::TABLE)->whereIn('discussion_id', $discussionIds)->pluck('data', 'discussion_id')
            ->map(fn (string $data): array => (array) json_decode($data, true))->all();
    }

    /**
     * @param array<string, mixed> $values empty for "read it from the topic again"
     */
    public function save(Discussion $discussion, User $actor, array $values): void
    {
        $data = $this->validated($values);

        if (! $data) {
            $this->db->table(self::TABLE)->where('discussion_id', $discussion->id)->delete();

            return;
        }

        $this->db->table(self::TABLE)->upsert(
            [['discussion_id' => $discussion->id, 'user_id' => $actor->id, 'data' => json_encode($data), 'updated_at' => Carbon::now()]],
            ['discussion_id'],
            ['user_id', 'data', 'updated_at']
        );
    }

    /**
     * @return array<string, int|string|null>
     */
    protected function validated(array $values): array
    {
        $values = array_filter($values, fn (mixed $value): bool => $value !== null && $value !== '');
        $data = [];

        foreach (self::NUMBERS as $name => [$least, $most]) {
            if (isset($values[$name])) {
                $number = filter_var($values[$name], FILTER_VALIDATE_INT, ['options' => ['min_range' => $least, 'max_range' => $most]]);
                $this->check($number !== false, $name);
                $data[$name] = $number;
            }
        }

        $this->check(($data['year_end'] ?? 9999) >= ($data['year_start'] ?? 0), 'year_end');

        if (isset($values['kind'])) {
            $this->check(in_array($values['kind'], ['movie', 'series', 'other'], true), 'kind');
            $data['is_series'] = ['movie' => 0, 'series' => 1, 'other' => null][$values['kind']];
        }

        foreach (['quality' => MediaWords::QUALITIES, 'source' => MediaWords::SOURCES, 'video' => MediaWords::VIDEOS] as $name => $allowed) {
            if (isset($values[$name])) {
                $this->check(in_array($values[$name], $allowed, true), $name);
                $data[$name] = $values[$name];
            }
        }

        if (isset($values['language'])) {
            $codes = array_filter(array_map('trim', explode(',', strtolower((string) $values['language']))));
            $this->check($codes && count($codes) <= 6 && count(preg_grep(MediaWords::LANGUAGE, $codes)) === count($codes), 'language');
            $data['language'] = ','.implode(',', array_unique($codes)).',';
        }

        return $data;
    }

    protected function check(bool $right, string $name): void
    {
        if (! $right) {
            $text = 'tryhackx-homepage-blocks.';
            $field = $this->translator->trans($text.(self::NAMES[$name] ?? "forum.data_field_$name"));

            throw new ValidationException([$name => $this->translator->trans($text.'forum.data_wrong', ['{field}' => $field])]);
        }
    }
}
