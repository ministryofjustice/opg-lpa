<?php

declare(strict_types=1);

namespace MakeShared\GovPay\Response;

use ArrayObject;
use MakeShared\GovPay\Exception\UnexpectedValueException;

/**
 * @extends ArrayObject<int, Payment>
 */
class Payments extends ArrayObject
{
    use IncludeResponseTrait;

    public function __construct(array $details)
    {
        if (!isset($details['results']) || !is_array($details['results'])) {
            throw new UnexpectedValueException("Payments response missing 'results' key");
        }

        $payments = array_map(
            static fn (mixed $payment): Payment => new Payment((array) $payment),
            $details['results']
        );

        parent::__construct($payments);
    }
}
