<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa;

use App\Handler\Lpa\HowReplacementAttorneysMakeDecisionHandler;
use App\Middleware\CsrfValidationMiddleware;
use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use App\Service\Lpa\Application as LpaApplicationService;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\FormElementManager;
use MakeShared\DataModel\Lpa\Document\Decisions\ReplacementAttorneyDecisions;
use MakeShared\DataModel\Lpa\Document\Document;
use MakeShared\DataModel\Lpa\Lpa;
use Mezzio\Helper\UrlHelper;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class HowReplacementAttorneysMakeDecisionHandlerTest extends TestCase
{
    private const string IF_MATCH_VALUE = '5';

    private TemplateRendererInterface&Stub $renderer;
    private LpaApplicationService&Stub $lpaApplicationService;
    private UrlHelper&Stub $urlHelper;
    /** @var \App\Form\Lpa\HowAttorneysMakeDecisionForm&MockObject */
    private \PHPUnit\Framework\MockObject\Stub $form;
    private HowReplacementAttorneysMakeDecisionHandler $handler;

    protected function setUp(): void
    {
        $this->buildFixtures();
    }

    /** @param list<string> $mocks properties that need expectations in the calling test */
    private function buildFixtures(array $mocks = []): void
    {
        $this->renderer = in_array('renderer', $mocks, true)
            ? $this->createMock(TemplateRendererInterface::class)
            : $this->createStub(TemplateRendererInterface::class);
        $formElementManager = $this->createStub(FormElementManager::class);
        $this->lpaApplicationService = in_array('lpaApplicationService', $mocks, true)
            ? $this->createMock(LpaApplicationService::class)
            : $this->createStub(LpaApplicationService::class);
        $this->urlHelper = in_array('urlHelper', $mocks, true)
            ? $this->createMock(UrlHelper::class)
            : $this->createStub(UrlHelper::class);
        $this->form = in_array('form', $mocks, true)
            ? $this->createMock(\App\Form\Lpa\HowAttorneysMakeDecisionForm::class)
            : $this->createStub(\App\Form\Lpa\HowAttorneysMakeDecisionForm::class);

        $formElementManager
            ->method('get')
            ->willReturn($this->form);

        $this->handler = new HowReplacementAttorneysMakeDecisionHandler(
            $this->renderer,
            $formElementManager,
            $this->lpaApplicationService,
            $this->urlHelper,
        );
    }

    private function createLpa(?ReplacementAttorneyDecisions $decisions = null): Lpa
    {
        $lpa = new Lpa();
        $lpa->id = 91333263035;
        $lpa->document = new Document();
        $lpa->document->replacementAttorneyDecisions = $decisions;

        return $lpa;
    }

    private function createRequest(
        string $method = 'GET',
        array $postData = [],
        ?Lpa $lpa = null,
    ): ServerRequest {
        $lpa = $lpa ?? $this->createLpa();

        $flowChecker = $this->createStub(FormFlowChecker::class);
        $flowChecker->method('nextRoute')->willReturn('lpa/certificate-provider');
        $flowChecker->method('getRouteOptions')->willReturn([]);

        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $flowChecker)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/how-replacement-attorneys-make-decision')
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token');

        if ($method === 'POST') {
            $request = $request->withParsedBody($postData);
        }

        return $request;
    }

    #[Test]
    public function getWithNoExistingDecisionsRendersFormWithoutBind(): void
    {
        $this->buildFixtures(['form']);
        $lpa = $this->createLpa();

        $this->form
            ->expects($this->never())
            ->method('bind');

        $this->renderer->method('render')->willReturn('rendered-html');

        $response = $this->handler->handle($this->createRequest('GET', [], $lpa));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    #[Test]
    public function getWithExistingDecisionsBindsAndRendersForm(): void
    {
        $this->buildFixtures(['form']);
        $decisions = new ReplacementAttorneyDecisions();
        $decisions->how = ReplacementAttorneyDecisions::LPA_DECISION_HOW_JOINTLY;

        $lpa = $this->createLpa($decisions);

        $this->form
            ->expects($this->once())
            ->method('bind');

        $this->renderer->method('render')->willReturn('rendered-html');

        $response = $this->handler->handle($this->createRequest('GET', [], $lpa));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    #[Test]
    public function postInvalidRendersForm(): void
    {
        $this->buildFixtures(['renderer']);
        $this->form->method('isValid')->willReturn(false);

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->willReturn('rendered-html');

        $response = $this->handler->handle(
            $this->createRequest('POST', [
                'how' => ReplacementAttorneyDecisions::LPA_DECISION_HOW_DEPENDS,
                'version' => self::IF_MATCH_VALUE,
            ])
        );

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    #[Test]
    public function postValidValueUnchangedSkipsSaveAndRedirects(): void
    {
        $this->buildFixtures(['lpaApplicationService']);
        $decisions = new ReplacementAttorneyDecisions();
        $decisions->how = ReplacementAttorneyDecisions::LPA_DECISION_HOW_JOINTLY;
        $decisions->howDetails = null;

        $lpa = $this->createLpa($decisions);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'how' => ReplacementAttorneyDecisions::LPA_DECISION_HOW_JOINTLY,
        ]);

        $this->lpaApplicationService
            ->expects($this->never())
            ->method('setReplacementAttorneyDecisions');

        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/certificate-provider');

        $response = $this->handler->handle(
            $this->createRequest('POST', [
                'how' => ReplacementAttorneyDecisions::LPA_DECISION_HOW_JOINTLY,
                'version' => self::IF_MATCH_VALUE,
            ], $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString(
            '/lpa/91333263035/certificate-provider',
            $response->getHeaderLine('Location')
        );
    }

    #[Test]
    public function postValidValueChangedSavesAndRedirects(): void
    {
        $this->buildFixtures(['lpaApplicationService']);
        $decisions = new ReplacementAttorneyDecisions();
        $decisions->how = ReplacementAttorneyDecisions::LPA_DECISION_HOW_JOINTLY;
        $decisions->howDetails = null;

        $lpa = $this->createLpa($decisions);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'how' => ReplacementAttorneyDecisions::LPA_DECISION_HOW_JOINTLY_AND_SEVERALLY,
        ]);

        $this->lpaApplicationService
            ->expects($this->once())
            ->method('setReplacementAttorneyDecisions')
            ->willReturn(true);

        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/certificate-provider');

        $response = $this->handler->handle(
            $this->createRequest('POST', [
                'how' => ReplacementAttorneyDecisions::LPA_DECISION_HOW_JOINTLY_AND_SEVERALLY,
                'version' => self::IF_MATCH_VALUE,
            ], $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    #[Test]
    public function postValidCreatesNewDecisionsWhenNoneExist(): void
    {
        $this->buildFixtures(['lpaApplicationService']);
        $lpa = $this->createLpa();

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'how' => ReplacementAttorneyDecisions::LPA_DECISION_HOW_JOINTLY,
        ]);

        $this->lpaApplicationService
            ->expects($this->once())
            ->method('setReplacementAttorneyDecisions')
            ->willReturn(true);

        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/certificate-provider');

        $response = $this->handler->handle(
            $this->createRequest('POST', [
                'how' => ReplacementAttorneyDecisions::LPA_DECISION_HOW_JOINTLY,
                'version' => self::IF_MATCH_VALUE,
            ], $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    #[Test]
    public function postValidWithDependsSavesHowDetails(): void
    {
        $this->buildFixtures(['lpaApplicationService']);
        $lpa = $this->createLpa();

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'how' => ReplacementAttorneyDecisions::LPA_DECISION_HOW_DEPENDS,
            'howDetails' => 'Custom decision instructions',
        ]);

        $this->lpaApplicationService
            ->expects($this->once())
            ->method('setReplacementAttorneyDecisions')
            ->with(
                $this->anything(),
                $this->callback(function (ReplacementAttorneyDecisions $d): bool {
                    $this->assertSame(ReplacementAttorneyDecisions::LPA_DECISION_HOW_DEPENDS, $d->how);
                    $this->assertSame('Custom decision instructions', $d->howDetails);
                    return true;
                })
            )
            ->willReturn(true);

        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/certificate-provider');

        $response = $this->handler->handle(
            $this->createRequest('POST', [
                'how' => ReplacementAttorneyDecisions::LPA_DECISION_HOW_DEPENDS,
                'howDetails' => 'Custom decision instructions',
                'version' => self::IF_MATCH_VALUE,
            ], $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    #[Test]
    public function postValidApiFailureThrowsException(): void
    {
        $lpa = $this->createLpa();

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'how' => ReplacementAttorneyDecisions::LPA_DECISION_HOW_JOINTLY,
        ]);

        $this->lpaApplicationService
            ->method('setReplacementAttorneyDecisions')
            ->willReturn(false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'API client failed to set replacement attorney decisions for id: 91333263035'
        );

        $this->handler->handle(
            $this->createRequest('POST', [
                'how' => ReplacementAttorneyDecisions::LPA_DECISION_HOW_JOINTLY,
                'version' => self::IF_MATCH_VALUE,
            ], $lpa)
        );
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function decisionTypesValidationGroupProvider(): array
    {
        return [
            'jointly sets validation group' => [
                ReplacementAttorneyDecisions::LPA_DECISION_HOW_JOINTLY,
                true,
            ],
            'jointly and severally sets validation group' => [
                ReplacementAttorneyDecisions::LPA_DECISION_HOW_JOINTLY_AND_SEVERALLY,
                true,
            ],
            'depends does not set validation group' => [
                ReplacementAttorneyDecisions::LPA_DECISION_HOW_DEPENDS,
                false,
            ],
        ];
    }

    #[Test]
    #[DataProvider('decisionTypesValidationGroupProvider')]
    public function setsValidationGroupCorrectlyForDecisionType(
        string $how,
        bool $expectsValidationGroup,
    ): void {
        $this->buildFixtures(['form']);
        $lpa = $this->createLpa();
        $postData = ['how' => $how, 'version' => self::IF_MATCH_VALUE];

        if ($how === ReplacementAttorneyDecisions::LPA_DECISION_HOW_DEPENDS) {
            $postData['howDetails'] = 'Some details';
        }

        if ($expectsValidationGroup) {
            $this->form->expects($this->once())->method('setValidationGroup')->with(['how']);
        } else {
            $this->form->expects($this->never())->method('setValidationGroup');
        }

        $this->form->method('setData');
        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn($postData);
        $this->lpaApplicationService->method('setReplacementAttorneyDecisions')->willReturn(true);
        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/certificate-provider');

        $this->handler->handle($this->createRequest('POST', $postData, $lpa));
    }

    #[Test]
    public function postNonDependsClearsHowDetails(): void
    {
        $this->buildFixtures(['lpaApplicationService']);
        $decisions = new ReplacementAttorneyDecisions();
        $decisions->how = ReplacementAttorneyDecisions::LPA_DECISION_HOW_DEPENDS;
        $decisions->howDetails = 'Old details';

        $lpa = $this->createLpa($decisions);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'how' => ReplacementAttorneyDecisions::LPA_DECISION_HOW_JOINTLY,
        ]);

        $this->lpaApplicationService
            ->expects($this->once())
            ->method('setReplacementAttorneyDecisions')
            ->with(
                $this->anything(),
                $this->callback(function (ReplacementAttorneyDecisions $d): bool {
                    $this->assertSame(ReplacementAttorneyDecisions::LPA_DECISION_HOW_JOINTLY, $d->how);
                    $this->assertNull($d->howDetails);
                    return true;
                })
            )
            ->willReturn(true);

        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/certificate-provider');

        $response = $this->handler->handle(
            $this->createRequest('POST', [
                'how' => ReplacementAttorneyDecisions::LPA_DECISION_HOW_JOINTLY,
                'version' => self::IF_MATCH_VALUE,
            ], $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }
}
