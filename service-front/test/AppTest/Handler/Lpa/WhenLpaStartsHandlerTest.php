<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa;

use App\Form\Lpa\WhenLpaStartsForm;
use App\Handler\Lpa\WhenLpaStartsHandler;
use App\Middleware\CsrfValidationMiddleware;
use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use App\Service\Lpa\Application as LpaApplicationService;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\FormElementManager;
use MakeShared\DataModel\Lpa\Document\Decisions\PrimaryAttorneyDecisions;
use MakeShared\DataModel\Lpa\Document\Document;
use MakeShared\DataModel\Lpa\Lpa;
use Mezzio\Helper\UrlHelper;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class WhenLpaStartsHandlerTest extends TestCase
{
    private TemplateRendererInterface&Stub $renderer;
    private LpaApplicationService&Stub $lpaApplicationService;
    private UrlHelper&Stub $urlHelper;
    /** @var WhenLpaStartsForm&Stub */
    private Stub $form;
    private WhenLpaStartsHandler $handler;

    protected function setUp(): void
    {
        $this->renderer              = $this->createStub(TemplateRendererInterface::class);
        $this->lpaApplicationService = $this->createStub(LpaApplicationService::class);
        $this->urlHelper             = $this->createStub(UrlHelper::class);
        $this->form                  = $this->createStub(WhenLpaStartsForm::class);

        $this->handler = $this->buildHandler();
    }

    private function buildHandler(): WhenLpaStartsHandler
    {
        $formElementManager = $this->createStub(FormElementManager::class);
        $formElementManager
            ->method('get')
            ->willReturn($this->form);

        return new WhenLpaStartsHandler(
            $this->renderer,
            $formElementManager,
            $this->lpaApplicationService,
            $this->urlHelper,
        );
    }

    private function createLpa(?string $when = null, bool $withDecisions = true): Lpa
    {
        $lpa           = new Lpa();
        $lpa->id       = 91333263035;
        $lpa->version  = 9;
        $lpa->document = new Document();

        if ($withDecisions) {
            $decisions                               = new PrimaryAttorneyDecisions();
            $decisions->when                         = $when;
            $lpa->document->primaryAttorneyDecisions = $decisions;
        } else {
            $lpa->document->primaryAttorneyDecisions = null;
        }

        return $lpa;
    }

    private function createRequest(
        string $method = 'GET',
        array $postData = [],
        ?Lpa $lpa = null
    ): ServerRequest {
        $lpa = $lpa ?? $this->createLpa(PrimaryAttorneyDecisions::LPA_DECISION_WHEN_NOW);

        $flowChecker = $this->createStub(FormFlowChecker::class);
        $flowChecker->method('nextRoute')->willReturn('lpa/primary-attorney');
        $flowChecker->method('getRouteOptions')->willReturn([]);

        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $flowChecker)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/when-lpa-starts')
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token');

        if ($method === 'POST') {
            $request = $request->withParsedBody($postData);
        }

        return $request;
    }

    /**
     * @param class-string $class
     */
    private function mockProperty(string $property, string $class): MockObject
    {
        $mock              = $this->createMock($class);
        $this->{$property} = $mock;
        $this->handler     = $this->buildHandler();

        return $mock;
    }

    public function testGetWithExistingDecisionsBindsAndRendersForm(): void
    {
        $form = $this->mockProperty('form', WhenLpaStartsForm::class);
        $lpa  = $this->createLpa(PrimaryAttorneyDecisions::LPA_DECISION_WHEN_NOW);

        $form
            ->expects($this->once())
            ->method('bind');

        $this->renderer->method('render')->willReturn('rendered-html');

        $response = $this->handler->handle($this->createRequest('GET', [], $lpa));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testGetWithNoExistingDecisionsRendersFormWithoutBind(): void
    {
        $form = $this->mockProperty('form', WhenLpaStartsForm::class);
        $lpa  = $this->createLpa(null, false);

        $form
            ->expects($this->never())
            ->method('bind');

        $this->renderer->method('render')->willReturn('rendered-html');

        $response = $this->handler->handle($this->createRequest('GET', [], $lpa));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostInvalidRendersForm(): void
    {
        $renderer = $this->mockProperty('renderer', TemplateRendererInterface::class);
        $this->form->method('isValid')->willReturn(false);

        $renderer
            ->expects($this->once())
            ->method('render')
            ->willReturn('rendered-html');

        $response = $this->handler->handle(
            $this->createRequest('POST', ['when' => '', 'version' => '6'])
        );

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostValidValueUnchangedSkipsSaveAndRedirects(): void
    {
        $lpaApplicationService = $this->mockProperty('lpaApplicationService', LpaApplicationService::class);
        $lpa                   = $this->createLpa(PrimaryAttorneyDecisions::LPA_DECISION_WHEN_NOW);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'when' => PrimaryAttorneyDecisions::LPA_DECISION_WHEN_NOW,
        ]);

        $lpaApplicationService
            ->expects($this->never())
            ->method('setPrimaryAttorneyDecisions');

        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/primary-attorney');

        $response = $this->handler->handle(
            $this->createRequest('POST', [
                'when'    => PrimaryAttorneyDecisions::LPA_DECISION_WHEN_NOW,
                'version' => '5',
            ], $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('/lpa/91333263035/primary-attorney', $response->getHeaderLine('Location'));
    }

    public function testPostValidValueChangedSavesAndRedirects(): void
    {
        $lpaApplicationService = $this->mockProperty('lpaApplicationService', LpaApplicationService::class);
        $lpa                   = $this->createLpa(PrimaryAttorneyDecisions::LPA_DECISION_WHEN_NOW);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'when' => PrimaryAttorneyDecisions::LPA_DECISION_WHEN_NO_CAPACITY,
        ]);

        $lpaApplicationService
            ->expects($this->once())
            ->method('setPrimaryAttorneyDecisions')
            ->willReturn(true);

        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/primary-attorney');

        $response = $this->handler->handle(
            $this->createRequest('POST', [
                'when'    => PrimaryAttorneyDecisions::LPA_DECISION_WHEN_NO_CAPACITY,
                'version' => '6',
            ], $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testPostValidCreatesNewDecisionsWhenNoneExist(): void
    {
        $lpaApplicationService = $this->mockProperty('lpaApplicationService', LpaApplicationService::class);
        $lpa                   = $this->createLpa(null, false);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'when' => PrimaryAttorneyDecisions::LPA_DECISION_WHEN_NOW,
        ]);

        $lpaApplicationService
            ->expects($this->once())
            ->method('setPrimaryAttorneyDecisions')
            ->willReturn(true);

        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/primary-attorney');

        $response = $this->handler->handle(
            $this->createRequest('POST', [
                'when'    => PrimaryAttorneyDecisions::LPA_DECISION_WHEN_NOW,
                'version' => '7',
            ], $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testPostValidApiFailureThrowsException(): void
    {
        $lpa = $this->createLpa(PrimaryAttorneyDecisions::LPA_DECISION_WHEN_NOW);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'when' => PrimaryAttorneyDecisions::LPA_DECISION_WHEN_NO_CAPACITY,
        ]);

        $this->lpaApplicationService
            ->method('setPrimaryAttorneyDecisions')
            ->willReturn(false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('API client failed to set when LPA starts for id: 91333263035');

        $this->handler->handle(
            $this->createRequest('POST', [
                'when'    => PrimaryAttorneyDecisions::LPA_DECISION_WHEN_NO_CAPACITY,
                'version' => '8',
            ], $lpa)
        );
    }
}
