<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa;

use App\Form\Lpa\HowAttorneysMakeDecisionForm;
use App\Handler\Lpa\HowPrimaryAttorneysMakeDecisionHandler;
use App\Middleware\CsrfValidationMiddleware;
use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use App\Service\Lpa\Applicant as ApplicantService;
use App\Service\Lpa\Application as LpaApplicationService;
use App\Service\Lpa\ReplacementAttorneyCleanup;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\FormElementManager;
use MakeShared\DataModel\Lpa\Document\Decisions\PrimaryAttorneyDecisions;
use MakeShared\DataModel\Lpa\Document\Document;
use MakeShared\DataModel\Lpa\Lpa;
use Mezzio\Helper\UrlHelper;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class HowPrimaryAttorneysMakeDecisionHandlerTest extends TestCase
{
    private TemplateRendererInterface&Stub $renderer;
    private LpaApplicationService&Stub $lpaApplicationService;
    private UrlHelper&Stub $urlHelper;
    private ApplicantService&Stub $applicantService;
    private ReplacementAttorneyCleanup&Stub $replacementAttorneyCleanup;
    /** @var HowAttorneysMakeDecisionForm&Stub */
    private Stub $form;
    private HowPrimaryAttorneysMakeDecisionHandler $handler;

    protected function setUp(): void
    {
        $this->renderer                   = $this->createStub(TemplateRendererInterface::class);
        $this->lpaApplicationService      = $this->createStub(LpaApplicationService::class);
        $this->urlHelper                  = $this->createStub(UrlHelper::class);
        $this->applicantService           = $this->createStub(ApplicantService::class);
        $this->replacementAttorneyCleanup = $this->createStub(ReplacementAttorneyCleanup::class);
        $this->form                       = $this->createStub(HowAttorneysMakeDecisionForm::class);

        $this->handler = $this->buildHandler();
    }

    private function buildHandler(): HowPrimaryAttorneysMakeDecisionHandler
    {
        $formElementManager = $this->createStub(FormElementManager::class);
        $formElementManager
            ->method('get')
            ->willReturn($this->form);

        return new HowPrimaryAttorneysMakeDecisionHandler(
            $this->renderer,
            $formElementManager,
            $this->lpaApplicationService,
            $this->urlHelper,
            $this->applicantService,
            $this->replacementAttorneyCleanup,
        );
    }

    private function createLpa(
        ?string $how = null,
        ?string $howDetails = null,
    ): Lpa {
        $lpa           = new Lpa();
        $lpa->id       = 91333263035;
        $lpa->version  = 5;
        $lpa->document = new Document();

        $decisions                               = new PrimaryAttorneyDecisions();
        $decisions->how                          = $how;
        $decisions->howDetails                   = $howDetails;
        $lpa->document->primaryAttorneyDecisions = $decisions;

        return $lpa;
    }

    private function createRequest(
        string $method = 'GET',
        array $postData = [],
        ?Lpa $lpa = null,
    ): ServerRequest {
        $lpa = $lpa ?? $this->createLpa(PrimaryAttorneyDecisions::LPA_DECISION_HOW_JOINTLY_AND_SEVERALLY);

        $flowChecker = $this->createStub(FormFlowChecker::class);
        $flowChecker->method('nextRoute')->willReturn('lpa/replacement-attorney');
        $flowChecker->method('getRouteOptions')->willReturn([]);

        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $flowChecker)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/how-primary-attorneys-make-decision')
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

    public function testGetBindsExistingDecisionsAndRendersForm(): void
    {
        $form = $this->mockProperty('form', HowAttorneysMakeDecisionForm::class);
        $lpa  = $this->createLpa(PrimaryAttorneyDecisions::LPA_DECISION_HOW_JOINTLY);

        $form
            ->expects($this->once())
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
            $this->createRequest('POST', [
                'how'     => PrimaryAttorneyDecisions::LPA_DECISION_HOW_JOINTLY,
                'version' => '5',
            ])
        );

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostSetsValidationGroupWhenNotDepends(): void
    {
        $form = $this->mockProperty('form', HowAttorneysMakeDecisionForm::class);
        $form
            ->expects($this->once())
            ->method('setValidationGroup')
            ->with(['how']);

        $form->method('isValid')->willReturn(false);
        $this->renderer->method('render')->willReturn('rendered-html');

        $this->handler->handle(
            $this->createRequest('POST', [
                'how'     => PrimaryAttorneyDecisions::LPA_DECISION_HOW_JOINTLY,
                'version' => '5',
            ])
        );
    }

    public function testPostDoesNotSetValidationGroupWhenDepends(): void
    {
        $form = $this->mockProperty('form', HowAttorneysMakeDecisionForm::class);
        $form
            ->expects($this->never())
            ->method('setValidationGroup');

        $form->method('isValid')->willReturn(false);
        $this->renderer->method('render')->willReturn('rendered-html');

        $this->handler->handle(
            $this->createRequest('POST', [
                'how'     => PrimaryAttorneyDecisions::LPA_DECISION_HOW_DEPENDS,
                'version' => '5',
            ])
        );
    }

    public function testPostValidValueUnchangedSkipsSaveAndRedirects(): void
    {
        $lpaApplicationService      = $this->mockProperty('lpaApplicationService', LpaApplicationService::class);
        $replacementAttorneyCleanup = $this->mockProperty('replacementAttorneyCleanup', ReplacementAttorneyCleanup::class);
        $applicantService           = $this->mockProperty('applicantService', ApplicantService::class);
        $lpa                        = $this->createLpa(PrimaryAttorneyDecisions::LPA_DECISION_HOW_JOINTLY);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'how' => PrimaryAttorneyDecisions::LPA_DECISION_HOW_JOINTLY,
        ]);

        $lpaApplicationService
            ->expects($this->never())
            ->method('setPrimaryAttorneyDecisions');

        $replacementAttorneyCleanup
            ->expects($this->never())
            ->method('cleanUp');

        $applicantService
            ->expects($this->never())
            ->method('cleanUp');

        $this->urlHelper->method('generate')
            ->willReturn('/lpa/91333263035/replacement-attorney');

        $response = $this->handler->handle(
            $this->createRequest('POST', [
                'how'     => PrimaryAttorneyDecisions::LPA_DECISION_HOW_JOINTLY,
                'version' => '5',
            ], $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString(
            '/lpa/91333263035/replacement-attorney',
            $response->getHeaderLine('Location')
        );
    }

    public function testPostValidValueChangedSavesAndRedirects(): void
    {
        $lpaApplicationService      = $this->mockProperty('lpaApplicationService', LpaApplicationService::class);
        $replacementAttorneyCleanup = $this->mockProperty('replacementAttorneyCleanup', ReplacementAttorneyCleanup::class);
        $applicantService           = $this->mockProperty('applicantService', ApplicantService::class);
        $lpa                        = $this->createLpa(PrimaryAttorneyDecisions::LPA_DECISION_HOW_JOINTLY);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'how' => PrimaryAttorneyDecisions::LPA_DECISION_HOW_JOINTLY_AND_SEVERALLY,
        ]);

        $lpaApplicationService
            ->expects($this->once())
            ->method('setPrimaryAttorneyDecisions')
            ->willReturn(true);

        $replacementAttorneyCleanup
            ->expects($this->once())
            ->method('cleanUp');

        $applicantService
            ->expects($this->once())
            ->method('cleanUp');

        $this->urlHelper->method('generate')
            ->willReturn('/lpa/91333263035/replacement-attorney');

        $response = $this->handler->handle(
            $this->createRequest('POST', [
                'how'     => PrimaryAttorneyDecisions::LPA_DECISION_HOW_JOINTLY_AND_SEVERALLY,
                'version' => '5',
            ], $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testPostValidDependsWithDetailsChangedSavesAndRedirects(): void
    {
        $lpaApplicationService      = $this->mockProperty('lpaApplicationService', LpaApplicationService::class);
        $replacementAttorneyCleanup = $this->mockProperty('replacementAttorneyCleanup', ReplacementAttorneyCleanup::class);
        $applicantService           = $this->mockProperty('applicantService', ApplicantService::class);
        $lpa                        = $this->createLpa(PrimaryAttorneyDecisions::LPA_DECISION_HOW_JOINTLY);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'how'        => PrimaryAttorneyDecisions::LPA_DECISION_HOW_DEPENDS,
            'howDetails' => 'Some details about decisions',
        ]);

        $lpaApplicationService
            ->expects($this->once())
            ->method('setPrimaryAttorneyDecisions')
            ->willReturn(true);

        $replacementAttorneyCleanup
            ->expects($this->once())
            ->method('cleanUp');

        $applicantService
            ->expects($this->once())
            ->method('cleanUp');

        $this->urlHelper->method('generate')
            ->willReturn('/lpa/91333263035/replacement-attorney');

        $response = $this->handler->handle(
            $this->createRequest('POST', [
                'how'        => PrimaryAttorneyDecisions::LPA_DECISION_HOW_DEPENDS,
                'howDetails' => 'Some details about decisions',
                'version'    => '5',
            ], $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testPostValidDependsWithoutDetailsStripsHowDetails(): void
    {
        $lpaApplicationService = $this->mockProperty('lpaApplicationService', LpaApplicationService::class);
        $lpa                   = $this->createLpa(
            PrimaryAttorneyDecisions::LPA_DECISION_HOW_DEPENDS,
            'Old details'
        );

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'how' => PrimaryAttorneyDecisions::LPA_DECISION_HOW_JOINTLY,
        ]);

        $lpaApplicationService
            ->expects($this->once())
            ->method('setPrimaryAttorneyDecisions')
            ->with(
                $this->anything(),
                $this->callback(function (PrimaryAttorneyDecisions $decisions): bool {
                    $this->assertSame(PrimaryAttorneyDecisions::LPA_DECISION_HOW_JOINTLY, $decisions->how);
                    $this->assertNull($decisions->howDetails);
                    return true;
                })
            )
            ->willReturn(true);

        $this->urlHelper->method('generate')
            ->willReturn('/lpa/91333263035/replacement-attorney');

        $response = $this->handler->handle(
            $this->createRequest('POST', [
                'how'     => PrimaryAttorneyDecisions::LPA_DECISION_HOW_JOINTLY,
                'version' => '5',
            ], $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testPostValidApiFailureThrowsException(): void
    {
        $lpa = $this->createLpa(PrimaryAttorneyDecisions::LPA_DECISION_HOW_JOINTLY);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'how' => PrimaryAttorneyDecisions::LPA_DECISION_HOW_JOINTLY_AND_SEVERALLY,
        ]);

        $this->lpaApplicationService
            ->method('setPrimaryAttorneyDecisions')
            ->willReturn(false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'API client failed to set primary attorney decisions for id: 91333263035'
        );

        $this->handler->handle(
            $this->createRequest('POST', [
                'how'     => PrimaryAttorneyDecisions::LPA_DECISION_HOW_JOINTLY_AND_SEVERALLY,
                'version' => '5',
            ], $lpa)
        );
    }

    #[DataProvider('howDetailsUnchangedProvider')]
    public function testPostValidDetailsUnchangedSkipsSave(
        string $existingHow,
        ?string $existingHowDetails,
        string $postHow,
        ?string $postHowDetails,
    ): void {
        $lpaApplicationService = $this->mockProperty('lpaApplicationService', LpaApplicationService::class);
        $lpa                   = $this->createLpa($existingHow, $existingHowDetails);

        $formData = ['how' => $postHow, 'version' => '5'];
        if ($postHowDetails !== null) {
            $formData['howDetails'] = $postHowDetails;
        }

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn($formData);

        $lpaApplicationService
            ->expects($this->never())
            ->method('setPrimaryAttorneyDecisions');

        $this->urlHelper->method('generate')
            ->willReturn('/lpa/91333263035/replacement-attorney');

        $response = $this->handler->handle(
            $this->createRequest('POST', $formData, $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    /**
     * @return array<string, array{0: string, 1: string|null, 2: string, 3: string|null}>
     */
    public static function howDetailsUnchangedProvider(): array
    {
        return [
            'jointly unchanged'                   => [
                PrimaryAttorneyDecisions::LPA_DECISION_HOW_JOINTLY,
                null,
                PrimaryAttorneyDecisions::LPA_DECISION_HOW_JOINTLY,
                null,
            ],
            'jointly-and-severally unchanged'     => [
                PrimaryAttorneyDecisions::LPA_DECISION_HOW_JOINTLY_AND_SEVERALLY,
                null,
                PrimaryAttorneyDecisions::LPA_DECISION_HOW_JOINTLY_AND_SEVERALLY,
                null,
            ],
            'depends with same details unchanged' => [
                PrimaryAttorneyDecisions::LPA_DECISION_HOW_DEPENDS,
                'Some details',
                PrimaryAttorneyDecisions::LPA_DECISION_HOW_DEPENDS,
                'Some details',
            ],
        ];
    }
}
