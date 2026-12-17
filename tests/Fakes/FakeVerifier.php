<?php

namespace Square1\Mpp\Tests\Fakes;

use Square1\Mpp\Protocol\Challenge;
use Square1\Mpp\Protocol\Credential;
use Square1\Mpp\Settlement\SettlementResult;
use Square1\Mpp\Settlement\Verifier;

/**
 * Deterministic verifier for feature tests — settles without touching Stripe.
 */
class FakeVerifier implements Verifier
{
    public static bool $succeed = true;

    public static bool $pending = false;

    public static bool $credentialReplayed = false;

    public static ?string $pendingReference = 'pi_pending';

    public static ?int $pendingRetryAfter = 2;

    public static int $calls = 0;

    /** @var array<string, mixed> */
    public static array $lastContext = [];

    /** Minor-unit amount of the challenge most recently settled, as the rail would charge it. */
    public static ?string $lastSettledAmount = null;

    public static function reset(): void
    {
        self::$succeed = true;
        self::$pending = false;
        self::$credentialReplayed = false;
        self::$pendingReference = 'pi_pending';
        self::$pendingRetryAfter = 2;
        self::$calls = 0;
        self::$lastContext = [];
        self::$lastSettledAmount = null;
    }

    public function verify(Credential $credential, Challenge $challenge, array $context = []): SettlementResult
    {
        self::$calls++;
        self::$lastContext = $context;

        // Mirror the real Stripe rail's payload requirement so routing tests
        // exercise genuine behaviour: no SPT, no settlement.
        if ($credential->spt() === null) {
            return SettlementResult::failure('No SPT presented.');
        }

        if (self::$pending) {
            return SettlementResult::pending(self::$pendingReference, self::$pendingRetryAfter);
        }

        if (self::$credentialReplayed) {
            return SettlementResult::credentialReplayed();
        }

        if (! self::$succeed) {
            return SettlementResult::failure('Fake verifier declined.');
        }

        self::$lastSettledAmount = $challenge->amount();

        return SettlementResult::settled(
            settlementRef: 'pi_fake_'.self::$calls,
            amountMinor: (int) $challenge->amount(),
            currency: preg_match('/^[a-z]{3}$/i', $challenge->currency()) ? $challenge->currency() : null,
        );
    }
}
