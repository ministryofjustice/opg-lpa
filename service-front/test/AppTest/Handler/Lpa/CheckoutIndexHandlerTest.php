<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa;

use App\Handler\Lpa\CheckoutIndexHandler;
use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use App\Service\Payment\CardPayments;
use App\Service\Payment\Helper\CheckoutHelper;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\Element\Submit;
use Laminas\Form\FormElementManager;
use MakeShared\DataModel\Lpa\Lpa;
use MakeShared\DataModel\Lpa\Payment\Calculator;
use MakeShared\DataModel\Lpa\Payment\Payment;
use MakeSharedTest\DataModel\FixturesData;
use Mezzio\Helper\UrlHelper;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class CheckoutIndexHandlerTest extends TestCase
{
    private Stub&TemplateRendererInterface $renderer;
    private Stub&FormElementManager $formElementManager;
    private Stub&UrlHelper $urlHelper;
    private Stub&CardPayments $cardPayments;
    private Stub&CheckoutHelper $checkoutHelper;
    private Stub&FormFlowChecker $flowChecker;
    private CheckoutIndexHandler $handler;

    protected function setUp(): void
    {
        $this->renderer = $this->createStub(TemplateRendererInterface::class);
        $this->formElementManager = $this->createStub(FormElementManager::class);
        $this->urlHelper = $this->createStub(UrlHelper::class);
        $this->cardPayments = $this->createStub(CardPayments::class);
        $this->checkoutHelper = $this->createStub(CheckoutHelper::class);
        $this->flowChecker = $this->createStub(FormFlowChecker::class);

        $this->handler = $this->createHandler();
    }

    private function createHandler(
        ?TemplateRendererInterface $renderer = null,
        ?UrlHelper $urlHelper = null,
        ?CardPayments $cardPayments = null,
        ?CheckoutHelper $checkoutHelper = null,
        ?FormElementManager $formElementManager = null,
    ): CheckoutIndexHandler {
        return new CheckoutIndexHandler(
            $renderer ?? $this->renderer,
            $formElementManager ?? $this->formElementManager,
            $urlHelper ?? $this->urlHelper,
            $cardPayments ?? $this->cardPayments,
            $checkoutHelper ?? $this->checkoutHelper,
            $this->createStub(LoggerInterface::class),
        );
    }

    private function createCompleteLpa(): Lpa
    {
        $lpa = FixturesData::getPfLpa();
        $lpa->setPayment(new Payment());
        Calculator::calculate($lpa);
        return $lpa;
    }

    private function createRepeatApplicationLpa(): Lpa
    {
        $lpa = $this->createCompleteLpa();
        $lpa->setRepeatCaseNumber(123456);
        return $lpa;
    }

    private function createRequest(string $method, Lpa $lpa, array $postData = []): ServerRequest
    {
        $request = new ServerRequest([], [], 'https://example.com/lpa/' . $lpa->getId() . '/checkout', $method)
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $this->flowChecker)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/checkout');

        if ($method === 'POST') {
            $request = $request->withParsedBody($postData);
        }

        return $request;
    }

    private function stubFormElementManager(Stub $form): void
    {
        $this->formElementManager->method('get')->willReturnCallback(
            fn(string $name): mixed => $name === 'App\Form\Lpa\BlankMainFlowForm' ? $form : null
        );
    }

    private function mockForm(): Stub
    {
        $submitElement = $this->createStub(Submit::class);
        $submitElement->method('setAttribute')->willReturnSelf();

        $form = $this->createStub(\App\Form\Lpa\BlankMainFlowForm::class);
        $form->method('setAttribute')->willReturnSelf();
        $form->method('get')->willReturnMap([['submit', $submitElement]]);

        $this->stubFormElementManager($form);

        return $form;
    }

    public function testRecoveredPaymentRedirectsToFinishCheckout(): void
    {
        $cardPayments = $this->createMock(CardPayments::class);
        $checkoutHelper = $this->createMock(CheckoutHelper::class);
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $lpa = $this->createCompleteLpa();
        $finishResponse = new RedirectResponse('/lpa/123/complete');

        $cardPayments->expects($this->once())
            ->method('recoverCompletedPayment')
            ->with($lpa)
            ->willReturn([6, true]);

        $checkoutHelper->expects($this->once())
            ->method('finishCheckout')
            ->with($lpa, $this->isInstanceOf(ServerRequest::class), 6)
            ->willReturn($finishResponse);

        $renderer->expects($this->never())->method('render');

        $response = $this->createHandler($renderer, null, $cardPayments, $checkoutHelper)->handle($this->createRequest('GET', $lpa));
        $this->assertSame($finishResponse, $response);
    }

    public function testPostWithIncompleteLpaRedirectsToMoreInfoRequired(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $lpa = $this->createCompleteLpa();

        $urlHelper = $this->createMock(UrlHelper::class);
        $urlHelper->expects($this->atLeastOnce())
            ->method('generate')
            ->with('lpa/more-info-required', ['lpa-id' => $lpa->getId()])
            ->willReturn('blah');
        $this->cardPayments->method('recoverCompletedPayment')->willReturn([5, false]);
        $this->flowChecker->method('backToForm')->willReturn('lpa/something');

        $renderer->expects($this->never())->method('render');

        $response = $this->createHandler($renderer, $urlHelper)->handle($this->createRequest('POST', $lpa, ['version' => '6']));
        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('blah', $response->getHeaderLine('location'));
    }

    public function testGetRendersCheckoutForm(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $lpa = $this->createCompleteLpa();
        $this->mockForm();

        $this->cardPayments->method('recoverCompletedPayment')->willReturn([5, false]);
        $this->flowChecker->method('backToForm')->willReturn('lpa/checkout');
        $this->urlHelper->method('generate')->willReturn('/lpa/123/checkout/pay');
        $renderer->expects($this->once())
            ->method('render')
            ->with('application/authenticated/lpa/checkout/index.twig', $this->anything())
            ->willReturn('html');

        $response = $this->createHandler($renderer)->handle($this->createRequest('GET', $lpa));
        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostWithCompleteLpaRendersCheckoutForm(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $lpa = $this->createCompleteLpa();
        $this->mockForm();

        $this->cardPayments->method('recoverCompletedPayment')->willReturn([5, false]);
        $this->flowChecker->method('backToForm')->willReturn('lpa/checkout');
        $this->urlHelper->method('generate')->willReturn('/lpa/123/checkout/pay');
        $renderer->expects($this->once())
            ->method('render')
            ->with('application/authenticated/lpa/checkout/index.twig', $this->anything())
            ->willReturn('html');

        $response = $this->createHandler($renderer)->handle($this->createRequest('POST', $lpa, ['version' => '6']));
        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public static function actionProvider(): array
    {
        return [
            ['cheque', 'confirmAndPayByCheque'],
            ['card', 'confirmAndPayByCard'],
            ['finish', 'confirmAndPayNothing'],
        ];
    }

    #[DataProvider('actionProvider')]
    public function testPostWithActionDoesCheckOut(string $action, string $method): void
    {
        $redirect = new RedirectResponse('');

        $lpa = $this->createCompleteLpa();
        $this->mockForm();

        $request = $this->createRequest('POST', $lpa, ['action' => $action, 'version' => '6']);

        $this->cardPayments->method('recoverCompletedPayment')->willReturn([5, false]);
        $this->flowChecker->method('backToForm')->willReturn('lpa/checkout');
        $checkoutHelper = $this->createMock(CheckoutHelper::class);
        $checkoutHelper->expects($this->once())->method($method)->with($lpa, $request, 5)->willReturn($redirect);

        $response = $this->createHandler(null, null, null, $checkoutHelper)->handle($request);
        $this->assertEquals($redirect, $response);
    }

    public function testFormIsConfiguredWithCorrectActionAndClass(): void
    {
        $lpa = $this->createCompleteLpa();

        $this->cardPayments->method('recoverCompletedPayment')->willReturn([5, false]);
        $this->flowChecker->method('backToForm')->willReturn('lpa/checkout');
        $this->urlHelper->method('generate')->willReturn('/lpa/123/checkout/pay');
        $this->renderer->method('render')->willReturn('html');

        $formSetAttributes = [];
        $form = $this->createStub(\App\Form\Lpa\BlankMainFlowForm::class);
        $form->method('setAttribute')->willReturnCallback(
            function (string $key, $value) use (&$formSetAttributes, $form) {
                $formSetAttributes[] = [$key, $value];
                return $form;
            }
        );

        $submitSetAttributes = [];
        $submitElement = $this->createStub(Submit::class);
        $submitElement->method('setAttribute')->willReturnCallback(
            function (string $key, $value) use (&$submitSetAttributes, $submitElement) {
                $submitSetAttributes[] = [$key, $value];
                return $submitElement;
            }
        );

        $form->method('get')->willReturnMap([['submit', $submitElement]]);

        $formElementManager = $this->createMock(FormElementManager::class);
        $formElementManager->expects($this->once())
            ->method('get')
            ->with('App\Form\Lpa\BlankMainFlowForm', $this->anything())
            ->willReturn($form);

        $this->createHandler(null, null, null, null, $formElementManager)
            ->handle($this->createRequest('GET', $lpa));
    }

    public function testNonRepeatApplicationFeesArePassed(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $lpa = $this->createCompleteLpa();
        $this->mockForm();

        $this->cardPayments->method('recoverCompletedPayment')->willReturn([5, false]);
        $this->flowChecker->method('backToForm')->willReturn('lpa/checkout');
        $this->urlHelper->method('generate')->willReturn('/lpa/123/checkout/pay');

        $renderer->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/lpa/checkout/index.twig',
                $this->callback(function ($data) {
                    $this->assertSame(Calculator::getLowIncomeFee(false), $data['lowIncomeFee']);
                    $this->assertSame(Calculator::getFullFee(false), $data['fullFee']);
                    return true;
                })
            )
            ->willReturn('html');

        $this->createHandler($renderer)->handle($this->createRequest('GET', $lpa));
    }

    public function testRepeatApplicationFeesArePassed(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $lpa = $this->createRepeatApplicationLpa();
        $this->mockForm();

        $this->cardPayments->method('recoverCompletedPayment')->willReturn([5, false]);
        $this->flowChecker->method('backToForm')->willReturn('lpa/checkout');
        $this->urlHelper->method('generate')->willReturn('/lpa/123/checkout/pay');

        $renderer->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/lpa/checkout/index.twig',
                $this->callback(function ($data) {
                    $this->assertSame(Calculator::getLowIncomeFee(true), $data['lowIncomeFee']);
                    $this->assertSame(Calculator::getFullFee(true), $data['fullFee']);
                    return true;
                })
            )
            ->willReturn('html');

        $this->createHandler($renderer)->handle($this->createRequest('GET', $lpa));
    }

    public function testTemplateVariablesIncludeLpaCompletionStatus(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $lpa = $this->createCompleteLpa();
        $this->mockForm();

        $this->cardPayments->method('recoverCompletedPayment')->willReturn([5, false]);
        $this->flowChecker->method('backToForm')->willReturn('lpa/checkout');
        $this->urlHelper->method('generate')->willReturn('/lpa/123/checkout/pay');

        $renderer->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/lpa/checkout/index.twig',
                $this->callback(function ($data) {
                    $this->assertArrayHasKey('lpaIsCompleted', $data);
                    $this->assertTrue($data['lpaIsCompleted']);
                    return true;
                })
            )
            ->willReturn('html');

        $this->createHandler($renderer)->handle($this->createRequest('GET', $lpa));
    }
}
