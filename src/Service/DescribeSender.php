<?php

namespace TryHackX\HomepageBlocks\Service;

use TryHackX\HomepageBlocks\Api\FieldLengthModifier;
use TryHackX\HomepageBlocks\Http\TrackerWhitelistClient;

class DescribeSender
{
    public const BUDGET = 20.0;

    public function __construct(protected TrackerWhitelistClient $client, protected SentTopics $sent, protected FieldLengthModifier $length)
    {
    }

    /**
     * @param array<int, array<string, mixed>> $topics
     * @param float|null $startedAt start of a request that must end within the budget
     * @return array<string, mixed>
     */
    public function send(array $topics, ?float $startedAt = null): array
    {
        $most = $this->length->contentMaxLength();
        $limits = $this->client->describeLimits();
        $copyImages = $this->client->copyImages();
        $queue = DescriptionPayload::pack($topics, $most, $copyImages, $limits['topics'], $limits['bytes']);
        $out = ['ok' => true, 'sent' => 0, 'off' => false, 'throttled' => false, 'retry_after' => null, 'error' => null, 'status' => 0, 'counters' => DescriptionPayload::tally([]), 'results' => [], 'failed' => []];

        while ($queue) {
            $timeout = null;

            if ($startedAt !== null) {
                $left = self::BUDGET - (microtime(true) - $startedAt);

                if ($left < 3 && DescriptionPayload::sentThrough($topics, $out['sent'], 0) > 0) {
                    break;
                }

                $timeout = (int) max(3, min(TrackerWhitelistClient::DESCRIBE_TIMEOUT, floor($left)));
            }

            $call = array_shift($queue);
            $answer = $this->client->describe($call, $most, $timeout);

            if ($answer['ok']) {
                $this->accepted($out, $call, (array) $answer['json']);
            } elseif ($answer['status'] === 413 && count($call) > 1) {
                $half = intdiv(count($call), 2);
                array_unshift($queue, array_slice($call, 0, $half), array_slice($call, $half));
            } elseif ($answer['status'] === 413) {
                $this->tooLarge($out, $call, strlen((string) json_encode(DescriptionPayload::body($call, $most, $copyImages), TrackerWhitelistClient::JSON_FLAGS)));
            } elseif (! $this->refused($out, $answer, $call, $queue)) {
                break;
            }
        }

        return $out;
    }

    /**
     * @return bool whether the tracker failed on the topic, so that it has to be sent again
     */
    public function record(array $plan, array $results): bool
    {
        $mine = array_values(array_filter($results, fn (array $result): bool => $result['discussion_id'] === $plan['discussion_id'])) ?: $this->assumed($plan);
        $sent = $plan['sent'];
        $postId = $plan['post_id'] > 0 ? $plan['post_id'] : (int) ($sent['post_id'] ?? 0);

        if ($postId < 1) {
            return false;
        }

        [$state, $status, $detail] = DescriptionPayload::topicState($mine, $sent['state'] ?? null);

        if (array_filter($mine, fn (array $result): bool => $result['status'] === 'error')) {
            $this->sent->record($plan['discussion_id'], $postId, array_values(array_unique([...$sent['hashes'] ?? [], ...$plan['keep']])), $sent['visible'] ?? true, $sent['sha'] ?? null, $state, $status, $detail);

            return true;
        }

        $this->sent->record($plan['discussion_id'], $postId, $plan['keep'], $plan['visible'], self::waiting($mine) ? null : $plan['sha'], $state, $status, $detail);

        return false;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function waiting(array $results): array
    {
        return array_values(array_filter($results, fn (array $result): bool => empty($result['hidden']) && in_array($result['status'], DescriptionPayload::RETRY, true)));
    }

    protected function accepted(array &$out, array $call, array $json): void
    {
        $out['sent'] += count($call);
        $out['counters'] = DescriptionPayload::tally((array) ($json['summary'] ?? []), $out['counters']);

        foreach ((array) ($json['results'] ?? []) as $result) {
            $topic = is_array($result) && is_int($result['topic'] ?? null) ? $call[$result['topic']] ?? null : null;

            if ($topic !== null) {
                $out['results'][] = [
                    'discussion_id' => (int) $topic['discussion_id'],
                    'hash' => is_string($result['hash'] ?? null) ? $result['hash'] : null,
                    'status' => (string) ($result['status'] ?? ''),
                    'detail' => is_scalar($result['detail'] ?? null) ? (string) $result['detail'] : null,
                    'hidden' => isset($topic['visible']),
                ];
            }
        }
    }

    protected function tooLarge(array &$out, array $call, int $bytes): void
    {
        [$topic] = $call;

        foreach ($topic['hashes'] as $hash) {
            $out['results'][] = ['discussion_id' => (int) $topic['discussion_id'], 'hash' => $hash, 'status' => 'too_big', 'detail' => (string) $bytes, 'hidden' => isset($topic['visible'])];
        }

        $out['counters'] = DescriptionPayload::tally(['too_big' => count($topic['hashes'])], $out['counters']);
        $out['sent']++;
    }

    /**
     * @return bool whether the other calls are worth trying
     */
    protected function refused(array &$out, array $answer, array $call, array $queue): bool
    {
        $error = (string) ($answer['error'] ?? 'tracker_error');
        $out = ['ok' => false, 'error' => $error, 'status' => (int) $answer['status']] + $out;

        if ($error === 'describe_off') {
            $out['off'] = true;

            return false;
        }

        if (TrackerWhitelistClient::throttled($answer)) {
            $out = ['throttled' => true, 'retry_after' => (int) ($answer['retry_after'] ?? 60)] + $out;

            return false;
        }

        $onlyThis = $answer['status'] >= 400 && $answer['status'] < 500;

        foreach (array_merge($call, ...($onlyThis ? [] : $queue)) as $topic) {
            $out['failed'][(int) $topic['discussion_id']] = $error;
            $out['counters'] = DescriptionPayload::tally(['error' => count($topic['hashes'])], $out['counters']);
            $out['sent']++;
        }

        return $onlyThis || ! $queue;
    }

    protected function assumed(array $plan): array
    {
        $results = [];

        foreach ($plan['topics'] as $topic) {
            $hidden = isset($topic['visible']);

            foreach ($topic['hashes'] as $hash) {
                $results[] = ['discussion_id' => $plan['discussion_id'], 'hash' => $hash, 'status' => $hidden ? (empty($topic['gone']) ? 'withdrawn' : 'released') : 'unchanged', 'detail' => null, 'hidden' => $hidden];
            }
        }

        return $results;
    }
}
