<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa;

use App\Handler\Lpa\FeeReductionHandler;
use App\Middleware\CsrfValidationMiddleware;
use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use App\Form\Lpa\FeeReductionForm;
use App\Service\Lpa\Application as LpaApplicationService;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\JsonResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\Element\Radio;
use Laminas\Form\FormElementManager;
use MakeShared\DataModel\Lpa\Document\Document;
use MakeShared\DataModel\Lpa\Lpa;
use MakeShared\DataModel\Lpa\Payment\Payment;
use Mezzio\Helper\UrlHelper;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class FeeReductionHandlerTest extends TestCase
{
    private const string IF_MATCH_VALUE = '5';

    private TemplateRendererInterface&MockObject $renderer;
    private LpaApplicationService&MockObject $lpaApplicationService;
    private UrlHelper&MockObject $urlHelper;
    private FeeReductionForm&MockObject $form;
    private FeeReductionHandler $handler;

    protected function setUp(): void
    {
        $this->renderer = $this->createMock(TemplateRendererInterface::class);
        $formElementManager = $this->createMock(FormElementManager::class);
        $this->lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $this->urlHelper = $this->createMock(UrlHelper::class);
        $this->form = $this->createMock(FeeReductionForm::class);

        $reductionOptions = $this->createMock(Radio::class);
        $reductionOptions->method('getOptions')->willReturn([
            'value_options' => [
                'reducedFeeReceivesBenefits' => ['value' => 'reducedFeeReceivesBenefits'],
                'reducedFeeUniversalCredit'  => ['value' => 'reducedFeeUniversalCredit'],
                'reducedFeeLowIncome'        => ['value' => 'reducedFeeLowIncome'],
                'notApply'                   => ['value' => 'notApply'],
            ],
        ]);
        $reductionOptions->method('getValue')->willReturn('');

        $this->form->method('get')
            ->with('reductionOptions')
            ->willReturn($reductionOptions);

        $formElementManager
            ->method('get')
            ->willReturn($this->form);

        $this->handler = new FeeReductionHandler(
            $this->renderer,
            $formElementManager,
            $this->lpaApplicationService,
            $this->urlHelper,
        );
    }

    private function createLpa(?Payment $payment = null): Lpa
    {
        $lpa = new Lpa();
        $lpa->id = 91333263035;
        $lpa->document = new Document();
        $lpa->payment = $payment;

        return $lpa;
    }

    private function createRequest(
        string $method = 'GET',
        array $postData = [],
        ?Lpa $lpa = null,
    ): ServerRequest {
        $lpa = $lpa ?? $this->createLpa();

        $flowChecker = $this->createMock(FormFlowChecker::class);
        $flowChecker->method('nextRoute')->willReturn('lpa/checkout');
        $flowChecker->method('getRouteOptions')->willReturn([]);

        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $flowChecker)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/fee-reduction')
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token');

        if ($method === 'POST') {
            $request = $request->withParsedBody($postData);
        }

        return $request;
    }

    public function testWithNoExistingPaymentRendersFormWithoutBind(): void
    {
        $lpa = $this->createLpa();

        $this->form
            ->expects($this->never())
            ->method('bind');

        $this->renderer->method('render')->willReturn('rendered-html');

        $response = $this->handler->handle($this->createRequest('GET', [], $lpa));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());
    }

    public function testWithExistingPaymentReducedFeeReceivesBenefitsBindsCorrectly(): void
    {
        $payment = new Payment();
        $payment->reducedFeeReceivesBenefits = true;
        $payment->reducedFeeAwardedDamages = true;

        $lpa = $this->createLpa($payment);

        $this->form
            ->expects($this->once())
            ->method('bind')
            ->with(['reductionOptions' => 'reducedFeeReceivesBenefits']);

        $this->renderer->method('render')->willReturn('rendered-html');

        $response = $this->handler->handle($this->createRequest('GET', [], $lpa));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testWithExistingPaymentReducedFeeUniversalCreditBindsCorrectly(): void
    {
        $payment = new Payment();
        $payment->reducedFeeUniversalCredit = true;

        $lpa = $this->createLpa($payment);

        $this->form
            ->expects($this->once())
            ->method('bind')
            ->with(['reductionOptions' => 'reducedFeeUniversalCredit']);

        $this->renderer->method('render')->willReturn('rendered-html');

        $response = $this->handler->handle($this->createRequest('GET', [], $lpa));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testWithExistingPaymentReducedFeeLowIncomeBindsCorrectly(): void
    {
        $payment = new Payment();
        $payment->reducedFeeLowIncome = true;

        $lpa = $this->createLpa($payment);

        $this->form
            ->expects($this->once())
            ->method('bind')
            ->with(['reductionOptions' => 'reducedFeeLowIncome']);

        $this->renderer->method('render')->willReturn('rendered-html');

        $response = $this->handler->handle($this->createRequest('GET', [], $lpa));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testWithExistingPaymentNotApplyBindsCorrectly(): void
    {
        $payment = new Payment();
        $payment->reducedFeeReceivesBenefits = false;
        $payment->reducedFeeAwardedDamages = false;
        $payment->reducedFeeUniversalCredit = false;
        $payment->reducedFeeLowIncome = false;

        $lpa = $this->createLpa($payment);

        $this->form
            ->expects($this->once())
            ->method('bind')
            ->with(['reductionOptions' => 'notApply']);

        $this->renderer->method('render')->willReturn('rendered-html');

        $response = $this->handler->handle($this->createRequest('GET', [], $lpa));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testRendersTemplateWithCorrectVariables(): void
    {
        $lpa = $this->createLpa();

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/lpa/fee-reduction/index.twig',
                $this->callback(function (array $params): bool {
                    $this->assertArrayHasKey('form', $params);
                    $this->assertNotNull($params['form']);
                    $this->assertArrayHasKey('reductionOptions', $params);
                    $this->assertNotNull($params['reductionOptions']);
                    $this->assertCount(4, $params['reductionOptions']);
                    $this->assertArrayHasKey('reducedFeeReceivesBenefits', $params['reductionOptions']);
                    $this->assertArrayHasKey('reducedFeeUniversalCredit', $params['reductionOptions']);
                    $this->assertArrayHasKey('reducedFeeLowIncome', $params['reductionOptions']);
                    $this->assertArrayHasKey('notApply', $params['reductionOptions']);
                    return true;
                })
            )
            ->willReturn('rendered-html');

        $this->handler->handle($this->createRequest('GET', [], $lpa));
    }

    public function testInvalidRendersForm(): void
    {
        $lpa = $this->createLpa();

        $this->form->method('isValid')->willReturn(false);

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->willReturn('rendered-html');

        $response = $this->handler->handle(
            $this->createRequest('POST', ['reductionOptions' => 'notApply', 'version' => self::IF_MATCH_VALUE], $lpa)
        );

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    /**
     * @return array<string, array{string, array<string, bool|null>}>
     */
    public static function reductionOptionsProvider(): array
    {
        return [
            'reducedFeeReceivesBenefits' => [
                'reducedFeeReceivesBenefits',
                [
                    'reducedFeeReceivesBenefits' => true,
                    'reducedFeeAwardedDamages'   => true,
                    'reducedFeeLowIncome'        => null,
                    'reducedFeeUniversalCredit'  => null,
                ],
            ],
            'reducedFeeUniversalCredit' => [
                'reducedFeeUniversalCredit',
                [
                    'reducedFeeReceivesBenefits' => false,
                    'reducedFeeAwardedDamages'   => null,
                    'reducedFeeLowIncome'        => false,
                    'reducedFeeUniversalCredit'  => true,
                ],
            ],
            'reducedFeeLowIncome' => [
                'reducedFeeLowIncome',
                [
                    'reducedFeeReceivesBenefits' => false,
                    'reducedFeeAwardedDamages'   => null,
                    'reducedFeeLowIncome'        => true,
                    'reducedFeeUniversalCredit'  => false,
                ],
            ],
            'notApply' => [
                'notApply',
                [
                    'reducedFeeReceivesBenefits' => null,
                    'reducedFeeAwardedDamages'   => null,
                    'reducedFeeLowIncome'        => null,
                    'reducedFeeUniversalCredit'  => null,
                ],
            ],
        ];
    }

    #[DataProvider('reductionOptionsProvider')]
    public function testValidSetsPaymentAndRedirects(
        string $option,
        array $expectedPaymentData,
    ): void {
        $lpa = $this->createLpa();

        $postData = ['reductionOptions' => $option, 'version' => self::IF_MATCH_VALUE];

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn($postData);

        $this->lpaApplicationService
            ->expects($this->once())
            ->method('setPayment')
            ->with(
                $this->anything(),
                $this->callback(function (Payment $payment) use ($expectedPaymentData): bool {
                    $this->assertEquals($expectedPaymentData['reducedFeeReceivesBenefits'], $payment->reducedFeeReceivesBenefits);
                    $this->assertEquals($expectedPaymentData['reducedFeeAwardedDamages'], $payment->reducedFeeAwardedDamages);
                    $this->assertEquals($expectedPaymentData['reducedFeeLowIncome'], $payment->reducedFeeLowIncome);
                    $this->assertEquals($expectedPaymentData['reducedFeeUniversalCredit'], $payment->reducedFeeUniversalCredit);
                    return true;
                })
            )
            ->willReturn(true);

        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/checkout');

        $response = $this->handler->handle(
            $this->createRequest('POST', $postData, $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('/lpa/91333263035/checkout', $response->getHeaderLine('Location'));
    }

    public function testValidWithNoChangeSkipsSaveAndRedirects(): void
    {
        $payment = new Payment([
            'reducedFeeReceivesBenefits' => null,
            'reducedFeeAwardedDamages'   => null,
            'reducedFeeLowIncome'        => null,
            'reducedFeeUniversalCredit'  => null,
        ]);

        $lpa = $this->createLpa($payment);

        $postData = ['reductionOptions' => 'notApply', 'version' => self::IF_MATCH_VALUE];

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn($postData);

        $this->lpaApplicationService
            ->expects($this->never())
            ->method('setPayment');

        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/checkout');

        $response = $this->handler->handle(
            $this->createRequest('POST', $postData, $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testValidWithChangedOptionSavesAndRedirects(): void
    {
        $payment = new Payment([
            'reducedFeeReceivesBenefits' => null,
            'reducedFeeAwardedDamages'   => null,
            'reducedFeeLowIncome'        => null,
            'reducedFeeUniversalCredit'  => null,
        ]);

        $lpa = $this->createLpa($payment);

        $postData = ['reductionOptions' => 'reducedFeeLowIncome', 'version' => self::IF_MATCH_VALUE];

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn($postData);

        $this->lpaApplicationService
            ->expects($this->once())
            ->method('setPayment')
            ->willReturn(true);

        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/checkout');

        $response = $this->handler->handle(
            $this->createRequest('POST', $postData, $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testValidApiFailureThrowsException(): void
    {
        $lpa = $this->createLpa();

        $postData = ['reductionOptions' => 'reducedFeeReceivesBenefits', 'version' => self::IF_MATCH_VALUE];

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn($postData);

        $this->lpaApplicationService
            ->method('setPayment')
            ->willReturn(false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'API client failed to set payment details for id: 91333263035 in FeeReductionHandler'
        );

        $this->handler->handle(
            $this->createRequest('POST', $postData, $lpa)
        );
    }

    public function testValidXmlHttpRequestReturnsJsonResponse(): void
    {
        $lpa = $this->createLpa();

        $postData = ['reductionOptions' => 'notApply', 'version' => self::IF_MATCH_VALUE];

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn($postData);

        $this->lpaApplicationService
            ->method('setPayment')
            ->willReturn(true);

        $flowChecker = $this->createMock(FormFlowChecker::class);
        $flowChecker->method('nextRoute')->willReturn('lpa/checkout');
        $flowChecker->method('getRouteOptions')->willReturn([]);

        $request = (new ServerRequest())
            ->withMethod('POST')
            ->withParsedBody($postData)
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $flowChecker)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/fee-reduction')
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token');

        $response = $this->handler->handle($request);

        $this->assertInstanceOf(JsonResponse::class, $response);
    }

    public function testWithNullParsedBodyHandlesGracefully(): void
    {
        $lpa = $this->createLpa();

        $this->form->method('isValid')->willReturn(false);

        $this->renderer->method('render')->willReturn('rendered-html');

        $flowChecker = $this->createStub(FormFlowChecker::class);

        $request = (new ServerRequest())
            ->withMethod('POST')
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $flowChecker)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/fee-reduction')
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token');

        $response = $this->handler->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testDoesNotBindExistingPaymentOnPost(): void
    {
        $payment = new Payment();
        $payment->reducedFeeLowIncome = true;

        $lpa = $this->createLpa($payment);

        $postData = ['reductionOptions' => 'notApply', 'version' => self::IF_MATCH_VALUE];

        $this->form
            ->expects($this->never())
            ->method('bind');

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn($postData);

        $this->lpaApplicationService->method('setPayment')->willReturn(true);
        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/checkout');

        $this->handler->handle($this->createRequest('POST', $postData, $lpa));
    }
}
