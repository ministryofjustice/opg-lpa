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
 * @extends ArrayObject<int, Event>
 */
class Events extends ArrayObject
{
    use IncludeResponseTrait;

    public string $payment_id = '';

    public function __construct(array $details)
    {
        if (isset($details['payment_id'])) {
            $this->payment_id = (string) $details['payment_id'];
        }

        if (!isset($details['events']) || !is_array($details['events'])) {
            throw new UnexpectedValueException("Events response missing 'events' key");
        }

        $events = array_map(
            static fn (mixed $event): Event => new Event((array) $event),
            $details['events']
        );

        parent::__construct($events);
    }
}
