<?php

declare(strict_types=1);

namespace AppTest\Service\Payment\Helper;

use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use App\Service\Lpa\Application as LpaApplicationService;
use App\Service\Lpa\PaymentCommunication;
use App\Service\Payment\CardPayments;
use App\Service\Payment\Helper\CheckoutHelper;
use GuzzleHttp\Psr7\Uri;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use MakeShared\DataModel\Common\EmailAddress;
use MakeShared\DataModel\Lpa\Document\Document;
use MakeShared\DataModel\Lpa\Lpa;
use MakeShared\DataModel\Lpa\Payment\Calculator;
use MakeShared\DataModel\Lpa\Payment\Payment;
use MakeShared\GovPay\Client as GovPayClient;
use MakeShared\GovPay\Response\Payment as GovPayPayment;
use MakeShared\Logging\MetricsLogger;
use MakeSharedTest\DataModel\FixturesData;
use Mezzio\Helper\UrlHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class CheckoutHelperTest extends TestCase
{
    private const int IF_MATCH_VERSION = 5;

    private Stub&LpaApplicationService $lpaApplicationService;
    private Stub&PaymentCommunication $paymentCommunication;
    private Stub&UrlHelper $urlHelper;
    private Stub&GovPayClient $paymentClient;
    private Stub&LoggerInterface $logger;
    private Stub&CardPayments $cardPayments;
    private Stub&MetricsLogger $metricsLogger;
    private CheckoutHelper $helper;

    protected function setUp(): void
    {
        $this->lpaApplicationService = $this->createStub(LpaApplicationService::class);
        $this->paymentCommunication = $this->createStub(PaymentCommunication::class);
        $this->urlHelper = $this->createStub(UrlHelper::class);
        $this->paymentClient = $this->createStub(GovPayClient::class);
        $this->cardPayments = $this->createStub(CardPayments::class);
        $this->logger = $this->createStub(LoggerInterface::class);
        $this->metricsLogger = $this->createStub(MetricsLogger::class);

        $this->helper = $this->createHelper();
    }

    private function createHelper(
        ?LpaApplicationService $lpaApplicationService = null,
        ?PaymentCommunication $paymentCommunication = null,
        ?UrlHelper $urlHelper = null,
        ?GovPayClient $paymentClient = null,
        ?CardPayments $cardPayments = null,
        ?LoggerInterface $logger = null,
        ?MetricsLogger $metricsLogger = null,
    ): CheckoutHelper {
        return new CheckoutHelper(
            $lpaApplicationService ?? $this->lpaApplicationService,
            $paymentCommunication ?? $this->paymentCommunication,
            $urlHelper ?? $this->urlHelper,
            $paymentClient ?? $this->paymentClient,
            $cardPayments ?? $this->cardPayments,
            $logger ?? $this->logger,
            $metricsLogger ?? $this->metricsLogger,
        );
    }

    public function testFinishCheckoutLocksSendsEmailAndRedirectsToComplete(): void
    {
        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $paymentCommunication = $this->createMock(PaymentCommunication::class);
        $urlHelper = $this->createMock(UrlHelper::class);
        $lpa = $this->createCompleteLpa();
        $request = $this->createRequest($lpa, 'lpa/checkout');

        $lpaApplicationService->expects($this->once())->method('lockLpa')->with($lpa, self::IF_MATCH_VERSION);
        $paymentCommunication->expects($this->once())->method('sendRegistrationCompleteEmail')->with($lpa);
        $urlHelper->expects($this->once())
            ->method('generate')
            ->with('lpa/complete', ['lpa-id' => $lpa->getId()])
            ->willReturn('/lpa/91333263035/complete');

        $response = $this->createHelper(lpaApplicationService: $lpaApplicationService, paymentCommunication: $paymentCommunication, urlHelper: $urlHelper)->finishCheckout($lpa, $request, self::IF_MATCH_VERSION);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/lpa/91333263035/complete', $response->getHeaderLine('location'));
    }

    public function testConfirmAndPayByChequeThrowsWhenSetPaymentFails(): void
    {
        $lpa = $this->createCompleteLpa();

        $this->lpaApplicationService->method('setPayment')->willReturn(false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'API client failed to set payment details for id: ' . $lpa->getId()
            . ' in App\Service\Payment\Helper\CheckoutHelper'
        );

        $this->helper->confirmAndPayByCheque($lpa, $this->createRequest($lpa, ''), self::IF_MATCH_VERSION);
    }

    public function testConfirmAndPayByChequeAmountChangeResetsGatewayReference(): void
    {
        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $logger = $this->createMock(LoggerInterface::class);
        $lpa = $this->createCompleteLpa();
        $lpa->getPayment()->setGatewayReference('old-ref');
        $lpa->getPayment()->setAmount(99999.0);

        $logger->expects($this->once())->method('info');

        $twice = $this->exactly(2);
        $lpaApplicationService->expects($twice)
            ->method('setPayment')
            ->willReturnCallback(
                function (Lpa $_lpa, Payment $_payment, int $_version) use ($twice, $lpa): bool {
                    /** @psalm-suppress InternalMethod */
                    switch ($twice->numberOfInvocations()) {
                        case 1:
                            $this->assertEquals($lpa, $_lpa);
                            $this->assertNull($_payment->getGatewayReference());
                            $this->assertSame(self::IF_MATCH_VERSION, $_version);
                            return true;

                        case 2:
                            $this->assertEquals($lpa, $_lpa);
                            $this->assertNull($_payment->getGatewayReference());
                            $this->assertSame(self::IF_MATCH_VERSION + 1, $_version);
                            return true;
                    }
                    return false;
                }
            );

        $this->createHelper(lpaApplicationService: $lpaApplicationService, logger: $logger)->confirmAndPayByCheque($lpa, $this->createRequest($lpa), self::IF_MATCH_VERSION);
    }

    public function testConfirmAndPayByChequeLocksLpaAndRedirectsToComplete(): void
    {
        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $paymentCommunication = $this->createMock(PaymentCommunication::class);
        $urlHelper = $this->createMock(UrlHelper::class);
        $lpa = $this->createCompleteLpa();

        $lpaApplicationService->method('setPayment')->willReturn(true);

        $lpaApplicationService->expects($this->once())->method('lockLpa')->with($lpa, self::IF_MATCH_VERSION + 1);
        $paymentCommunication->expects($this->once())->method('sendRegistrationCompleteEmail')->with($lpa);
        $urlHelper->expects($this->once())
            ->method('generate')
            ->with('lpa/complete', ['lpa-id' => $lpa->getId()])
            ->willReturn('/lpa/91333263035/complete');

        $response = $this->createHelper(lpaApplicationService: $lpaApplicationService, paymentCommunication: $paymentCommunication, urlHelper: $urlHelper)->confirmAndPayByCheque($lpa, $this->createRequest($lpa), self::IF_MATCH_VERSION);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('complete', $response->getHeaderLine('location'));
    }

    public function testConfirmAndPayByCardNoExistingGatewayReferenceCreatesNewPayment(): void
    {
        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $paymentClient = $this->createMock(GovPayClient::class);
        $lpa = $this->createCompleteLpa();

        $govPayPayment = $this->makeGovPayPayment([
            'payment_id' => 'new-id',
            'state' => ['status' => 'created', 'finished' => false],
            '_links' => ['next_url' => ['href' => 'https://pay.gov.uk/pay']],
        ]);

        $paymentClient->expects($this->once())
            ->method('createPayment')
            ->with(
                9200,
                '91333263035',
                'Property and financial affairs LPA for Hon Ayden Armstrong',
                new Uri('https://example.com/lpa/91333263035/checkout/pay/response'),
            )
            ->willReturn($govPayPayment);
        $lpaApplicationService->expects($this->once())->method('updateApplication');
        $this->urlHelper->method('generate')
            ->willReturnMap([
                ['lpa/checkout/pay/response', ['lpa-id' => $lpa->getId()], '/lpa/91333263035/checkout/pay/response'],
            ]);

        $response = $this->createHelper(lpaApplicationService: $lpaApplicationService, paymentClient: $paymentClient)->confirmAndPayByCard($lpa, $this->createRequest($lpa), self::IF_MATCH_VERSION);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('pay.gov.uk', $response->getHeaderLine('location'));
    }

    public function testConfirmAndPayByCardPadsIdWhenTooShort(): void
    {
        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $paymentClient = $this->createMock(GovPayClient::class);
        $lpa = $this->createCompleteLpa();
        $lpa->setId(1);

        $govPayPayment = $this->makeGovPayPayment([
            'payment_id' => 'new-id',
            'state' => ['status' => 'created', 'finished' => false],
            '_links' => ['next_url' => ['href' => 'https://pay.gov.uk/pay']],
        ]);

        $paymentClient->expects($this->once())
            ->method('createPayment')
            ->with(
                9200,
                '00000000001',
                'Property and financial affairs LPA for Hon Ayden Armstrong',
                new Uri('https://example.com/lpa/91333263035/checkout/pay/response'),
            )
            ->willReturn($govPayPayment);
        $lpaApplicationService->expects($this->once())->method('updateApplication');
        $this->urlHelper->method('generate')
            ->willReturnMap([
                ['lpa/checkout/pay/response', ['lpa-id' => $lpa->getId()], '/lpa/91333263035/checkout/pay/response'],
            ]);

        $response = $this->createHelper(lpaApplicationService: $lpaApplicationService, paymentClient: $paymentClient)->confirmAndPayByCard($lpa, $this->createRequest($lpa), self::IF_MATCH_VERSION);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('pay.gov.uk', $response->getHeaderLine('location'));
    }

    public function testConfirmAndPayByCardThrowsExceptionWhenLpaIdTooLong(): void
    {
        $lpa = $this->createCompleteLpa();
        $lpa->setId(123451234512);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('LPA ID is too long');
        $this->helper->confirmAndPayByCard($lpa, $this->createRequest($lpa), self::IF_MATCH_VERSION);
    }

    public function testConfirmAndPayByCardExistingGatewayReferenceNullThrowsException(): void
    {
        $lpa = $this->createCompleteLpa();
        $lpa->getPayment()->setGatewayReference('existing-ref');

        $this->paymentClient->method('getPayment')->willReturn(null);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid GovPay payment reference: existing-ref');

        $this->helper->confirmAndPayByCard($lpa, $this->createRequest($lpa), self::IF_MATCH_VERSION);
    }

    public function testConfirmAndPayByCardExistingSuccessfulPaymentRecordsAndFinishesCheckout(): void
    {
        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $paymentCommunication = $this->createMock(PaymentCommunication::class);
        $urlHelper = $this->createMock(UrlHelper::class);
        $cardPayments = $this->createMock(CardPayments::class);
        $metricsLogger = $this->createMock(MetricsLogger::class);
        $lpa = $this->createCompleteLpa();
        $lpa->getPayment()->setGatewayReference('existing-ref');

        $govPayPayment = $this->makeGovPayPayment([
            'payment_id' => 'existing-ref',
            'reference' => 'ref-123',
            'email' => 'user@example.com ',
            'state' => ['status' => 'success', 'finished' => true],
            '_links' => [],
        ]);

        $lpaApplicationService->expects($this->once())->method('lockLpa')->with($lpa, self::IF_MATCH_VERSION + 1);
        $paymentCommunication->expects($this->once())->method('sendRegistrationCompleteEmail')->with($lpa);
        $urlHelper->expects($this->once())
            ->method('generate')
            ->with('lpa/complete', ['lpa-id' => $lpa->getId()])
            ->willReturn('/lpa/91333263035/complete');

        $metricsLogger->expects($this->once())
            ->method('paymentSucceeded')
            ->with(
                (string) $lpa->getId(),
                'existing-ref',
                $govPayPayment,
                'user returned to checkout with successful payment and updated LPA'
            );

        $this->paymentClient->method('getPayment')->willReturn($govPayPayment);

        $cardPayments->expects($this->once())
            ->method('recordSuccessfulPayment')
            ->with($lpa, $govPayPayment)
            ->willReturnCallback(function ($lpa, $payment) {
                $govPayEmail = $payment->email ?? null;
                $email = is_string($govPayEmail) && trim($govPayEmail) !== ''
                    ? new EmailAddress(['address' => strtolower(trim($govPayEmail))])
                    : null;
                $lpa->getPayment()->setEmail($email);
                $lpa->getPayment()->setMethod(Payment::PAYMENT_TYPE_CARD);
                $lpa->getPayment()->setReference($payment->reference);
                return true;
            });

        $response = $this->createHelper(lpaApplicationService: $lpaApplicationService, paymentCommunication: $paymentCommunication, urlHelper: $urlHelper, cardPayments: $cardPayments, metricsLogger: $metricsLogger)->confirmAndPayByCard($lpa, $this->createRequest($lpa), self::IF_MATCH_VERSION);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('complete', $response->getHeaderLine('location'));
    }

    public static function whitespaceEmailProvider(): array
    {
        return [
            'trailing space'         => ['user@example.com ', 'user@example.com'],
            'leading space'          => [' user@example.com', 'user@example.com'],
            'surrounding whitespace' => ["\tuser@example.com\n", 'user@example.com'],
            'mixed case with space'  => ['User@Example.COM ', 'user@example.com'],
        ];
    }

    #[DataProvider('whitespaceEmailProvider')]
    public function testConfirmAndPayByCardExistingSuccessfulPaymentTrimsAndLowercasesEmail(string $govPayEmail, string $expected): void
    {
        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $paymentCommunication = $this->createMock(PaymentCommunication::class);
        $urlHelper = $this->createMock(UrlHelper::class);
        $cardPayments = $this->createMock(CardPayments::class);
        $lpa = $this->createCompleteLpa();
        $lpa->getPayment()->setGatewayReference('existing-ref');

        $govPayPayment = $this->makeGovPayPayment([
            'payment_id' => 'existing-ref',
            'reference'  => 'ref-123',
            'email'      => $govPayEmail,
            'state'      => ['status' => 'success', 'finished' => true],
            '_links'     => [],
        ]);

        $this->paymentClient->method('getPayment')->willReturn($govPayPayment);

        $lpaApplicationService->expects($this->once())->method('lockLpa')->with($lpa, self::IF_MATCH_VERSION + 1);
        $paymentCommunication->expects($this->once())->method('sendRegistrationCompleteEmail')->with($lpa);
        $urlHelper->expects($this->once())
            ->method('generate')
            ->with('lpa/complete', ['lpa-id' => $lpa->getId()])
            ->willReturn('/lpa/' . $lpa->getId() . '/complete');

        $cardPayments->expects($this->once())
            ->method('recordSuccessfulPayment')
            ->with($lpa, $govPayPayment)
            ->willReturnCallback(function ($lpa, $payment) {
                $govPayEmail = $payment->email ?? null;
                $email = is_string($govPayEmail) && trim($govPayEmail) !== ''
                    ? new EmailAddress(['address' => strtolower(trim($govPayEmail))])
                    : null;
                $lpa->getPayment()->setEmail($email);
                $lpa->getPayment()->setMethod(Payment::PAYMENT_TYPE_CARD);
                $lpa->getPayment()->setReference($payment->reference);
                return true;
            });

        $response = $this->createHelper(lpaApplicationService: $lpaApplicationService, paymentCommunication: $paymentCommunication, urlHelper: $urlHelper, cardPayments: $cardPayments)->confirmAndPayByCard($lpa, $this->createRequest($lpa), self::IF_MATCH_VERSION);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame($expected, (string) $lpa->getPayment()->getEmail());
    }

    public static function absentEmailProvider(): array
    {
        return [
            'empty string'    => [''],
            'whitespace only' => ['   '],
            'null'            => [null],
        ];
    }

    #[DataProvider('absentEmailProvider')]
    public function testConfirmAndPayByCardExistingSuccessfulPaymentWithAbsentEmailRecordsWithNull(mixed $govPayEmail): void
    {
        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $paymentCommunication = $this->createMock(PaymentCommunication::class);
        $urlHelper = $this->createMock(UrlHelper::class);
        $cardPayments = $this->createMock(CardPayments::class);
        $lpa = $this->createCompleteLpa();
        $lpa->getPayment()->setGatewayReference('existing-ref');

        $paymentData = [
            'payment_id' => 'existing-ref',
            'reference'  => 'ref-123',
            'state'      => ['status' => 'success', 'finished' => true],
            '_links'     => [],
        ];
        if ($govPayEmail !== null) {
            $paymentData['email'] = $govPayEmail;
        }

        $govPayPayment = $this->makeGovPayPayment($paymentData);

        $this->paymentClient->method('getPayment')->willReturn($govPayPayment);

        $lpaApplicationService->expects($this->once())->method('lockLpa')->with($lpa, self::IF_MATCH_VERSION + 1);
        $paymentCommunication->expects($this->once())->method('sendRegistrationCompleteEmail')->with($lpa);
        $urlHelper->expects($this->once())
            ->method('generate')
            ->with('lpa/complete', ['lpa-id' => $lpa->getId()])
            ->willReturn('/lpa/' . $lpa->getId() . '/complete');

        $cardPayments->expects($this->once())
            ->method('recordSuccessfulPayment')
            ->with($lpa, $govPayPayment)
            ->willReturnCallback(function ($lpa, $payment) {
                $govPayEmail = $payment->email ?? null;
                $email = is_string($govPayEmail) && trim($govPayEmail) !== ''
                    ? new EmailAddress(['address' => strtolower(trim($govPayEmail))])
                    : null;
                $lpa->getPayment()->setEmail($email);
                $lpa->getPayment()->setMethod(Payment::PAYMENT_TYPE_CARD);
                $lpa->getPayment()->setReference($payment->reference);
                return true;
            });

        $this->logger->method('info');

        $response = $this->createHelper(lpaApplicationService: $lpaApplicationService, paymentCommunication: $paymentCommunication, urlHelper: $urlHelper, cardPayments: $cardPayments)->confirmAndPayByCard($lpa, $this->createRequest($lpa), self::IF_MATCH_VERSION);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertNull($lpa->getPayment()->getEmail());
    }

    public function testConfirmAndPayByCardExistingSuccessfulPaymentWithMalformedEmailIsPassedThrough(): void
    {
        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $paymentCommunication = $this->createMock(PaymentCommunication::class);
        $urlHelper = $this->createMock(UrlHelper::class);
        $cardPayments = $this->createMock(CardPayments::class);
        $lpa = $this->createCompleteLpa();
        $lpa->getPayment()->setGatewayReference('existing-ref');

        $govPayPayment = $this->makeGovPayPayment([
            'payment_id' => 'existing-ref',
            'reference'  => 'ref-123',
            'email'      => 'not-a-valid-email',
            'state'      => ['status' => 'success', 'finished' => true],
            '_links'     => [],
        ]);

        $this->paymentClient->method('getPayment')->willReturn($govPayPayment);

        $lpaApplicationService->expects($this->once())->method('lockLpa')->with($lpa, self::IF_MATCH_VERSION + 1);
        $paymentCommunication->expects($this->once())->method('sendRegistrationCompleteEmail')->with($lpa);
        $urlHelper->expects($this->once())
            ->method('generate')
            ->with('lpa/complete', ['lpa-id' => $lpa->getId()])
            ->willReturn('/lpa/' . $lpa->getId() . '/complete');

        $cardPayments->expects($this->once())
            ->method('recordSuccessfulPayment')
            ->with($lpa, $govPayPayment)
            ->willReturnCallback(function ($lpa, $payment) {
                $govPayEmail = $payment->email ?? null;
                $email = is_string($govPayEmail) && trim($govPayEmail) !== ''
                    ? new EmailAddress(['address' => strtolower(trim($govPayEmail))])
                    : null;
                $lpa->getPayment()->setEmail($email);
                $lpa->getPayment()->setMethod(Payment::PAYMENT_TYPE_CARD);
                $lpa->getPayment()->setReference($payment->reference);
                return true;
            });

        $response = $this->createHelper(lpaApplicationService: $lpaApplicationService, paymentCommunication: $paymentCommunication, urlHelper: $urlHelper, cardPayments: $cardPayments)->confirmAndPayByCard($lpa, $this->createRequest($lpa), self::IF_MATCH_VERSION);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('not-a-valid-email', (string) $lpa->getPayment()->getEmail());
    }

    public function testConfirmAndPayByCardExistingUnfinishedPaymentRedirectsToPaymentPage(): void
    {
        $cardPayments = $this->createMock(CardPayments::class);
        $lpa = $this->createCompleteLpa();
        $lpa->getPayment()->setGatewayReference('existing-ref');

        $govPayPayment = $this->makeGovPayPayment([
            'payment_id' => 'existing-ref',
            'state' => ['status' => 'started', 'finished' => false],
            '_links' => ['next_url' => ['href' => 'https://pay.gov.uk/existing']],
        ]);

        $this->paymentClient->method('getPayment')->willReturn($govPayPayment);
        $cardPayments->expects($this->never())->method('recordSuccessfulPayment');

        $response = $this->createHelper(cardPayments: $cardPayments)->confirmAndPayByCard($lpa, $this->createRequest($lpa), self::IF_MATCH_VERSION);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('https://pay.gov.uk/existing', $response->getHeaderLine('location'));
    }

    public function testConfirmAndPayByCardFinishedUnsuccessfulPaymentCreatesNewPayment(): void
    {
        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $paymentClient = $this->createMock(GovPayClient::class);
        $cardPayments = $this->createMock(CardPayments::class);
        $lpa = $this->createCompleteLpa();
        $lpa->getPayment()->setGatewayReference('finished-ref');

        $existingPayment = $this->makeGovPayPayment([
            'payment_id' => 'finished-ref',
            'state' => ['status' => 'failed', 'finished' => true],
            '_links' => [],
        ]);
        $paymentClient->method('getPayment')->willReturn($existingPayment);

        $newPayment = $this->makeGovPayPayment([
            'payment_id' => 'new-id',
            'state' => ['status' => 'created', 'finished' => false],
            '_links' => ['next_url' => ['href' => 'https://pay.gov.uk/new']],
        ]);
        $paymentClient->expects($this->once())->method('createPayment')->willReturn($newPayment);
        $lpaApplicationService->expects($this->once())->method('updateApplication');
        $cardPayments->expects($this->never())->method('recordSuccessfulPayment');
        $this->urlHelper->method('generate')
            ->willReturnMap([
                ['lpa/checkout/pay/response', ['lpa-id' => $lpa->getId()], '/lpa/91333263035/checkout/pay/response'],
            ]);

        $response = $this->createHelper(lpaApplicationService: $lpaApplicationService, paymentClient: $paymentClient, cardPayments: $cardPayments)->confirmAndPayByCard($lpa, $this->createRequest($lpa), self::IF_MATCH_VERSION);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('https://pay.gov.uk/new', $response->getHeaderLine('location'));
    }

    public function testConfirmAndPayNothingThrowsWhenAmountIsNonZero(): void
    {
        $lpa = $this->createCompleteLpa();
        $lpa->payment->amount = 92;

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid option');

        $this->helper->confirmAndPayNothing($lpa, $this->createRequest($lpa), self::IF_MATCH_VERSION);
    }

    public function testConfirmAndPayNothingWithZeroAmountLocksAndRedirects(): void
    {
        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $paymentCommunication = $this->createMock(PaymentCommunication::class);
        $urlHelper = $this->createMock(UrlHelper::class);
        $lpa = $this->createCompleteLpa();
        $lpa->payment->amount = 0;
        $lpa->payment->reducedFeeUniversalCredit = true;

        $lpaApplicationService->expects($this->once())->method('lockLpa')->with($lpa, self::IF_MATCH_VERSION);
        $paymentCommunication->expects($this->once())->method('sendRegistrationCompleteEmail')->with($lpa);
        $urlHelper->expects($this->once())
            ->method('generate')
            ->with('lpa/complete', ['lpa-id' => $lpa->getId()])
            ->willReturn('/lpa/91333263035/complete');

        $response = $this->createHelper(lpaApplicationService: $lpaApplicationService, paymentCommunication: $paymentCommunication, urlHelper: $urlHelper)->confirmAndPayNothing($lpa, $this->createRequest($lpa), self::IF_MATCH_VERSION);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('/lpa/91333263035/complete', $response->getHeaderLine('location'));
    }

    private function createRequest(Lpa $lpa, string $backToForm = '', array $routeOptions = []): ServerRequest
    {
        $flowChecker = $this->createStub(FormFlowChecker::class);
        $flowChecker->method('backToForm')->willReturn($backToForm);
        $flowChecker->method('getRouteOptions')->willReturn($routeOptions);

        return new ServerRequest([], [], 'https://example.com/lpa/' . $lpa->getId() . '/checkout', 'GET')
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $flowChecker);
    }

    private function createCompleteLpa(): Lpa
    {
        $lpa = FixturesData::getPfLpa();
        $lpa->setPayment(new Payment());
        Calculator::calculate($lpa);

        return $lpa;
    }

    private function createIncompleteLpa(): Lpa
    {
        $lpa = new Lpa();
        $lpa->setId(91333263035);
        $lpa->setDocument(new Document());
        $lpa->setPayment(new Payment());

        return $lpa;
    }

    private function makeGovPayPayment(array $data): GovPayPayment
    {
        return new GovPayPayment((array) json_decode((string) json_encode($data)));
    }
}
