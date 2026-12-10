<?php

declare(strict_types=1);

namespace MakeShared\GovPay\Response;

use ArrayObject;
use MakeShared\GovPay\Exception\UnexpectedValueException;

/**
 * Properties are read by service-api and service-front, which Psalm can't see when analysing shared.
 *
 * @psalm-suppress PossiblyUnusedProperty
 *
 * @extends ArrayObject<int, Refund>
 */
class Refunds extends ArrayObject
{
    use IncludeResponseTrait;

    public string $payment_id = '';

    public function __construct(array $details)
    {
        if (isset($details['payment_id'])) {
            $this->payment_id = (string) $details['payment_id'];
        }

        if (!isset($details['_embedded']->refunds) || !is_array($details['_embedded']->refunds)) {
            throw new UnexpectedValueException("Refunds response missing '_embedded->refunds' key");
        }

        $refunds = array_map(
            static fn (mixed $refund): Refund => new Refund((array) $refund),
            $details['_embedded']->refunds
        );

        parent::__construct($refunds);
    }
}
