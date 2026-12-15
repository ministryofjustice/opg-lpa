<?php

declare(strict_types=1);

namespace MakeShared\GovPay\Response;

/**
 * Properties are read by service-api and service-front, which Psalm can't see when analysing shared.
 *
 * @psalm-suppress PossiblyUnusedProperty
 */
class PaymentState
{
    public readonly string $status;
    public readonly bool $finished;
    public readonly ?string $code;
    public readonly ?string $message;

    /**
     * @param array<mixed>|object $details
     */
    public function __construct(array|object $details = [])
    {
        $details = (array) $details;

        $this->status   = (string) ($details['status'] ?? '');
        $this->finished = (bool) ($details['finished'] ?? false);
        $this->code     = isset($details['code']) ? (string) $details['code'] : null;
        $this->message  = isset($details['message']) ? (string) $details['message'] : null;
    }
}
