<?php

namespace Square1\Mpp\Protocol;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository;

/**
 * Keeps an indeterminate settlement recoverable without asking for payment
 * again.
 */
class PendingSettlementStore
{
    public function __construct(
        private readonly Repository $cache,
        private readonly int $ttl = 86400,
        private readonly string $prefix = 'mpp:pending:',
    ) {}

    public function record(Challenge $challenge, string $fingerprint, ?string $settlementRef): void
    {
        $stored = $this->cache->put(
            $this->key($challenge->id),
            serialize(new PendingSettlementRecord($challenge, $fingerprint, $settlementRef)),
            $this->ttl,
        );

        if (! $stored) {
            throw new \RuntimeException('Could not persist the pending settlement.');
        }
    }

    public function find(string $challengeId): ?PendingSettlementRecord
    {
        $raw = $this->cache->get($this->key($challengeId));

        if (! is_string($raw)) {
            return null;
        }

        $record = unserialize($raw, [
            'allowed_classes' => [PendingSettlementRecord::class, Challenge::class, CarbonImmutable::class],
        ]);

        return $record instanceof PendingSettlementRecord
            && isset($record->challenge, $record->fingerprint)
            ? $record
            : null;
    }

    public function forget(string $challengeId): void
    {
        $this->cache->forget($this->key($challengeId));
    }

    private function key(string $challengeId): string
    {
        return $this->prefix.$challengeId;
    }
}
