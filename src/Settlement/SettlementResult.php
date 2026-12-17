<?php

namespace Square1\Mpp\Settlement;

use Carbon\CarbonImmutable;
use Square1\Mpp\Protocol\ProblemType;

/**
 * The result of an attempt to settle a credential against a challenge.
 *
 * `settlementRef` is the canonical reference for the settlement, and it is
 * independent of the rail. It is a Stripe PaymentIntent id, an on-chain
 * transaction hash, or the equivalent for another rail.
 */
class SettlementResult
{
    public function __construct(
        public readonly bool $succeeded,
        public readonly ?string $settlementRef = null,
        // This is in minor units. A string keeps an on-chain amount exact above
        // PHP_INT_MAX. A fiat rail can pass an int.
        public readonly int|string|null $amountMinor = null,
        public readonly ?string $currency = null,
        public readonly ?CarbonImmutable $settledAt = null,
        public readonly ?string $failureReason = null,
        public readonly bool $pending = false,
        public readonly ?int $retryAfter = 2,
        public readonly ?string $problemType = null,
        public readonly ?string $problemCode = null,
    ) {}

    /**
     * Builds a successful result from a settlement reference that is independent
     * of the rail.
     */
    public static function settled(string $settlementRef, int|string|null $amountMinor = null, ?string $currency = null, ?CarbonImmutable $settledAt = null): self
    {
        return new self(
            succeeded: true,
            settlementRef: $settlementRef,
            amountMinor: $amountMinor,
            currency: $currency === null ? null : strtoupper($currency),
            settledAt: $settledAt ?? CarbonImmutable::now(),
        );
    }

    public static function failure(string $reason): self
    {
        return new self(succeeded: false, failureReason: $reason);
    }

    /**
     * Builds the definitive rejection for a Credential Stripe has already
     * processed, or is still processing, under the same idempotency key.
     */
    public static function credentialReplayed(): self
    {
        return new self(
            succeeded: false,
            problemType: ProblemType::INVALID_CHALLENGE_SLUG,
            problemCode: ProblemType::CREDENTIAL_REPLAYED_CODE,
        );
    }

    /**
     * Builds an indeterminate result. The rail may have accepted the payment,
     * so the caller must retry the same credential instead of paying again.
     */
    public static function pending(?string $settlementRef = null, ?int $retryAfter = 2): self
    {
        return new self(
            succeeded: false,
            settlementRef: $settlementRef,
            pending: true,
            retryAfter: $retryAfter === null ? null : max(1, $retryAfter),
        );
    }
}
