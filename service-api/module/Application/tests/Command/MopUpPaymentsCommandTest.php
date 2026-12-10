<?php

declare(strict_types=1);

namespace ApplicationTest\Command;

use Application\Command\MopUpPaymentsCommand;
use Application\Model\DataAccess\Postgres\ApplicationData;
use ArrayIterator;
use Exception;
use MakeShared\DataModel\Lpa\Lpa;
use MakeShared\DataModel\Lpa\Payment\Payment;
use MakeShared\GovPay\Client;
use MakeShared\GovPay\Response\Payment as PaymentResponse;
use MakeShared\Logging\MetricsLogger;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryTestCase;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class MopUpPaymentsCommandTest extends MockeryTestCase
{
    private const LPA_ID = 12345678901;
    private const GATEWAY_REFERENCE = 'gateway-ref-1';
    private const PAY_REFERENCE = 'govpay-ref';

    private ApplicationData&MockInterface $applicationData;
    private Client&MockInterface $payClient;
    private LoggerInterface&MockInterface $logger;
    private MetricsLogger&MockInterface $metricsLogger;
    private MopUpPaymentsCommand $command;

    protected function setUp(): void
    {
        $this->applicationData = Mockery::mock(ApplicationData::class);
        $this->payClient = Mockery::mock(Client::class);
        $this->logger = Mockery::mock(LoggerInterface::class);
        $this->logger->shouldReceive('info')->byDefault();
        $this->metricsLogger = Mockery::mock(MetricsLogger::class);

        $this->command = new MopUpPaymentsCommand(
            $this->applicationData,
            $this->payClient,
            $this->logger,
            $this->metricsLogger,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function lpaData(): array
    {
        return [
            'id' => self::LPA_ID,
            'payment' => [
                'date' => '2020-01-26T10:00:00.000000+0000',
                'method' => 'card',
                'reference' => null,
                'amount' => 82,
                'gatewayReference' => self::GATEWAY_REFERENCE,
            ],
        ];
    }

    private function givenAbandonedLpa(): void
    {
        $this->applicationData->shouldReceive('fetch')->once()->andReturn((fn () => yield from [$this->lpaData()])());
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function givenGovPayPayment(string $status, bool $finished = true, array $overrides = []): void
    {
        $payment = new PaymentResponse($overrides + [
            'reference' => self::PAY_REFERENCE,
            'amount' => 8200,
            'email' => 'Payer@Example.org ',
            'state' => (object) ['status' => $status, 'finished' => $finished],
        ]);

        $this->payClient->shouldReceive('getPayment')->once()->with(self::GATEWAY_REFERENCE)->andReturn($payment);
    }

    private function runCommand(bool $dryRun = false): int
    {
        $input = Mockery::mock(InputInterface::class);
        $input->shouldReceive('getOption')->with('dry-run')->andReturn($dryRun);

        return $this->command->execute($input, Mockery::mock(OutputInterface::class));
    }

    public function testDryRunOptionIsDefined(): void
    {
        $this->assertTrue($this->command->getDefinition()->hasOption('dry-run'));
    }

    public function testNoAbandonedPaymentsDoesNothing(): void
    {
        $this->applicationData->shouldReceive('fetch')->once()->andReturn(new ArrayIterator([]));
        $this->payClient->shouldNotReceive('getPayment');
        $this->applicationData->shouldNotReceive('update');

        $this->assertSame(0, $this->runCommand());
    }

    public function testSuccessfulPaymentIsRecordedOnLpa(): void
    {
        $this->givenAbandonedLpa();
        $this->givenGovPayPayment(PaymentResponse::STATUS_SUCCESS);

        $this->applicationData->shouldReceive('update')->once()->with(
            Mockery::on(function (Lpa $lpa): bool {
                $payment = $lpa->getPayment();

                return $payment->getMethod() === Payment::PAYMENT_TYPE_CARD
                    && $payment->getReference() === 'govpay-ref'
                    && $payment->getGatewayReference() === self::GATEWAY_REFERENCE
                    && $payment->getAmountPaid() === 8200
                    && $payment->getEmail()->getAddress() === 'payer@example.org'
                    && $payment->getDate() instanceof \DateTime;
            })
        );
        $this->metricsLogger->shouldNotReceive('paymentMismatchAmount');
        $this->metricsLogger->shouldReceive('paymentSucceededMopUp')
            ->once()
            ->with((string) self::LPA_ID, self::GATEWAY_REFERENCE, Mockery::on(
                fn (PaymentResponse $p): bool => $p->reference === self::PAY_REFERENCE
            ));

        $this->assertSame(0, $this->runCommand());
    }

    public function testSuccessfulPaymentWithMismatchedAmountLogsMetric(): void
    {
        $this->givenAbandonedLpa();
        $this->givenGovPayPayment(PaymentResponse::STATUS_SUCCESS, true, ['amount' => 4100]);

        $this->applicationData->shouldReceive('update')->once()->with(
            Mockery::on(fn (Lpa $lpa): bool => $lpa->getPayment()->getAmountPaid() === 4100)
        );
        $this->metricsLogger->shouldReceive('paymentMismatchAmount')->once()->with(self::LPA_ID);
        $this->metricsLogger->shouldReceive('paymentSucceededMopUp')->once();

        $this->assertSame(0, $this->runCommand());
    }

    public function testSuccessfulPaymentWithBlankEmailClearsEmail(): void
    {
        $this->givenAbandonedLpa();
        $this->givenGovPayPayment(PaymentResponse::STATUS_SUCCESS, true, ['email' => '   ']);

        $this->applicationData->shouldReceive('update')->once()->with(
            Mockery::on(fn (Lpa $lpa): bool => $lpa->getPayment()->getEmail() === null)
        );
        $this->metricsLogger->shouldReceive('paymentSucceededMopUp')->once();

        $this->assertSame(0, $this->runCommand());
    }

    public function testSuccessfulPaymentDryRunDoesNotUpdate(): void
    {
        $this->givenAbandonedLpa();
        $this->givenGovPayPayment(PaymentResponse::STATUS_SUCCESS);

        $this->applicationData->shouldNotReceive('update');
        $this->metricsLogger->shouldNotReceive('paymentSucceededMopUp');
        $this->logger->shouldReceive('info')
            ->once()
            ->with('Dry run: would update payment success for LPA', ['lpa_id' => self::LPA_ID]);

        $this->assertSame(0, $this->runCommand(true));
    }

    public function testSuccessfulPaymentUpdateFailureIsLoggedAndProcessingContinues(): void
    {
        $this->givenAbandonedLpa();
        $this->givenGovPayPayment(PaymentResponse::STATUS_SUCCESS);

        $exception = new Exception('db down');
        $this->applicationData->shouldReceive('update')->once()->andThrow($exception);
        $this->logger->shouldReceive('error')
            ->once()
            ->with('Failed to update LPA payment', ['lpa_id' => self::LPA_ID, 'exception' => $exception]);
        $this->metricsLogger->shouldReceive('paymentSucceededMopUp')->once();

        $this->assertSame(0, $this->runCommand());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsuccessfulStatusProvider(): array
    {
        return [
            'failed' => [PaymentResponse::STATUS_FAILED],
            'cancelled' => [PaymentResponse::STATUS_CANCELLED],
            'error' => [PaymentResponse::STATUS_ERROR],
        ];
    }

    #[DataProvider('unsuccessfulStatusProvider')]
    public function testUnsuccessfulPaymentResetsLpaPayment(string $status): void
    {
        $this->givenAbandonedLpa();
        $this->givenGovPayPayment($status);

        $this->applicationData->shouldReceive('update')->once()->with(
            Mockery::on(function (Lpa $lpa): bool {
                $payment = $lpa->getPayment();

                return $payment->getGatewayReference() === null
                    && $payment->getReference() === null
                    && $payment->getMethod() === null
                    && $payment->getDate() === null;
            })
        );
        $this->metricsLogger->shouldReceive('paymentUnsuccessfulMopUp')
            ->once()
            ->with((string) self::LPA_ID, self::GATEWAY_REFERENCE, Mockery::on(
                fn (PaymentResponse $p): bool => $p->state->status === $status
            ));

        $this->assertSame(0, $this->runCommand());
    }

    public function testUnsuccessfulPaymentDryRunDoesNotUpdate(): void
    {
        $this->givenAbandonedLpa();
        $this->givenGovPayPayment(PaymentResponse::STATUS_FAILED);

        $this->applicationData->shouldNotReceive('update');
        $this->logger->shouldReceive('info')
            ->once()
            ->with('Dry run: would reset payment for LPA', ['lpa_id' => self::LPA_ID]);
        $this->metricsLogger->shouldReceive('paymentUnsuccessfulMopUp')
            ->once()
            ->with((string) self::LPA_ID, self::GATEWAY_REFERENCE, Mockery::type(PaymentResponse::class));

        $this->assertSame(0, $this->runCommand(true));
    }

    public function testUnsuccessfulPaymentUpdateFailureIsLogged(): void
    {
        $this->givenAbandonedLpa();
        $this->givenGovPayPayment(PaymentResponse::STATUS_FAILED);

        $exception = new Exception('db down');
        $this->applicationData->shouldReceive('update')->once()->andThrow($exception);
        $this->logger->shouldReceive('error')
            ->once()
            ->with('Failed to reset LPA payment', ['lpa_id' => self::LPA_ID, 'exception' => $exception]);
        $this->metricsLogger->shouldReceive('paymentUnsuccessfulMopUp')->once();

        $this->assertSame(0, $this->runCommand());
    }

    public function testPaymentStillInProgressIsSkipped(): void
    {
        $this->givenAbandonedLpa();
        $this->givenGovPayPayment(PaymentResponse::STATUS_STARTED, false);

        $this->applicationData->shouldNotReceive('update');
        $this->metricsLogger->shouldNotReceive('paymentSucceededMopUp');
        $this->metricsLogger->shouldNotReceive('paymentUnsuccessfulMopUp');
        $this->logger->shouldReceive('info')->once()->with('Payment in progress for LPA, skipping', [
            'lpa_id' => self::LPA_ID,
            'gateway_reference' => self::GATEWAY_REFERENCE,
            'status' => PaymentResponse::STATUS_STARTED,
            'finished' => false,
        ]);

        $this->assertSame(0, $this->runCommand());
    }

    public function testCompletionLogCountsSuccessfulPayments(): void
    {
        $this->givenAbandonedLpa();
        $this->givenGovPayPayment(PaymentResponse::STATUS_SUCCESS);
        $this->applicationData->shouldReceive('update')->once();
        $this->metricsLogger->shouldReceive('paymentSucceededMopUp')->once();
        $this->logger->shouldReceive('info')->once()->with(
            'Payment mop up finished',
            ['successfully_processed' => 1, 'payments_reset' => 0]
        );

        $this->assertSame(0, $this->runCommand());
    }

    public function testCompletionLogCountsUnsuccessfulPayments(): void
    {
        $this->givenAbandonedLpa();
        $this->givenGovPayPayment(PaymentResponse::STATUS_FAILED);
        $this->applicationData->shouldReceive('update')->once();
        $this->metricsLogger->shouldReceive('paymentUnsuccessfulMopUp')->once();
        $this->logger->shouldReceive('info')->once()->with(
            'Payment mop up finished',
            ['successfully_processed' => 0, 'payments_reset' => 1]
        );

        $this->assertSame(0, $this->runCommand());
    }

    public function testCompletionLogDoesNotCountSkippedPayments(): void
    {
        $this->givenAbandonedLpa();
        $this->payClient->shouldReceive('getPayment')->once()->andReturn(null);
        $this->logger->shouldReceive('warning')->once();
        $this->logger->shouldReceive('info')->once()->with(
            'Payment mop up finished',
            ['successfully_processed' => 0, 'payments_reset' => 0]
        );

        $this->assertSame(0, $this->runCommand());
    }

    public function testPaymentNotFoundAtGovPayIsSkipped(): void
    {
        $this->givenAbandonedLpa();
        $this->payClient->shouldReceive('getPayment')->once()->with(self::GATEWAY_REFERENCE)->andReturn(null);

        $this->applicationData->shouldNotReceive('update');
        $this->metricsLogger->shouldNotReceive('paymentSucceededMopUp');
        $this->metricsLogger->shouldNotReceive('paymentUnsuccessfulMopUp');
        $this->logger->shouldReceive('warning')->once()->with(
            'GOV.UK Pay has no record of payment for LPA, skipping',
            [
                'lpa_id' => self::LPA_ID,
                'gateway_reference' => self::GATEWAY_REFERENCE,
            ]
        );

        $this->assertSame(0, $this->runCommand());
    }
}
