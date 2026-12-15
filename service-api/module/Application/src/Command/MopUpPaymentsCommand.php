<?php

declare(strict_types=1);

namespace Application\Command;

use Application\Model\DataAccess\Postgres\ApplicationData;
use Application\Model\DataAccess\Postgres\DbWrapper;
use DateTime;
use Laminas\Db\Sql\Predicate\Expression;
use MakeShared\DataModel\Common\EmailAddress;
use MakeShared\DataModel\Lpa\Lpa;
use MakeShared\DataModel\Lpa\Payment\Payment;
use MakeShared\GovPay\Client;
use MakeShared\GovPay\Response\Payment as PaymentResponse;
use MakeShared\Logging\MetricsLogger;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class MopUpPaymentsCommand extends Command
{
    public function __construct(
        private ApplicationData $applicationData,
        private Client $payClient,
        private LoggerInterface $logger,
        private MetricsLogger $metricsLogger,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'dry-run',
            null,
            InputOption::VALUE_NONE,
            'Log what would be updated vs doing any of it'
        );
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->logger->info('Payment mop up started');

        $dryRun = $input->getOption('dry-run');
        $lpas = $this->applicationData->fetch([
            new Expression("payment ->> 'gatewayReference' IS NOT NULL"),
            new Expression("payment ->> 'reference' IS NULL"),
            new Expression('"createdAt" < ?', [gmdate(DbWrapper::TIME_FORMAT, strtotime('-3 hours'))]),
        ]);

        $successfulCount = 0;
        $unsuccessfulCount = 0;

        foreach ($lpas as $lpaData) {
            $lpa = new Lpa($lpaData);
            $gatewayReference = $lpa->getPayment()->getGatewayReference();
            $payment = $this->payClient->getPayment($gatewayReference);

            if ($payment === null) {
                $this->logger->warning('GOV.UK Pay has no record of payment for LPA, skipping', [
                    'lpa_id' => $lpa->getId(),
                    'gateway_reference' => $gatewayReference,
                ]);
                continue;
            }

            switch ($payment->state->status) {
                case PaymentResponse::STATUS_SUCCESS:
                    $this->processSuccessfulPayment($dryRun, $lpa, $payment, $gatewayReference);
                    $successfulCount++;
                    break;

                case PaymentResponse::STATUS_FAILED:
                case PaymentResponse::STATUS_CANCELLED:
                case PaymentResponse::STATUS_ERROR:
                    $this->resetUnsuccessfulPayment($dryRun, $lpa, $gatewayReference, $payment);
                    $unsuccessfulCount++;
                    break;

                default:
                    $this->logger->info('Payment in progress for LPA, skipping', [
                        'lpa_id' => $lpa->getId(),
                        'gateway_reference' => $lpa->getPayment()->getGatewayReference(),
                        'status' => $payment->state->status,
                        'finished' => $payment->state->finished,
                    ]);
                    break;
            }
        }

        $this->logger->info('Payment mop up finished', ['successfully_processed' => $successfulCount, 'payments_reset' => $unsuccessfulCount]);

        return 0;
    }

    private function processSuccessfulPayment(mixed $dryRun, Lpa $lpa, PaymentResponse $payment, ?string $gatewayReference): void
    {
        if ($dryRun) {
            $this->logger->info('Dry run: would update payment success for LPA', ['lpa_id' => $lpa->getId()]);
        } else {
            try {
                $lpa->getPayment()->setMethod(Payment::PAYMENT_TYPE_CARD);
                $lpa->getPayment()->setReference($payment->reference);
                $lpa->getPayment()->setDate(new DateTime());
                $lpa->getPayment()->setAmountPaid($payment->amount);

                if ($lpa->getPayment()->amountPaidMismatch()) {
                    $this->metricsLogger->paymentMismatchAmount($lpa->getId());
                }

                $govPayEmail = $payment->email;
                $lpa->getPayment()->setEmail($govPayEmail !== null && trim($govPayEmail) !== ''
                    ? new EmailAddress(['address' => strtolower(trim($govPayEmail))])
                    : null);

                $this->applicationData->update($lpa);
            } catch (\Throwable $e) {
                $this->logger->error('Failed to update LPA payment', [
                    'lpa_id' => $lpa->getId(),
                    'exception' => $e,
                ]);
            }

            $this->metricsLogger->paymentSucceededMopUp(
                (string)$lpa->getId(),
                $gatewayReference,
                $payment
            );
        }
    }

    private function resetUnsuccessfulPayment(mixed $dryRun, Lpa $lpa, ?string $gatewayReference, PaymentResponse $payment): void
    {
        if ($dryRun) {
            $this->logger->info('Dry run: would reset payment for LPA', ['lpa_id' => $lpa->getId()]);
        } else {
            try {
                $lpa->getPayment()->setGatewayReference(null);
                $this->applicationData->update($lpa);
            } catch (\Throwable $e) {
                $this->logger->error('Failed to reset LPA payment', [
                    'lpa_id' => $lpa->getId(),
                    'exception' => $e,
                ]);
            }

            $this->metricsLogger->paymentUnsuccessfulMopUp(
                (string)$lpa->getId(),
                $gatewayReference,
                $payment,
            );
        }
    }
}
