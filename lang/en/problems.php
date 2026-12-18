<?php

return [
    'types' => [
        'payment_required' => [
            'title' => 'Payment Required',
            'detail' => 'Payment is required.',
        ],
        'payment_insufficient' => [
            'title' => 'Payment Insufficient',
            'detail' => 'The amount paid is below the amount challenged.',
        ],
        'payment_expired' => [
            'title' => 'Payment Expired',
            'detail' => 'The challenge or authorization has expired.',
        ],
        'verification_failed' => [
            'title' => 'Verification Failed',
            'detail' => 'The payment proof could not be verified.',
        ],
        'method_unsupported' => [
            'title' => 'Method Unsupported',
            'detail' => 'The requested settlement method is not accepted.',
        ],
        'malformed_credential' => [
            'title' => 'Malformed Credential',
            'detail' => 'The Payment credential could not be parsed.',
        ],
        'invalid_challenge' => [
            'title' => 'Invalid Challenge',
            'detail' => 'The challenge is unknown, expired, or already used.',
        ],
    ],

    'details' => [
        'malformed_credential' => 'The Payment credential could not be parsed. A new challenge has been issued.',
        'invalid_session' => 'The session is invalid, out of scope, exhausted or expired. A new challenge has been issued.',
        'unknown_challenge' => 'The challenge is unknown, already used or expired. A new challenge has been issued.',
        'expired_challenge' => 'The challenge has expired. A new challenge has been issued.',
        'invalid_binding' => 'The challenge binding is invalid.',
        'wrong_resource' => 'This challenge was not issued for this resource. A new challenge has been issued.',
        'body_mismatch' => 'The request body does not match the challenge. A new challenge has been issued.',
        'credential_mismatch' => 'The credential does not echo the challenge it names.',
        'used_challenge' => 'The challenge has already been used. A new challenge has been issued.',
        'credential_replayed' => 'This payment credential has already been processed or is still being processed. Use the new challenge instead of retrying this credential.',
        'settlement_failed' => 'Payment was not settled: :reason',
    ],

    'settlement_in_progress' => [
        'title' => 'Settlement In Progress',
        'detail' => 'A payment for this challenge is already settling. Retry the same request shortly. Do not send a new payment.',
    ],

    'payment_outcome_unknown' => [
        'title' => 'Payment Outcome Unknown',
        'retryable_detail' => 'The payment may have been accepted, but its final outcome is not known. Retry the same request with the same credential. Do not send a new payment.',
        'reconciliation_detail' => 'The payment may have been accepted, but Stripe permanently replayed an indeterminate server error. Reconcile the payment in Stripe before retrying or charging again.',
    ],
];
