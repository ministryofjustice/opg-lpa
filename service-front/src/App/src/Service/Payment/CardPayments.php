<?php

declare(strict_types=1);

namespace App\Service\Payment;

use App\Service\Lpa\Application as LpaApplicationService;
use App\Service\Payment\GovPay\Client as GovPayClient;
use App\Service\Payment\GovPay\Response\Payment as GovPayPayment;
use DateTime;
use MakeShared\DataModel\Common\EmailAddress;
use MakeShared\DataModel\Lpa\Lpa;
use MakeShared\DataModel\Lpa\Payment\Payment;
use MakeShared\Logging\MetricsLogger;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Records confirmed GOV Pay card payments against an LPA, and recovers payments that
 * succeeded at GOV.UK Pay but were never recorded.
 *
 * The normal flow records the payment when GOV Pay redirects the user back to
 * /checkout/pay/response. If the user never comes back — they close the tab as soon as
 * the payment completes, or the browser drops the redirect — the payment is taken but the
 * LPA is left unlocked and the user cannot proceed.
 *
 * @psalm-suppress UndefinedPropertyFetch  Lpa/Payment expose their fields via AbstractData
 */
class CardPayments
{
    public function __construct(
        private readonly GovPayClient $paymentClient,
        private readonly LpaApplicationService $lpaApplicationService,
        private readonly LoggerInterface $logger,
        private readonly MetricsLogger $metricsLogger,
    ) {
    }

    public function isAwaitingConfirmation(Lpa $lpa): bool
    {
        $payment = $lpa->getPayment();

        return $payment instanceof Payment
            && is_string($payment->getGatewayReference()) && trim($payment->getGatewayReference()) !== ''
            && $payment->getDate() === null && $payment->getMethod() === null
            && $lpa->isLocked() !== true && $lpa->getCompletedAt() === null
            && $lpa->hasFinishedCreation();
    }

    /**
     * @return array{int, bool}
     */
    public function recoverCompletedPayment(Lpa $lpa, int $ifMatchVersion): array
    {
        if (!$this->isAwaitingConfirmation($lpa)) {
            return [$ifMatchVersion, false];
        }

        $gatewayReference = $lpa->getPayment()->getGatewayReference();

        try {
            $govPayPayment = $this->paymentClient->getPayment($gatewayReference);

            if ($govPayPayment === null) {
                $this->logger->info('Payment recovery: GOV.UK Pay has no record of this payment', [
                    'lpa_id'            => $lpa->getId(),
                    'gateway_reference' => $gatewayReference,
                ]);

                return [$ifMatchVersion, false];
            }

            if (!$govPayPayment->isSuccess()) {
                $this->logger->info('Payment recovery: outstanding payment did not succeed', [
                    'lpa_id'            => $lpa->getId(),
                    'gateway_reference' => $gatewayReference,
                    'status'           => $govPayPayment->state->status ?? null,
                    'finished'         => $govPayPayment->state->finished ?? null,
                ]);

                return [$ifMatchVersion, false];
            }

            $reference = $govPayPayment->reference ?? null;

            if (!is_string($reference) || trim($reference) === '') {
                $this->logger->warning('Payment recovery: successful payment carries no reference, not recording', [
                    'lpa_id'            => $lpa->getId(),
                    'gateway_reference' => $gatewayReference,
                ]);

                return [$ifMatchVersion, false];
            }

            if (!$this->recordSuccessfulPayment($lpa, $govPayPayment, $ifMatchVersion)) {
                return [$ifMatchVersion, false];
            }
            $ifMatchVersion++;
        } catch (Throwable $e) {
            $this->logger->warning('Payment recovery: could not check or record the outstanding payment', [
                'lpa_id'            => $lpa->getId(),
                'gateway_reference' => $gatewayReference,
                'exception'        => $e,
            ]);

            return [$ifMatchVersion, false];
        }

        $this->logger->warning('Payment recovery: recorded a completed GOV.UK Pay payment that was never saved', [
            'lpa_id'            => $lpa->getId(),
            'gateway_reference' => $gatewayReference,
            'payment_reference' => $lpa->getPayment()->getReference(),
        ]);

        return [$ifMatchVersion, true];
    }

    public function recordSuccessfulPayment(Lpa $lpa, GovPayPayment $govPayPayment, int $ifMatchVersion): bool
    {
        $lpa->getPayment()->setMethod(Payment::PAYMENT_TYPE_CARD);
        $lpa->getPayment()->setReference($govPayPayment->reference);
        $lpa->getPayment()->setDate(new DateTime());
        $lpa->getPayment()->setAmountPaid($govPayPayment->amount);

        if (intval(round($lpa->getPayment()->getAmount())) * 100 !== $lpa->getPayment()->getAmountPaid()) {
            $this->metricsLogger->paymentMismatchAmount($lpa->getId());
        }

        $govPayEmail = $govPayPayment->email ?? null;

        $lpa->getPayment()->setEmail(is_string($govPayEmail) && trim($govPayEmail) !== ''
            ? new EmailAddress(['address' => strtolower(trim($govPayEmail))])
            : null);

        $result = $this->lpaApplicationService->updateApplication($lpa->getId(), ['payment' => $lpa->getPayment()->toArray()], $ifMatchVersion);

        if ($result === false) {
            $this->logger->critical('PAYMENT RECORDING FAILED — payment taken but LPA not updated', [
                'lpa_id'            => $lpa->getId(),
                'gateway_reference' => $lpa->getPayment()->getGatewayReference(),
                'govpay_status'    => $govPayPayment->state->status ?? 'unknown',
                'has_email'        => $lpa->getPayment()->getEmail() !== null,
            ]);

            return false;
        }

        return true;
    }
}
