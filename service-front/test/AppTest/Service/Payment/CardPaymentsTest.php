<?php

declare(strict_types=1);

namespace AppTest\Service\Payment;

use App\Service\Lpa\Application as LpaApplicationService;
use App\Service\Payment\CardPayments;
use DateTime;
use MakeShared\DataModel\Lpa\Document\Document;
use MakeShared\DataModel\Lpa\Lpa;
use MakeShared\DataModel\Lpa\Payment\Payment;
use MakeShared\GovPay\Client as GovPayClient;
use MakeShared\GovPay\Exception\PayException as GovPayException;
use MakeShared\GovPay\Response\Payment as GovPayPayment;
use MakeSharedTest\DataModel\FixturesData;
use MakeShared\Logging\MetricsLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class CardPaymentsTest extends TestCase
{
    private const string GATEWAY_REFERENCE = '9aphnjaet2k20e31ue3272m28i';
    private const int IF_MATCH_VERSION = 5;

    private Stub&GovPayClient $paymentClient;
    private Stub&LpaApplicationService $lpaApplicationService;
    private Stub&LoggerInterface $logger;
    private Stub&MetricsLogger $metricsLogger;
    private CardPayments $cardPayments;

    protected function setUp(): void
    {
        $this->paymentClient         = $this->createStub(GovPayClient::class);
        $this->lpaApplicationService = $this->createStub(LpaApplicationService::class);
        $this->logger                = $this->createStub(LoggerInterface::class);
        $this->metricsLogger         = $this->createStub(MetricsLogger::class);

        $this->cardPayments = $this->buildCardPayments();
    }

    private function buildCardPayments(
        ?GovPayClient $paymentClient = null,
        ?LpaApplicationService $lpaApplicationService = null,
        ?LoggerInterface $logger = null,
        ?MetricsLogger $metricsLogger = null
    ): CardPayments {
        return new CardPayments(
            $paymentClient ?? $this->paymentClient,
            $lpaApplicationService ?? $this->lpaApplicationService,
            $logger ?? $this->logger,
            $metricsLogger ?? $this->metricsLogger,
        );
    }

    private function makeStrandedLpa(): Lpa
    {
        $lpa = FixturesData::getPfLpa();

        $lpa->setPayment(new Payment());
        $lpa->getPayment()->setAmount(92);
        $lpa->getPayment()->setGatewayReference(self::GATEWAY_REFERENCE);

        $lpa->setLocked(false);
        $lpa->setLockedAt(null);
        $lpa->setCompletedAt(null);

        return $lpa;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function makeGovPayPayment(array $data): GovPayPayment
    {
        return new GovPayPayment((array) json_decode((string) json_encode($data)));
    }

    private function makeSuccessfulGovPayPayment(string $email = 'payer@example.org', int $amount = 9200): GovPayPayment
    {
        return $this->makeGovPayPayment([
            'payment_id' => self::GATEWAY_REFERENCE,
            'reference'  => 'A12345678901', // pragma: allowlist secret
            'email'      => $email,
            'amount'     => $amount,
            'state'      => ['status' => 'success', 'finished' => true],
        ]);
    }

    public function testStrandedLpaIsAwaitingConfirmation(): void
    {
        $this->assertTrue($this->cardPayments->isAwaitingConfirmation($this->makeStrandedLpa()));
    }

    public function testLpaWithNoPaymentObjectIsNotAwaitingConfirmation(): void
    {
        $lpa = $this->makeStrandedLpa();
        $lpa->payment = null;

        $this->assertFalse($this->cardPayments->isAwaitingConfirmation($lpa));
    }

    /**
     * @return array<string, array{string|null}>
     */
    public static function emptyGatewayReferenceProvider(): array
    {
        return [
            'null'       => [null],
            'empty'      => [''],
            'whitespace' => ['   '],
        ];
    }

    #[DataProvider('emptyGatewayReferenceProvider')]
    public function testLpaWithNoUsableGatewayReferenceIsNotAwaitingConfirmation(?string $reference): void
    {
        $lpa = $this->makeStrandedLpa();
        $lpa->getPayment()->setGatewayReference($reference);

        $this->assertFalse($this->cardPayments->isAwaitingConfirmation($lpa));
    }

    public function testLpaWithAPaymentDateIsNotAwaitingConfirmation(): void
    {
        $lpa = $this->makeStrandedLpa();
        $lpa->getPayment()->setDate(new DateTime());

        $this->assertFalse($this->cardPayments->isAwaitingConfirmation($lpa));
    }

    public function testLpaPaidByChequeIsNotAwaitingConfirmation(): void
    {
        $lpa = $this->makeStrandedLpa();
        $lpa->getPayment()->setMethod(Payment::PAYMENT_TYPE_CHEQUE);

        $this->assertFalse($this->cardPayments->isAwaitingConfirmation($lpa));
    }

    public function testLockedLpaIsNotAwaitingConfirmation(): void
    {
        $lpa = $this->makeStrandedLpa();
        $lpa->setLocked(true);

        $this->assertFalse($this->cardPayments->isAwaitingConfirmation($lpa));
    }

    public function testCompletedLpaIsNotAwaitingConfirmation(): void
    {
        $lpa = $this->makeStrandedLpa();
        $lpa->setCompletedAt(new DateTime());

        $this->assertFalse($this->cardPayments->isAwaitingConfirmation($lpa));
    }

    public function testUnfinishedInstrumentIsNotAwaitingConfirmation(): void
    {
        $lpa = new Lpa();
        $lpa->setId(91333263035);
        $lpa->setDocument(new Document());
        $lpa->setPayment(new Payment());
        $lpa->getPayment()->setGatewayReference(self::GATEWAY_REFERENCE);

        $this->assertFalse($lpa->hasFinishedCreation(), 'guard precondition');
        $this->assertFalse($this->cardPayments->isAwaitingConfirmation($lpa));
    }

    public function testNoGovPayCallIsMadeWhenTheLpaIsNotStranded(): void
    {
        $paymentClient = $this->createMock(GovPayClient::class);
        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $cardPayments = $this->buildCardPayments(paymentClient: $paymentClient, lpaApplicationService: $lpaApplicationService);
        $lpa = $this->makeStrandedLpa();
        $lpa->getPayment()->setDate(new DateTime());

        $paymentClient->expects($this->never())->method('getPayment');
        $lpaApplicationService->expects($this->never())->method('updateApplication');

        [$newVersion, $ok] = $cardPayments->recoverCompletedPayment($lpa, self::IF_MATCH_VERSION);
        $this->assertFalse($ok);
        $this->assertEquals(self::IF_MATCH_VERSION, $newVersion);
    }

    public function testSuccessfulPaymentIsRecordedAndReported(): void
    {
        $paymentClient = $this->createMock(GovPayClient::class);
        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $logger = $this->createMock(LoggerInterface::class);
        $cardPayments = $this->buildCardPayments(paymentClient: $paymentClient, lpaApplicationService: $lpaApplicationService, logger: $logger);
        $lpa = $this->makeStrandedLpa();

        $paymentClient->expects($this->once())
            ->method('getPayment')
            ->with(self::GATEWAY_REFERENCE)
            ->willReturn($this->makeSuccessfulGovPayPayment());

        $recorded = null;

        $lpaApplicationService->expects($this->once())
            ->method('updateApplication')
            ->with(
                $lpa->getId(),
                $this->callback(function (array $data) use (&$recorded): bool {
                    $recorded = $data['payment'] ?? null;
                    return is_array($recorded);
                })
            )
            ->willReturn($lpa);

        $logger->expects($this->once())
            ->method('warning')
            ->with($this->stringContains('recorded a completed GOV.UK Pay payment'));

        [$newVersion, $ok] = $cardPayments->recoverCompletedPayment($lpa, self::IF_MATCH_VERSION);
        $this->assertTrue($ok);
        $this->assertEquals(self::IF_MATCH_VERSION + 1, $newVersion);

        $this->assertSame(Payment::PAYMENT_TYPE_CARD, $recorded['method']);
        $this->assertSame('A12345678901', $recorded['reference']); // pragma: allowlist secret
        $this->assertNotNull($recorded['date']);
        $this->assertSame(self::GATEWAY_REFERENCE, $recorded['gatewayReference']);

        $this->assertSame(Payment::PAYMENT_TYPE_CARD, $lpa->getPayment()->getMethod());
        $this->assertInstanceOf(DateTime::class, $lpa->getPayment()->getDate());
        $this->assertSame(9200, $lpa->getPayment()->getAmountPaid());
    }

    public function testNothingIsRecordedWhenGovPayHasNoRecordOfThePayment(): void
    {
        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $logger = $this->createMock(LoggerInterface::class);
        $cardPayments = $this->buildCardPayments(lpaApplicationService: $lpaApplicationService, logger: $logger);
        $lpa = $this->makeStrandedLpa();

        $this->paymentClient->method('getPayment')->willReturn(null);

        $lpaApplicationService->expects($this->never())->method('updateApplication');
        $logger->expects($this->never())->method('warning');

        [$newVersion, $ok] = $cardPayments->recoverCompletedPayment($lpa, self::IF_MATCH_VERSION);
        $this->assertFalse($ok);
        $this->assertEquals(self::IF_MATCH_VERSION, $newVersion);
        $this->assertNull($lpa->getPayment()->getDate());
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function unsuccessfulStatusProvider(): array
    {
        return [
            'created'   => ['created', false],
            'started'   => ['started', false],
            'failed'    => ['failed', true],
            'cancelled' => ['cancelled', true],
            'error'     => ['error', true],
        ];
    }

    #[DataProvider('unsuccessfulStatusProvider')]
    public function testNothingIsRecordedWhenThePaymentDidNotSucceed(string $status, bool $finished): void
    {
        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $logger = $this->createMock(LoggerInterface::class);
        $cardPayments = $this->buildCardPayments(lpaApplicationService: $lpaApplicationService, logger: $logger);
        $lpa = $this->makeStrandedLpa();

        $this->paymentClient->method('getPayment')->willReturn($this->makeGovPayPayment([
            'payment_id' => self::GATEWAY_REFERENCE,
            'state'      => ['status' => $status, 'finished' => $finished],
        ]));

        $lpaApplicationService->expects($this->never())->method('updateApplication');
        $logger->expects($this->never())->method('warning');

        [$newVersion, $ok] = $cardPayments->recoverCompletedPayment($lpa, self::IF_MATCH_VERSION);
        $this->assertFalse($ok);
        $this->assertEquals(self::IF_MATCH_VERSION, $newVersion);
        $this->assertNull($lpa->getPayment()->getMethod());
        $this->assertNull($lpa->getPayment()->getDate());
    }

    public function testAPaymentWithNoReferenceIsNotRecorded(): void
    {
        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $logger = $this->createMock(LoggerInterface::class);
        $cardPayments = $this->buildCardPayments(lpaApplicationService: $lpaApplicationService, logger: $logger);
        $lpa = $this->makeStrandedLpa();

        $this->paymentClient->method('getPayment')->willReturn($this->makeGovPayPayment([
            'payment_id' => self::GATEWAY_REFERENCE,
            'email'      => 'payer@example.org',
            'state'      => ['status' => 'success', 'finished' => true],
        ]));

        $lpaApplicationService->expects($this->never())->method('updateApplication');

        $logger->expects($this->once())
            ->method('warning')
            ->with($this->stringContains('carries no reference'));

        [$newVersion, $ok] = $cardPayments->recoverCompletedPayment($lpa, self::IF_MATCH_VERSION);
        $this->assertFalse($ok);
        $this->assertEquals(self::IF_MATCH_VERSION, $newVersion);
        $this->assertNull($lpa->getPayment()->getMethod());
        $this->assertNull($lpa->getPayment()->getDate());
    }

    /**
     * @return array<string, array{\Throwable}>
     */
    public static function govPayFailureProvider(): array
    {
        return [
            "pay transport error" => [new GovPayException("GOV.UK Pay unreachable", 503)],
            'unexpected'    => [new RuntimeException('connection reset')],
        ];
    }

    #[DataProvider('govPayFailureProvider')]
    public function testAGovPayFailureLeavesTheLpaUntouched(\Throwable $thrown): void
    {
        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $logger = $this->createMock(LoggerInterface::class);
        $cardPayments = $this->buildCardPayments(lpaApplicationService: $lpaApplicationService, logger: $logger);
        $lpa = $this->makeStrandedLpa();

        $this->paymentClient->method('getPayment')->willThrowException($thrown);

        $lpaApplicationService->expects($this->never())->method('updateApplication');

        $logger->expects($this->once())
            ->method('warning')
            ->with($this->stringContains('Payment recovery'));

        [$newVersion, $ok] = $cardPayments->recoverCompletedPayment($lpa, self::IF_MATCH_VERSION);
        $this->assertEquals(self::IF_MATCH_VERSION, $newVersion);
        $this->assertFalse($ok);
        $this->assertNull($lpa->getPayment()->getDate());
    }

    public function testAFailedApiUpdateIsReportedAsCriticalAndDoesNotCompleteCheckout(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $cardPayments = $this->buildCardPayments(logger: $logger);
        $lpa = $this->makeStrandedLpa();

        $this->paymentClient->method('getPayment')->willReturn($this->makeSuccessfulGovPayPayment());
        $this->lpaApplicationService->method('updateApplication')->willReturn(false);

        $logger->expects($this->once())
            ->method('critical')
            ->with($this->stringContains('PAYMENT RECORDING FAILED'));

        $logger->expects($this->never())->method('warning');

        [$newVersion, $ok] = $cardPayments->recoverCompletedPayment($lpa, self::IF_MATCH_VERSION);
        $this->assertEquals(self::IF_MATCH_VERSION, $newVersion);
        $this->assertFalse($ok);
    }

    public function testRecordSuccessfulPayment(): void
    {
        $metricsLogger = $this->createMock(MetricsLogger::class);
        $cardPayments = $this->buildCardPayments(metricsLogger: $metricsLogger);
        $lpa = $this->makeStrandedLpa();

        $metricsLogger->expects($this->never())->method('paymentMismatchAmount');

        $this->lpaApplicationService->method('updateApplication')->willReturn($lpa);

        $this->assertTrue($cardPayments->recordSuccessfulPayment(
            $lpa,
            $this->makeSuccessfulGovPayPayment(),
            self::IF_MATCH_VERSION,
        ));

        $this->assertEquals('payer@example.org', $lpa->getPayment()->getEmail()->getAddress());
        $this->assertEquals(92.0, $lpa->getPayment()->getAmount());
        $this->assertEquals(9200, $lpa->getPayment()->getAmountPaid());
    }

    public function testRecordSuccessfulPaymentWhenChanged(): void
    {
        $metricsLogger = $this->createMock(MetricsLogger::class);
        $cardPayments = $this->buildCardPayments(metricsLogger: $metricsLogger);
        $lpa = $this->makeStrandedLpa();

        $metricsLogger->expects($this->once())
            ->method('paymentMismatchAmount')
            ->with($lpa->getId());

        $this->lpaApplicationService->method('updateApplication')->willReturn($lpa);

        $this->assertTrue($cardPayments->recordSuccessfulPayment(
            $lpa,
            $this->makeSuccessfulGovPayPayment(amount: 4600),
            self::IF_MATCH_VERSION,
        ));

        $this->assertEquals('payer@example.org', $lpa->getPayment()->getEmail()->getAddress());
        $this->assertEquals(92.0, $lpa->getPayment()->getAmount());
        $this->assertEquals(4600, $lpa->getPayment()->getAmountPaid());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function emailNormalisationProvider(): array
    {
        return [
            'mixed case'            => ['Payer@Example.ORG', 'payer@example.org'],
            'surrounding space'     => ['  payer@example.org ', 'payer@example.org'],
        ];
    }

    #[DataProvider('emailNormalisationProvider')]
    public function testGovPayEmailIsNormalisedBeforeItIsStored(string $given, string $expected): void
    {
        $lpa = $this->makeStrandedLpa();

        $this->lpaApplicationService->method('updateApplication')->willReturn($lpa);

        $this->assertTrue($this->cardPayments->recordSuccessfulPayment(
            $lpa,
            $this->makeSuccessfulGovPayPayment($given),
            self::IF_MATCH_VERSION,
        ));

        $this->assertSame($expected, (string) $lpa->getPayment()->getEmail());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unusableEmailProvider(): array
    {
        return [
            'empty'      => [''],
            'whitespace' => ['   '],
        ];
    }

    #[DataProvider('unusableEmailProvider')]
    public function testAnUnusableGovPayEmailIsStoredAsNull(string $given): void
    {
        $lpa = $this->makeStrandedLpa();

        $this->lpaApplicationService->method('updateApplication')->willReturn($lpa);

        $this->cardPayments->recordSuccessfulPayment($lpa, $this->makeSuccessfulGovPayPayment($given), self::IF_MATCH_VERSION);

        $this->assertNull($lpa->getPayment()->getEmail());
    }

    public function testAMissingGovPayEmailIsStoredAsNull(): void
    {
        $lpa = $this->makeStrandedLpa();

        $this->lpaApplicationService->method('updateApplication')->willReturn($lpa);

        $this->cardPayments->recordSuccessfulPayment($lpa, $this->makeGovPayPayment([
            'payment_id' => self::GATEWAY_REFERENCE,
            'reference'  => 'A12345678901', // pragma: allowlist secret
            'amount'     => 1234,
            'state'      => ['status' => 'success', 'finished' => true],
        ]), self::IF_MATCH_VERSION);

        $this->assertNull($lpa->getPayment()->getEmail());
    }
}
