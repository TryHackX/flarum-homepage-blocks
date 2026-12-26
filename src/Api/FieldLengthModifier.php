<?php

namespace TryHackX\HomepageBlocks\Api;

use Flarum\Settings\SettingsRepositoryInterface;
use Psr\Log\LoggerInterface;

class FieldLengthModifier
{
    public const CORE_CONTENT_MAX_LENGTH = 63000;

    private static bool $overrideFailureLogged = false;

    public function __construct(
        protected SettingsRepositoryInterface $settings,
        protected LoggerInterface $logger
    ) {}

    /**
     * @param  mixed $field  Flarum\Api\Schema\Str (pole `title`)
     * @return mixed
     */
    public function applyTitle($field)
    {
        if (! $this->enabled('title_length_enabled')) {
            return $field;
        }

        $min = max(1, $this->number('title_min_length') ?? 3);
        $max = min(200, max($min, $this->positive('title_max_length') ?? 200));

        return $this->replaceMinMax($field, $min, $max);
    }

    /**
     * @param  mixed $field  Flarum\Api\Schema\Str (pole `content`)
     * @return mixed
     */
    public function applyContent($field)
    {
        if (! $this->enabled('content_length_enabled')) {
            return $field;
        }

        return $this->replaceMinMax($field, $this->contentMinLength(), $this->contentMaxLength());
    }

    public function contentMaxLength(): int
    {
        if (! $this->enabled('content_length_enabled')) {
            return self::CORE_CONTENT_MAX_LENGTH;
        }

        return min(16000000, max($this->contentMinLength(), $this->positive('content_max_length') ?? 500000));
    }

    protected function contentMinLength(): int
    {
        return max(0, $this->number('content_min_length') ?? 1);
    }

    protected function enabled(string $key): bool
    {
        return (bool) $this->settings->get('tryhackx-homepage-blocks.' . $key);
    }

    protected function number(string $key): ?int
    {
        $raw = $this->settings->get('tryhackx-homepage-blocks.' . $key);

        return is_numeric($raw) ? (int) $raw : null;
    }

    protected function positive(string $key): ?int
    {
        $value = $this->number($key);

        return $value !== null && $value > 0 ? $value : null;
    }

    /**
     * @param  mixed $field
     * @return mixed
     */
    protected function replaceMinMax($field, ?int $min, ?int $max)
    {
        try {
            $kept = array_filter($field->getRules(), static function ($entry) {
                $r = $entry['rule'] ?? '';
                return ! (is_string($r) && (str_starts_with($r, 'min:') || str_starts_with($r, 'max:')));
            });

            $field->rules([], true, true);
            foreach ($kept as $entry) {
                $field->rule($entry['rule'], $entry['condition'] ?? true);
            }

            if ($min !== null) {
                $field->minLength($min);
            }
            if ($max !== null) {
                $field->maxLength($max);
            }
        } catch (\Throwable $e) {
            if (! self::$overrideFailureLogged) {
                self::$overrideFailureLogged = true;
                try {
                    $this->logger->warning(
                        '[tryhackx-homepage-blocks] Nie udało się nadpisać reguł długości pola '
                        . '(zmiana publicznego API schematu Flarum?). Limity długości tytułu/treści '
                        . 'mogą nie być egzekwowane.',
                        ['exception' => $e]
                    );
                } catch (\Throwable $ignored) {
                }
            }
        }

        return $field;
    }
}
