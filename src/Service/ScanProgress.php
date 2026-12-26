<?php

namespace TryHackX\HomepageBlocks\Service;

use TryHackX\HomepageBlocks\Cache\Store;

class ScanProgress
{
    protected const KEY = 'whitelist:scan';
    protected const KEEP = 604800;

    public function __construct(protected Store $store)
    {
    }

    public function note(string $mode, int $total, int $processed, array $batch): void
    {
        $this->store->write(self::KEY, $batch['done'] ? [] : ['mode' => $mode, 'cursor' => $batch['next_cursor'], 'total' => $total, 'processed' => $processed, 'at' => time()], self::KEEP);
    }

    /**
     * @return array{mode: string, cursor: int, total: int, processed: int, at: int}|null
     */
    public function left(): ?array
    {
        return ($this->store->read(self::KEY)['value'] ?? null) ?: null;
    }
}
