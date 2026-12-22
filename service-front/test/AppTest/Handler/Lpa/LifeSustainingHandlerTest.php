<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa;

use App\Handler\Lpa\LifeSustainingHandler;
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
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class LifeSustainingHandlerTest extends TestCase
{
    private const string IF_MATCH_VALUE = '5';

    private TemplateRendererInterface&Stub $renderer;
    private LpaApplicationService&Stub $lpaApplicationService;
    private UrlHelper&Stub $urlHelper;
    /** @var \App\Form\Lpa\LifeSustainingForm&Stub */
    private Stub $form;
    private LifeSustainingHandler $handler;

    protected function setUp(): void
    {
        $this->renderer = $this->createStub(TemplateRendererInterface::class);
        $this->lpaApplicationService = $this->createStub(LpaApplicationService::class);
        $this->urlHelper = $this->createStub(UrlHelper::class);
        $this->form = $this->createStub(\App\Form\Lpa\LifeSustainingForm::class);

        $this->handler = $this->buildHandler();
    }

    private function buildHandler(
        ?TemplateRendererInterface $renderer = null,
        ?LpaApplicationService $lpaApplicationService = null,
        ?\App\Form\Lpa\LifeSustainingForm $form = null
    ): LifeSustainingHandler {
        $formElementManager = $this->createStub(FormElementManager::class);
        $formElementManager
            ->method('get')
            ->willReturn($form ?? $this->form);

        return new LifeSustainingHandler(
            $renderer ?? $this->renderer,
            $formElementManager,
            $lpaApplicationService ?? $this->lpaApplicationService,
            $this->urlHelper,
        );
    }

    private function createLpa(?bool $canSustainLife = null, bool $withDecisions = true): Lpa
    {
        $lpa = new Lpa();
        $lpa->id = 91333263035;
        $lpa->document = new Document();

        if ($withDecisions) {
            $decisions = new PrimaryAttorneyDecisions();
            $decisions->canSustainLife = $canSustainLife;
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
        $lpa = $lpa ?? $this->createLpa(true);

        $flowChecker = $this->createStub(FormFlowChecker::class);
        $flowChecker->method('nextRoute')->willReturn('lpa/primary-attorney');
        $flowChecker->method('getRouteOptions')->willReturn([]);

        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $flowChecker)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/life-sustaining')
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token');

        if ($method === 'POST') {
            $request = $request->withParsedBody($postData);
        }

        return $request;
    }

    public function testGetWithExistingDecisionsBindsAndRendersForm(): void
    {
        $lpa = $this->createLpa(true);

        $form = $this->createMock(\App\Form\Lpa\LifeSustainingForm::class);
        $form
            ->expects($this->once())
            ->method('bind');

        $this->renderer->method('render')->willReturn('rendered-html');

        $response = $this->buildHandler(form: $form)->handle($this->createRequest('GET', [], $lpa));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testGetWithNoExistingDecisionsRendersFormWithoutBind(): void
    {
        $lpa = $this->createLpa(null, false);

        $form = $this->createMock(\App\Form\Lpa\LifeSustainingForm::class);
        $form
            ->expects($this->never())
            ->method('bind');

        $this->renderer->method('render')->willReturn('rendered-html');

        $response = $this->buildHandler(form: $form)->handle($this->createRequest('GET', [], $lpa));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostInvalidRendersForm(): void
    {
        $this->form->method('isValid')->willReturn(false);

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer
            ->expects($this->once())
            ->method('render')
            ->willReturn('rendered-html');

        $response = $this->buildHandler($renderer)->handle(
            $this->createRequest('POST', ['canSustainLife' => '1', 'version' => self::IF_MATCH_VALUE])
        );

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostValidValueUnchangedSkipsSaveAndRedirects(): void
    {
        $lpa = $this->createLpa(true);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn(['canSustainLife' => '1']);

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService
            ->expects($this->never())
            ->method('setPrimaryAttorneyDecisions');

        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/primary-attorney');

        $response = $this->buildHandler(lpaApplicationService: $lpaApplicationService)->handle(
            $this->createRequest('POST', ['canSustainLife' => '1', 'version' => self::IF_MATCH_VALUE], $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('/lpa/91333263035/primary-attorney', $response->getHeaderLine('Location'));
    }

    public function testPostValidValueChangedSavesAndRedirects(): void
    {
        $lpa = $this->createLpa(false);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn(['canSustainLife' => '1']);

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService
            ->expects($this->once())
            ->method('setPrimaryAttorneyDecisions')
            ->willReturn(true);

        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/primary-attorney');

        $response = $this->buildHandler(lpaApplicationService: $lpaApplicationService)->handle(
            $this->createRequest('POST', ['canSustainLife' => '1', 'version' => self::IF_MATCH_VALUE], $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testPostValidCreatesNewDecisionsWhenNoneExist(): void
    {
        $lpa = $this->createLpa(null, false);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn(['canSustainLife' => '1']);

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService
            ->expects($this->once())
            ->method('setPrimaryAttorneyDecisions')
            ->willReturn(true);

        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/primary-attorney');

        $response = $this->buildHandler(lpaApplicationService: $lpaApplicationService)->handle(
            $this->createRequest('POST', ['canSustainLife' => '1', 'version' => self::IF_MATCH_VALUE], $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testPostValidApiFailureThrowsException(): void
    {
        $lpa = $this->createLpa(false);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn(['canSustainLife' => '1']);

        $this->lpaApplicationService
            ->method('setPrimaryAttorneyDecisions')
            ->willReturn(false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('API client failed to set life sustaining for id: 91333263035');

        $this->handler->handle(
            $this->createRequest('POST', ['canSustainLife' => '1', 'version' => self::IF_MATCH_VALUE], $lpa)
        );
    }
}
