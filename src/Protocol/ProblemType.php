<?php

namespace Square1\Mpp\Protocol;

/** Machine-readable problem identifiers. Human-readable text is translated. */
final class ProblemType
{
    public const BASE_URI = 'https://paymentauth.org/problems/';

    public const INVALID_CHALLENGE_SLUG = 'invalid-challenge';

    public const CREDENTIAL_REPLAYED_CODE = 'credential_replayed';

    public const SETTLEMENT_IN_PROGRESS = self::BASE_URI.'settlement-in-progress';

    public const PAYMENT_OUTCOME_UNKNOWN = self::BASE_URI.'payment-outcome-unknown';

    public const PAYMENT_OUTCOME_UNKNOWN_CODE = 'payment_outcome_unknown';

    public const INTERNAL_PAYMENT_ERROR = self::BASE_URI.'internal-payment-error';

    public const INTERNAL_PAYMENT_ERROR_CODE = 'internal_payment_error';
}
