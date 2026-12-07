<?php

declare(strict_types=1);

namespace MakeShared\GovPay\Response;

use GuzzleHttp\Psr7\Uri;
use Psr\Http\Message\UriInterface;


/**
 * Properties are read by service-api and service-front, which Psalm can't see when analysing shared.
 *
 * @psalm-suppress PossiblyUnusedProperty
 */
class Payment
{
    use IncludeResponseTrait;

    public const STATUS_CREATED   = 'created';
    public const STATUS_STARTED   = 'started';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_SUCCESS   = 'success';
    public const STATUS_FAILED    = 'failed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_ERROR     = 'error';

    public readonly string $payment_id;
    public readonly ?string $reference;
    public readonly ?int $amount;
    public readonly ?string $email;
    public readonly PaymentState $state;
    private readonly ?string $nextUrl;

    public function __construct(array $details)
    {
        $this->payment_id = (string) ($details['payment_id'] ?? '');
        $this->reference  = isset($details['reference']) ? (string) $details['reference'] : null;
        $this->amount     = isset($details['amount']) ? (int) $details['amount'] : null;
        $this->email      = isset($details['email']) ? (string) $details['email'] : null;
        $this->state      = new PaymentState($details['state'] ?? []);

        $links         = (array) ($details['_links'] ?? []);
        $nextUrl       = (array) ($links['next_url'] ?? []);
        $this->nextUrl = isset($nextUrl['href']) ? (string) $nextUrl['href'] : null;
    }

    public function isFinished(): bool
    {
        return $this->state->finished;
    }

    public function isCreated(): bool
    {
        return $this->state->status === self::STATUS_CREATED;
    }

    public function isStarted(): bool
    {
        return $this->state->status === self::STATUS_STARTED;
    }

    public function isSubmitted(): bool
    {
        return $this->state->status === self::STATUS_SUBMITTED;
    }

    public function isSuccess(): bool
    {
        return $this->state->status === self::STATUS_SUCCESS;
    }

    public function isFailed(): bool
    {
        return $this->state->status === self::STATUS_FAILED;
    }

    public function isCancelled(): bool
    {
        return $this->state->status === self::STATUS_CANCELLED;
    }

    public function isError(): bool
    {
        return $this->state->status === self::STATUS_ERROR;
    }

    /**
     * Return the URL to the payment page to which the user needs directing to continue.
     *
     * Returns null if a payment page URL is not available (e.g. payment is finished).
     */
    public function getPaymentPageUrl(): ?UriInterface
    {
        if ($this->isFinished() || $this->nextUrl === null) {
            return null;
        }

        return new Uri($this->nextUrl);
    }
}
