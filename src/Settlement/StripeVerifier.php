<?php

namespace Square1\Mpp\Settlement;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Square1\Mpp\Protocol\Challenge;
use Square1\Mpp\Protocol\Credential;
use Stripe\Exception\ApiConnectionException;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\IdempotencyException;
use Stripe\StripeClient;
use Throwable;

/**
 * Settles an SPT credential. It creates a Stripe PaymentIntent and confirms it.
 *
 * The class presents the granted token through
 * `payment_method_data[shared_payment_granted_token]`, with `confirm=true`. It
 * trusts the settlement only when the PaymentIntent has `status === 'succeeded'`
 * AND its amount and currency match the signed challenge. It uses the challenge
 * id as the Stripe idempotency key, so a settlement that the server retries can
 * never charge twice.
 *
 * The class is verified against the SPT preview API, Stripe-Version
 * 2026-05-27.preview.
 *
 * A failure reason travels back to the client in the 402 response. The class
 * therefore logs everything that Stripe returns for the operator, which includes
 * exception messages and PaymentIntent statuses, and replaces it on the wire
 * with {@see self::PUBLIC_FAILURE}. Raw gateway detail can name an internal
 * account, a key, or the internals of a decline. A reason that changes with that
 * detail is also an oracle, which lets a caller probe the Stripe account of the
 * seller.
 */
class StripeVerifier implements Verifier
{
    /** The only reason that a settlement attempt reports to the client. */
    private const PUBLIC_FAILURE = 'Stripe settlement failed.';

    public function __construct(
        private readonly string $secretKey,
        private readonly string $apiVersion = '2026-05-27.preview',
        private readonly ?string $networkId = null,
        private ?StripeClient $client = null,
    ) {}

    public function verify(Credential $credential, Challenge $challenge, array $context = []): SettlementResult
    {
        if ($credential->spt() === null) {
            return SettlementResult::failure('No shared payment token presented.');
        }

        if ($this->secretKey === '' || str_starts_with($this->secretKey, '${')) {
            return SettlementResult::failure('Stripe secret key is not configured (set STRIPE_SECRET_KEY).');
        }

        $expectedMinor = (int) $challenge->amount();

        $metadata = ['mpp_challenge_id' => $challenge->id, 'mpp_scope' => $challenge->scope()];
        if ($this->networkId !== null && $this->networkId !== '') {
            $metadata['mpp_network_id'] = $this->networkId;
        }

        $params = [
            'amount' => $expectedMinor,
            'currency' => $challenge->currency(),
            'payment_method_data' => [
                'shared_payment_granted_token' => $credential->spt(),
            ],
            'confirm' => true,
            'metadata' => $metadata,
        ];

        // Attach a Customer from the seller account, so that the seller can
        // track each payer. This happens only when the application resolved a
        // customer for this request.
        if (! empty($context['customer'])) {
            $params['customer'] = $context['customer'];
        }

        $pendingReference = isset($context['pending_settlement_ref']) && is_string($context['pending_settlement_ref'])
            ? $context['pending_settlement_ref']
            : null;

        try {
            // Once Stripe returned an id, read that same PaymentIntent on every
            // retry. If the create response was lost before an id reached us,
            // repeat create with the original challenge id as the idempotency
            // key. Stripe then returns the result of the original request.
            $paymentIntent = $pendingReference !== null
                ? $this->client()->paymentIntents->retrieve($pendingReference)
                : $this->client()->paymentIntents->create($params, [
                    'idempotency_key' => $challenge->id,
                ]);
        } catch (Throwable $e) {
            Log::error('[mpp] Stripe settlement raised '.$e::class.': '.$e->getMessage(), [
                'challenge_id' => $challenge->id,
                'scope' => $challenge->scope(),
                'exception' => $e,
            ]);

            // Stripe has already associated this idempotency key with a request,
            // or is still processing it. The Credential is therefore spent. A
            // fresh Challenge uses a fresh key; retrying this one cannot safely
            // start another settlement.
            if ($pendingReference === null && $this->credentialWasReplayed($e)) {
                return SettlementResult::credentialReplayed();
            }

            // A read failure cannot prove that a known PaymentIntent failed. A
            // connection, rate-limit, or server error during create
            // also cannot prove that Stripe did not accept the request. Keep
            // the outcome pending so the gate never answers with a new payable
            // challenge.
            if ($pendingReference !== null || $this->outcomeMayBeUnknown($e)) {
                return SettlementResult::pending(
                    $pendingReference,
                    $this->isReplayedServerError($e) ? null : 2,
                );
            }

            return SettlementResult::failure(self::PUBLIC_FAILURE);
        }

        if (($paymentIntent->status ?? null) === 'processing') {
            Log::info('[mpp] Stripe PaymentIntent is still processing.', [
                'challenge_id' => $challenge->id,
                'payment_intent' => $paymentIntent->id ?? null,
            ]);

            return SettlementResult::pending($paymentIntent->id ?? $pendingReference);
        }

        if (($paymentIntent->status ?? null) !== 'succeeded') {
            Log::warning('[mpp] Stripe PaymentIntent did not succeed.', [
                'challenge_id' => $challenge->id,
                'payment_intent' => $paymentIntent->id ?? null,
                'status' => $paymentIntent->status ?? 'unknown',
            ]);

            return SettlementResult::failure(self::PUBLIC_FAILURE);
        }

        // Serve the resource only when the settled money matches the money that
        // the challenge asked for.
        if ((int) $paymentIntent->amount !== $expectedMinor
            || strtolower((string) $paymentIntent->currency) !== $challenge->currency()) {
            Log::error('[mpp] Stripe settled an amount or currency the challenge did not ask for.', [
                'challenge_id' => $challenge->id,
                'payment_intent' => $paymentIntent->id ?? null,
                'expected' => $expectedMinor.' '.$challenge->currency(),
                'settled' => $paymentIntent->amount.' '.strtolower((string) $paymentIntent->currency),
            ]);

            return SettlementResult::failure('Settled amount or currency did not match the challenge.');
        }

        return SettlementResult::settled(
            settlementRef: $paymentIntent->id,
            amountMinor: (int) $paymentIntent->amount,
            currency: strtoupper((string) $paymentIntent->currency),
            settledAt: CarbonImmutable::now(),
        );
    }

    private function client(): StripeClient
    {
        return $this->client ??= new StripeClient([
            'api_key' => $this->secretKey,
            'stripe_version' => $this->apiVersion,
        ]);
    }

    private function outcomeMayBeUnknown(Throwable $exception): bool
    {
        if ($exception instanceof ApiConnectionException) {
            return true;
        }

        if (! $exception instanceof ApiErrorException) {
            return false;
        }

        $status = $exception->getHttpStatus();

        return $status === null || $status === 429 || $status >= 500;
    }

    /**
     * Reports that Stripe has already seen this idempotency key.
     *
     * A 409, Stripe's idempotency exception/code/type, or an idempotently
     * replayed response below 500 is definitive: this Credential was already
     * used. A replayed 5xx is different because the original outcome remains
     * unknown, so it stays on the reconciliation path below.
     */
    private function credentialWasReplayed(Throwable $exception): bool
    {
        if (! $exception instanceof ApiErrorException) {
            return false;
        }

        $body = $exception->getJsonBody();
        $error = is_array($body['error'] ?? null) ? $body['error'] : [];

        if ($exception instanceof IdempotencyException
            || $exception->getHttpStatus() === 409
            || $exception->getStripeCode() === 'idempotency_key_in_use'
            || ($error['type'] ?? null) === 'idempotency_error'
            || ($error['code'] ?? null) === 'idempotency_key_in_use') {
            return true;
        }

        $status = $exception->getHttpStatus();

        return $status !== null && $status < 500 && $this->isIdempotentReplay($exception);
    }

    /**
     * Stripe permanently replays a stored 5xx for the same idempotency key.
     * Automatic retries cannot change that answer, so omit Retry-After and let
     * the operator reconcile it with Stripe's request id.
     */
    private function isReplayedServerError(Throwable $exception): bool
    {
        if (! $exception instanceof ApiErrorException || ($exception->getHttpStatus() ?? 0) < 500) {
            return false;
        }

        return $this->isIdempotentReplay($exception);
    }

    private function isIdempotentReplay(ApiErrorException $exception): bool
    {
        $headers = $exception->getHttpHeaders();

        return ($headers['Idempotent-Replayed'] ?? $headers['idempotent-replayed'] ?? null) === 'true';
    }
}
