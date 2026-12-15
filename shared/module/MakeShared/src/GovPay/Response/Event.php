<?php

declare(strict_types=1);

namespace MakeShared\GovPay\Response;

/**
 * Properties are read by service-api and service-front, which Psalm can't see when analysing shared.
 *
 * @psalm-suppress PossiblyUnusedProperty
 */
class Event
{
    public readonly string $payment_id;
    public readonly PaymentState $state;
    public readonly string $updated;

    public function __construct(array $details)
    {
        $this->payment_id = (string) ($details['payment_id'] ?? '');
        $this->state      = new PaymentState($details['state'] ?? []);
        $this->updated    = (string) ($details['updated'] ?? '');
    }
}
