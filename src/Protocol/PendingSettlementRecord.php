<?php

namespace Square1\Mpp\Protocol;

/**
 * The recovery state for a payment whose outcome is not yet known.
 *
 * The original challenge keeps the Stripe idempotency key and payment terms
 * stable after the shorter challenge lifetime ends. The credential fingerprint
 * ensures that only the same payer and request can resume the settlement.
 */
final class PendingSettlementRecord
{
    public function __construct(
        public readonly Challenge $challenge,
        public readonly string $fingerprint,
        public readonly ?string $settlementRef,
    ) {}
}
