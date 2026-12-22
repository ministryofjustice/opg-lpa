<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa;

use App\Handler\Lpa\WhenReplacementAttorneyStepInHandler;
use App\Middleware\CsrfValidationMiddleware;
use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use App\Service\Lpa\Application as LpaApplicationService;
use App\Service\Lpa\ReplacementAttorneyCleanup;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\FormElementManager;
use MakeShared\DataModel\Lpa\Document\Decisions\ReplacementAttorneyDecisions;
use MakeShared\DataModel\Lpa\Document\Document;
use MakeShared\DataModel\Lpa\Lpa;
use Mezzio\Helper\UrlHelper;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class WhenReplacementAttorneyStepInHandlerTest extends TestCase
{
    private const string IF_MATCH_VALUE = '5';

    private TemplateRendererInterface&Stub $renderer;
    private LpaApplicationService&Stub $lpaApplicationService;
    private ReplacementAttorneyCleanup&Stub $replacementAttorneyCleanup;
    private UrlHelper&Stub $urlHelper;
    /** @var \App\Form\Lpa\WhenReplacementAttorneyStepInForm&Stub */
    private Stub $form;
    private WhenReplacementAttorneyStepInHandler $handler;

    protected function setUp(): void
    {
        $this->renderer = $this->createStub(TemplateRendererInterface::class);
        $this->lpaApplicationService = $this->createStub(LpaApplicationService::class);
        $this->replacementAttorneyCleanup = $this->createStub(ReplacementAttorneyCleanup::class);
        $this->urlHelper = $this->createStub(UrlHelper::class);
        $this->form = $this->createStub(\App\Form\Lpa\WhenReplacementAttorneyStepInForm::class);

        $this->handler = $this->buildHandler();
    }

    private function buildHandler(
        ?TemplateRendererInterface $renderer = null,
        ?LpaApplicationService $lpaApplicationService = null,
        ?ReplacementAttorneyCleanup $replacementAttorneyCleanup = null,
        ?\App\Form\Lpa\WhenReplacementAttorneyStepInForm $form = null
    ): WhenReplacementAttorneyStepInHandler {
        $formElementManager = $this->createStub(FormElementManager::class);
        $formElementManager
            ->method('get')
            ->willReturn($form ?? $this->form);

        return new WhenReplacementAttorneyStepInHandler(
            $renderer ?? $this->renderer,
            $formElementManager,
            $lpaApplicationService ?? $this->lpaApplicationService,
            $replacementAttorneyCleanup ?? $this->replacementAttorneyCleanup,
            $this->urlHelper,
        );
    }

    private function createLpa(
        ?string $when = null,
        ?string $whenDetails = null,
        bool $withDecisions = true
    ): Lpa {
        $lpa = new Lpa();
        $lpa->id = 91333263035;
        $lpa->document = new Document();

        if ($withDecisions) {
            $decisions = new ReplacementAttorneyDecisions();
            $decisions->when = $when;
            $decisions->whenDetails = $whenDetails;
            $lpa->document->replacementAttorneyDecisions = $decisions;
        } else {
            $lpa->document->replacementAttorneyDecisions = null;
        }

        return $lpa;
    }

    private function createRequest(
        string $method = 'GET',
        array $postData = [],
        ?Lpa $lpa = null
    ): ServerRequest {
        $lpa = $lpa ?? $this->createLpa(
            ReplacementAttorneyDecisions::LPA_DECISION_WHEN_LAST
        );

        $flowChecker = $this->createStub(FormFlowChecker::class);
        $flowChecker->method('nextRoute')->willReturn('lpa/how-replacement-attorneys-make-decision');
        $flowChecker->method('getRouteOptions')->willReturn([]);

        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $flowChecker)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/when-replacement-attorney-step-in')
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token');

        if ($method === 'POST') {
            $request = $request->withParsedBody($postData);
        }

        return $request;
    }

    public function testGetWithExistingDecisionsBindsAndRendersForm(): void
    {
        $lpa = $this->createLpa(ReplacementAttorneyDecisions::LPA_DECISION_WHEN_LAST);

        $form = $this->createMock(\App\Form\Lpa\WhenReplacementAttorneyStepInForm::class);
        $form
            ->expects($this->once())
            ->method('bind');

        $this->renderer->method('render')->willReturn('rendered-html');

        $response = $this->buildHandler(form: $form)->handle($this->createRequest('GET', [], $lpa));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testGetWithNoExistingDecisionsRendersFormWithoutBind(): void
    {
        $lpa = $this->createLpa(null, null, false);

        $form = $this->createMock(\App\Form\Lpa\WhenReplacementAttorneyStepInForm::class);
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

        $response = $this->buildHandler(renderer: $renderer)->handle(
            $this->createRequest('POST', ['when' => ReplacementAttorneyDecisions::LPA_DECISION_WHEN_LAST, 'version' => self::IF_MATCH_VALUE])
        );

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostValidNonDependsSetsValidationGroupToWhenOnly(): void
    {
        $lpa = $this->createLpa(ReplacementAttorneyDecisions::LPA_DECISION_WHEN_LAST);

        $form = $this->createMock(\App\Form\Lpa\WhenReplacementAttorneyStepInForm::class);
        $form
            ->expects($this->once())
            ->method('setValidationGroup')
            ->with(['when']);

        $form->method('isValid')->willReturn(true);
        $form->method('getData')->willReturn([
            'when' => ReplacementAttorneyDecisions::LPA_DECISION_WHEN_LAST,
        ]);

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService
            ->expects($this->never())
            ->method('setReplacementAttorneyDecisions');

        $cleanup = $this->createMock(ReplacementAttorneyCleanup::class);
        $cleanup
            ->expects($this->once())
            ->method('cleanUp');

        $this->urlHelper->method('generate')
            ->willReturn('/lpa/91333263035/how-replacement-attorneys-make-decision');

        $response = $this->buildHandler(form: $form, lpaApplicationService: $lpaApplicationService, replacementAttorneyCleanup: $cleanup)->handle(
            $this->createRequest('POST', [
                'when' => ReplacementAttorneyDecisions::LPA_DECISION_WHEN_LAST,
                'version' => self::IF_MATCH_VALUE,
            ], $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testPostValidValueUnchangedSkipsSaveAndRedirects(): void
    {
        $lpa = $this->createLpa(ReplacementAttorneyDecisions::LPA_DECISION_WHEN_LAST);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'when' => ReplacementAttorneyDecisions::LPA_DECISION_WHEN_LAST,
        ]);

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService
            ->expects($this->never())
            ->method('setReplacementAttorneyDecisions');

        $cleanup = $this->createMock(ReplacementAttorneyCleanup::class);
        $cleanup
            ->expects($this->once())
            ->method('cleanUp');

        $this->urlHelper->method('generate')
            ->willReturn('/lpa/91333263035/how-replacement-attorneys-make-decision');

        $response = $this->buildHandler(lpaApplicationService: $lpaApplicationService, replacementAttorneyCleanup: $cleanup)->handle(
            $this->createRequest('POST', [
                'when' => ReplacementAttorneyDecisions::LPA_DECISION_WHEN_LAST,
                'version' => self::IF_MATCH_VALUE,
            ], $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString(
            '/lpa/91333263035/how-replacement-attorneys-make-decision',
            $response->getHeaderLine('Location')
        );
    }

    public function testPostValidValueChangedSavesAndRedirects(): void
    {
        $lpa = $this->createLpa(ReplacementAttorneyDecisions::LPA_DECISION_WHEN_FIRST);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'when' => ReplacementAttorneyDecisions::LPA_DECISION_WHEN_LAST,
        ]);

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService
            ->expects($this->once())
            ->method('setReplacementAttorneyDecisions')
            ->willReturn(true);

        $cleanup = $this->createMock(ReplacementAttorneyCleanup::class);
        $cleanup
            ->expects($this->once())
            ->method('cleanUp');

        $this->urlHelper->method('generate')
            ->willReturn('/lpa/91333263035/how-replacement-attorneys-make-decision');

        $response = $this->buildHandler(lpaApplicationService: $lpaApplicationService, replacementAttorneyCleanup: $cleanup)->handle(
            $this->createRequest('POST', [
                'when' => ReplacementAttorneyDecisions::LPA_DECISION_WHEN_LAST,
                'version' => self::IF_MATCH_VALUE,
            ], $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testPostValidCreatesNewDecisionsWhenNoneExist(): void
    {
        $lpa = $this->createLpa(null, null, false);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'when' => ReplacementAttorneyDecisions::LPA_DECISION_WHEN_LAST,
        ]);

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService
            ->expects($this->once())
            ->method('setReplacementAttorneyDecisions')
            ->willReturn(true);

        $cleanup = $this->createMock(ReplacementAttorneyCleanup::class);
        $cleanup
            ->expects($this->once())
            ->method('cleanUp');

        $this->urlHelper->method('generate')
            ->willReturn('/lpa/91333263035/how-replacement-attorneys-make-decision');

        $response = $this->buildHandler(lpaApplicationService: $lpaApplicationService, replacementAttorneyCleanup: $cleanup)->handle(
            $this->createRequest('POST', [
                'when' => ReplacementAttorneyDecisions::LPA_DECISION_WHEN_LAST,
                'version' => self::IF_MATCH_VALUE,
            ], $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testPostValidDependsIncludesWhenDetails(): void
    {
        $lpa = $this->createLpa(null, null, false);

        $flowChecker = $this->createStub(FormFlowChecker::class);
        $flowChecker->method('nextRoute')->willReturn('lpa/certificate-provider');
        $flowChecker->method('getRouteOptions')->willReturn([]);

        $request = (new ServerRequest())
            ->withMethod('POST')
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $flowChecker)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/when-replacement-attorney-step-in')
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token')
            ->withParsedBody([
                'when' => ReplacementAttorneyDecisions::LPA_DECISION_WHEN_DEPENDS,
                'whenDetails' => 'Unit test instruction',
                'version' => self::IF_MATCH_VALUE,
            ]);

        $form = $this->createMock(\App\Form\Lpa\WhenReplacementAttorneyStepInForm::class);
        $form
            ->expects($this->never())
            ->method('setValidationGroup');

        $form->method('isValid')->willReturn(true);
        $form->method('getData')->willReturn([
            'when' => ReplacementAttorneyDecisions::LPA_DECISION_WHEN_DEPENDS,
            'whenDetails' => 'Unit test instruction',
        ]);

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService
            ->expects($this->once())
            ->method('setReplacementAttorneyDecisions')->willReturnCallback(function (Lpa $lpa): true {
                $this->assertSame(91333263035, $lpa->id);
                return true;
            });

        $cleanup = $this->createMock(ReplacementAttorneyCleanup::class);
        $cleanup
            ->expects($this->once())
            ->method('cleanUp');

        $this->urlHelper->method('generate')
            ->willReturn('/lpa/91333263035/certificate-provider');

        $response = $this->buildHandler(form: $form, lpaApplicationService: $lpaApplicationService, replacementAttorneyCleanup: $cleanup)->handle($request);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString(
            '/lpa/91333263035/certificate-provider',
            $response->getHeaderLine('Location')
        );
    }

    public function testPostValidApiFailureThrowsException(): void
    {
        $lpa = $this->createLpa(ReplacementAttorneyDecisions::LPA_DECISION_WHEN_FIRST);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'when' => ReplacementAttorneyDecisions::LPA_DECISION_WHEN_LAST,
        ]);

        $this->lpaApplicationService
            ->method('setReplacementAttorneyDecisions')
            ->willReturn(false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('API client failed to set replacement step in decisions for id: 91333263035');

        $this->handler->handle(
            $this->createRequest('POST', [
                'when' => ReplacementAttorneyDecisions::LPA_DECISION_WHEN_LAST,
                'version' => self::IF_MATCH_VALUE,
            ], $lpa)
        );
    }
}
