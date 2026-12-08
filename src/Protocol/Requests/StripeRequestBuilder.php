<?php

namespace Square1\Mpp\Protocol\Requests;

use Square1\Mpp\Exceptions\InvalidConfigurationException;
use Square1\Mpp\Payment\PaymentSpec;

/** Adds the optional Stripe profile mode to the standard fiat charge request. */
class StripeRequestBuilder extends FiatRequestBuilder
{
    public function build(PaymentSpec $spec, array $config): array
    {
        $request = parent::build($spec, $config);
        $livemode = $config['livemode'] ?? null;

        if ($livemode === null) {
            return $request;
        }

        if (! is_bool($livemode)) {
            throw new InvalidConfigurationException('mpp.methods.stripe.livemode must be a boolean or null.');
        }

        $request['methodDetails']['livemode'] = $livemode;

        return $request;
    }
}
