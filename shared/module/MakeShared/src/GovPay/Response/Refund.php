<?php

declare(strict_types=1);

namespace MakeShared\GovPay\Response;

/**
 * Properties are read by service-api and service-front, which Psalm can't see when analysing shared.
 *
 * @psalm-suppress PossiblyUnusedProperty
 */
class Refund
{
    use IncludeResponseTrait;

    public readonly string $refund_id;
    public readonly int $amount;
    public readonly string $status;

    public function __construct(array $details)
    {
        $this->refund_id = (string) ($details['refund_id'] ?? '');
        $this->amount    = (int) ($details['amount'] ?? 0);
        $this->status    = (string) ($details['status'] ?? '');
    }
}
