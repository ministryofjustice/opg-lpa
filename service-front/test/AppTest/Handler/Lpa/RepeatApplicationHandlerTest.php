<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa;

use App\Handler\Lpa\RepeatApplicationHandler;
use App\Middleware\CsrfValidationMiddleware;
use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use App\Form\Lpa\RepeatApplicationForm;
use App\Service\Lpa\Application as LpaApplicationService;
use App\Service\Lpa\Metadata;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\JsonResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\FormElementManager;
use MakeShared\DataModel\Lpa\Document\Document;
use MakeShared\DataModel\Lpa\Lpa;
use MakeShared\DataModel\Lpa\Payment\Payment;
use Mezzio\Helper\UrlHelper;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RepeatApplicationHandlerTest extends TestCase
{
    private const string IF_MATCH_VALUE = '5';

    private TemplateRendererInterface&Stub $renderer;
    private LpaApplicationService&Stub $lpaApplicationService;
    private UrlHelper&Stub $urlHelper;
    private Metadata&Stub $metadata;
    private RepeatApplicationForm&Stub $form;
    private RepeatApplicationHandler $handler;

    protected function setUp(): void
    {
        $this->renderer = $this->createStub(TemplateRendererInterface::class);
        $this->lpaApplicationService = $this->createStub(LpaApplicationService::class);
        $this->urlHelper = $this->createStub(UrlHelper::class);
        $this->metadata = $this->createStub(Metadata::class);
        $this->form = $this->createStub(RepeatApplicationForm::class);

        $this->handler = $this->createHandler();
    }

    private function createHandler(
        ?TemplateRendererInterface $renderer = null,
        ?RepeatApplicationForm $form = null,
        ?LpaApplicationService $lpaApplicationService = null,
        ?UrlHelper $urlHelper = null,
        ?Metadata $metadata = null,
    ): RepeatApplicationHandler {
        $formElementManager = $this->createStub(FormElementManager::class);
        $formElementManager
            ->method('get')
            ->willReturn($form ?? $this->form);

        return new RepeatApplicationHandler(
            $renderer ?? $this->renderer,
            $formElementManager,
            $lpaApplicationService ?? $this->lpaApplicationService,
            $urlHelper ?? $this->urlHelper,
            $metadata ?? $this->metadata,
        );
    }

    private function createLpa(?int $repeatCaseNumber = null, bool $withMetadata = true): Lpa
    {
        $lpa = new Lpa();
        $lpa->id = 91333263035;
        $lpa->document = new Document();
        $lpa->payment = new Payment();
        $lpa->repeatCaseNumber = $repeatCaseNumber;
        $lpa->metadata = [];

        if ($withMetadata) {
            $lpa->metadata[Lpa::REPEAT_APPLICATION_CONFIRMED] = true;
        }

        return $lpa;
    }

    private function createRequest(
        string $method = 'GET',
        array $postData = [],
        ?Lpa $lpa = null,
        array $headers = [],
    ): ServerRequest {
        $lpa = $lpa ?? $this->createLpa();

        $flowChecker = $this->createStub(FormFlowChecker::class);
        $flowChecker->method('nextRoute')->willReturn('lpa/fee-reduction');
        $flowChecker->method('getRouteOptions')->willReturn([]);

        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $flowChecker)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/repeat-application')
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token');

        if ($method === 'POST') {
            $request = $request->withParsedBody($postData);
        }

        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        return $request;
    }

    public function testWithNoMetadataRendersFormWithoutBind(): void
    {
        $form = $this->createMock(RepeatApplicationForm::class);
        $lpa = $this->createLpa(null, false);

        $form
            ->expects($this->never())
            ->method('bind');

        $this->renderer->method('render')->willReturn('rendered-html');

        $response = $this->createHandler(form: $form)->handle($this->createRequest('GET', [], $lpa));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());
    }

    public function testWithMetadataAndNoRepeatCaseBindsIsNew(): void
    {
        $form = $this->createMock(RepeatApplicationForm::class);
        $lpa = $this->createLpa(null, true);

        $form
            ->expects($this->once())
            ->method('bind')
            ->with([
                'isRepeatApplication' => 'is-new',
                'repeatCaseNumber'    => null,
            ]);

        $this->renderer->method('render')->willReturn('rendered-html');

        $response = $this->createHandler(form: $form)->handle($this->createRequest('GET', [], $lpa));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testWithMetadataAndRepeatCaseBindsIsRepeat(): void
    {
        $form = $this->createMock(RepeatApplicationForm::class);
        $lpa = $this->createLpa(12345, true);

        $form
            ->expects($this->once())
            ->method('bind')
            ->with([
                'isRepeatApplication' => 'is-repeat',
                'repeatCaseNumber'    => 12345,
            ]);

        $this->renderer->method('render')->willReturn('rendered-html');

        $response = $this->createHandler(form: $form)->handle($this->createRequest('GET', [], $lpa));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testRendersCorrectTemplate(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $lpa = $this->createLpa();

        $renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/lpa/repeat-application/index.twig',
                $this->callback(function (array $params): bool {
                    $this->assertArrayHasKey('form', $params);
                    $this->assertNotNull($params['form']);
                    $this->assertArrayHasKey('lpa', $params);
                    $this->assertNotNull($params['lpa']);
                    return true;
                })
            )
            ->willReturn('rendered-html');

        $this->createHandler(renderer: $renderer)->handle($this->createRequest('GET', [], $lpa));
    }

    public function testInvalidRendersForm(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $lpa = $this->createLpa();

        $this->form->method('isValid')->willReturn(false);

        $renderer
            ->expects($this->once())
            ->method('render')
            ->willReturn('rendered-html');

        $response = $this->createHandler(renderer: $renderer)->handle(
            $this->createRequest('POST', ['isRepeatApplication' => 'is-new', 'version' => self::IF_MATCH_VALUE], $lpa)
        );

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testNoRepeatSetsValidationGroupToIsRepeatApplicationOnly(): void
    {
        $form = $this->createMock(RepeatApplicationForm::class);
        $lpa = $this->createLpa();
        $postData = ['isRepeatApplication' => 'is-new', 'version' => self::IF_MATCH_VALUE];

        $form
            ->expects($this->once())
            ->method('setValidationGroup')
            ->with(['isRepeatApplication']);

        $form->method('isValid')->willReturn(false);
        $this->renderer->method('render')->willReturn('rendered-html');

        $this->createHandler(form: $form)->handle($this->createRequest('POST', $postData, $lpa));
    }

    public function testRepeatDoesNotSetValidationGroup(): void
    {
        $form = $this->createMock(RepeatApplicationForm::class);
        $lpa = $this->createLpa();
        $postData = [
            'isRepeatApplication' => 'is-repeat',
            'repeatCaseNumber' => '12345',
            'version' => self::IF_MATCH_VALUE,
        ];

        $form
            ->expects($this->never())
            ->method('setValidationGroup');

        $form->method('isValid')->willReturn(false);
        $this->renderer->method('render')->willReturn('rendered-html');

        $this->createHandler(form: $form)->handle($this->createRequest('POST', $postData, $lpa));
    }

    public function testRepeatSetsRepeatCaseNumberAndRedirects(): void
    {
        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $metadata = $this->createMock(Metadata::class);
        $lpa = $this->createLpa();
        $postData = [
            'isRepeatApplication' => 'is-repeat',
            'repeatCaseNumber' => '12345',
            'version' => self::IF_MATCH_VALUE,
        ];

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn($postData);

        $lpaApplicationService
            ->expects($this->once())
            ->method('setRepeatCaseNumber')
            ->with($this->anything(), '12345')
            ->willReturn(true);

        $lpaApplicationService
            ->expects($this->once())
            ->method('setPayment')
            ->willReturn(true);

        $metadata
            ->expects($this->once())
            ->method('setRepeatApplicationConfirmed');

        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/fee-reduction');

        $response = $this->createHandler(lpaApplicationService: $lpaApplicationService, metadata: $metadata)->handle($this->createRequest('POST', $postData, $lpa));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('/lpa/91333263035/fee-reduction', $response->getHeaderLine('Location'));
    }

    public function testRepeatWithSameCaseNumberSkipsApiCall(): void
    {
        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $metadata = $this->createMock(Metadata::class);
        $lpa = $this->createLpa(12345);
        $postData = [
            'isRepeatApplication' => 'is-repeat',
            'repeatCaseNumber' => 12345,
            'version' => self::IF_MATCH_VALUE,
        ];

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn($postData);

        $lpaApplicationService
            ->expects($this->never())
            ->method('setRepeatCaseNumber');

        $lpaApplicationService
            ->expects($this->never())
            ->method('setPayment');

        $metadata
            ->expects($this->once())
            ->method('setRepeatApplicationConfirmed');

        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/fee-reduction');

        $response = $this->createHandler(lpaApplicationService: $lpaApplicationService, metadata: $metadata)->handle($this->createRequest('POST', $postData, $lpa));

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testRepeatSetCaseNumberApiFailureThrowsException(): void
    {
        $lpa = $this->createLpa();
        $postData = [
            'isRepeatApplication' => 'is-repeat',
            'repeatCaseNumber' => '12345',
            'version' => self::IF_MATCH_VALUE,
        ];

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn($postData);

        $this->lpaApplicationService
            ->method('setRepeatCaseNumber')
            ->willReturn(false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('API client failed to set repeat case number for id: 91333263035');

        $this->handler->handle($this->createRequest('POST', $postData, $lpa));
    }

    public function testNoRepeatDeletesCaseNumberAndRedirects(): void
    {
        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $metadata = $this->createMock(Metadata::class);
        $lpa = $this->createLpa(12345);
        $postData = ['isRepeatApplication' => 'is-new', 'version' => self::IF_MATCH_VALUE];

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn($postData);

        $lpaApplicationService
            ->expects($this->once())
            ->method('deleteRepeatCaseNumber')
            ->willReturn(true);

        $lpaApplicationService
            ->expects($this->once())
            ->method('setPayment')
            ->willReturn(true);

        $metadata
            ->expects($this->once())
            ->method('setRepeatApplicationConfirmed');

        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/fee-reduction');

        $response = $this->createHandler(lpaApplicationService: $lpaApplicationService, metadata: $metadata)->handle($this->createRequest('POST', $postData, $lpa));

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testNoRepeatWithNoCaseNumberSkipsDeleteApi(): void
    {
        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $metadata = $this->createMock(Metadata::class);
        $lpa = $this->createLpa(null);
        $postData = ['isRepeatApplication' => 'is-new', 'version' => self::IF_MATCH_VALUE];

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn($postData);

        $lpaApplicationService
            ->expects($this->never())
            ->method('deleteRepeatCaseNumber');

        $lpaApplicationService
            ->expects($this->never())
            ->method('setPayment');

        $metadata
            ->expects($this->once())
            ->method('setRepeatApplicationConfirmed');

        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/fee-reduction');

        $response = $this->createHandler(lpaApplicationService: $lpaApplicationService, metadata: $metadata)->handle($this->createRequest('POST', $postData, $lpa));

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testNoRepeatDeleteApiFailureThrowsException(): void
    {
        $lpa = $this->createLpa(12345);
        $postData = ['isRepeatApplication' => 'is-new', 'version' => self::IF_MATCH_VALUE];

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn($postData);

        $this->lpaApplicationService
            ->method('deleteRepeatCaseNumber')
            ->willReturn(false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('API client failed to set repeat case number for id: 91333263035');

        $this->handler->handle($this->createRequest('POST', $postData, $lpa));
    }

    public function testRepeatRecalculatesPaymentWhenCaseNumberChanges(): void
    {
        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpa = $this->createLpa(null);
        $postData = [
            'isRepeatApplication' => 'is-repeat',
            'repeatCaseNumber' => '99999',
            'version' => self::IF_MATCH_VALUE,
        ];

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn($postData);

        $lpaApplicationService
            ->method('setRepeatCaseNumber')
            ->willReturn(true);

        $lpaApplicationService
            ->expects($this->once())
            ->method('setPayment')
            ->with(
                $this->anything(),
                $this->callback(function (Payment $payment): bool {
                    $this->assertEquals(46, $payment->amount);
                    return true;
                })
            )
            ->willReturn(true);

        $this->metadata->method('setRepeatApplicationConfirmed');
        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/fee-reduction');

        $this->createHandler(lpaApplicationService: $lpaApplicationService)->handle($this->createRequest('POST', $postData, $lpa));
    }

    public function testSetPaymentApiFailureThrowsException(): void
    {
        $lpa = $this->createLpa(null);
        $postData = [
            'isRepeatApplication' => 'is-repeat',
            'repeatCaseNumber' => '99999',
            'version' => self::IF_MATCH_VALUE,
        ];

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn($postData);

        $this->lpaApplicationService
            ->method('setRepeatCaseNumber')
            ->willReturn(true);

        $this->lpaApplicationService
            ->method('setPayment')
            ->willReturn(false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'API client failed to set payment details for id: 91333263035 in RepeatApplicationHandler'
        );

        $this->handler->handle($this->createRequest('POST', $postData, $lpa));
    }

    public function testNoRepeatRecalculatesPaymentToFullFee(): void
    {
        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpa = $this->createLpa(12345);
        $postData = ['isRepeatApplication' => 'is-new', 'version' => self::IF_MATCH_VALUE];

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn($postData);

        $lpaApplicationService
            ->method('deleteRepeatCaseNumber')
            ->willReturn(true);

        $lpaApplicationService
            ->expects($this->once())
            ->method('setPayment')
            ->with(
                $this->anything(),
                $this->callback(function (Payment $payment): bool {
                    $this->assertEquals(92, $payment->amount);
                    return true;
                })
            )
            ->willReturn(true);

        $this->metadata->method('setRepeatApplicationConfirmed');
        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/fee-reduction');

        $this->createHandler(lpaApplicationService: $lpaApplicationService)->handle($this->createRequest('POST', $postData, $lpa));
    }

    public function testValidXmlHttpRequestReturnsJsonResponse(): void
    {
        $lpa = $this->createLpa(null);
        $postData = ['isRepeatApplication' => 'is-new', 'version' => self::IF_MATCH_VALUE,];

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn($postData);

        $this->metadata->method('setRepeatApplicationConfirmed');

        $response = $this->handler->handle(
            $this->createRequest('POST', $postData, $lpa, ['X-Requested-With' => 'XMLHttpRequest'])
        );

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
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/repeat-application')
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token');

        $response = $this->handler->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testDoesNotBindOnPost(): void
    {
        $form = $this->createMock(RepeatApplicationForm::class);
        $lpa = $this->createLpa(12345, true);
        $postData = ['isRepeatApplication' => 'is-new', 'version' => self::IF_MATCH_VALUE];

        $form
            ->expects($this->never())
            ->method('bind');

        $form->method('isValid')->willReturn(true);
        $form->method('getData')->willReturn($postData);

        $this->lpaApplicationService->method('deleteRepeatCaseNumber')->willReturn(true);
        $this->lpaApplicationService->method('setPayment')->willReturn(true);
        $this->metadata->method('setRepeatApplicationConfirmed');
        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/fee-reduction');

        $this->createHandler(form: $form)->handle($this->createRequest('POST', $postData, $lpa));
    }

    public function testNoPaymentSkipsPaymentRecalculation(): void
    {
        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpa = $this->createLpa(12345);
        $lpa->payment = null;

        $postData = ['isRepeatApplication' => 'is-new', 'version' => self::IF_MATCH_VALUE];

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn($postData);

        $lpaApplicationService
            ->method('deleteRepeatCaseNumber')
            ->willReturn(true);

        $lpaApplicationService
            ->expects($this->never())
            ->method('setPayment');

        $this->metadata->method('setRepeatApplicationConfirmed');
        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/fee-reduction');

        $response = $this->createHandler(lpaApplicationService: $lpaApplicationService)->handle($this->createRequest('POST', $postData, $lpa));

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }
}
