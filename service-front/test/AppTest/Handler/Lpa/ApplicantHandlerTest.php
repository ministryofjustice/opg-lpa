<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa;

use App\Form\Lpa\ApplicantForm;
use App\Handler\Lpa\ApplicantHandler;
use App\Middleware\CsrfValidationMiddleware;
use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use App\Service\Lpa\Application as LpaApplicationService;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\FormElementManager;
use Laminas\Form\FormInterface;
use MakeShared\DataModel\Lpa\Document\Correspondence;
use MakeShared\DataModel\Lpa\Document\Decisions\AbstractDecisions;
use MakeShared\DataModel\Lpa\Document\Decisions\PrimaryAttorneyDecisions;
use MakeShared\DataModel\Lpa\Document\Document;
use MakeShared\DataModel\Lpa\Lpa;
use Mezzio\Helper\UrlHelper;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;

final class ApplicantHandlerTest extends TestCase
{
    private const string IF_MATCH_VALUE = '5';

    private TemplateRendererInterface&Stub $renderer;
    private LpaApplicationService&Stub $lpaApplicationService;
    private UrlHelper&Stub $urlHelper;
    private FormInterface&Stub $form;
    private ApplicantHandler $handler;

    protected function setUp(): void
    {
        $this->renderer              = $this->createStub(TemplateRendererInterface::class);
        $this->lpaApplicationService = $this->createStub(LpaApplicationService::class);
        $this->urlHelper             = $this->createStub(UrlHelper::class);
        $this->form                  = $this->createStub(ApplicantForm::class);

        $this->handler = $this->buildHandler();
    }

    private function buildHandler(): ApplicantHandler
    {
        $formElementManager = $this->createStub(FormElementManager::class);
        $formElementManager
            ->method('get')
            ->willReturn($this->form);

        return new ApplicantHandler(
            $this->renderer,
            $formElementManager,
            $this->lpaApplicationService,
            $this->urlHelper,
        );
    }

    /**
     * @param int[]|null|string $whoIsRegistering
     * @psalm-param 'donor'|list{0: 1, 1?: 2}|null $whoIsRegistering
     */
    private function createLpa(
        array|string|null $whoIsRegistering = null,
        int $primaryAttorneyCount = 1,
        string $howDecision = AbstractDecisions::LPA_DECISION_HOW_JOINTLY
    ): Lpa {
        $lpa                             = new Lpa();
        $lpa->id                         = 91333263035;
        $lpa->document                   = new Document();
        $lpa->document->whoIsRegistering = $whoIsRegistering;

        $lpa->document->primaryAttorneyDecisions      = new PrimaryAttorneyDecisions();
        $lpa->document->primaryAttorneyDecisions->how = $howDecision;

        $lpa->document->primaryAttorneys = [];
        for ($i = 1; $i <= $primaryAttorneyCount; $i++) {
            $attorney                          = new stdClass();
            $attorney->id                      = $i;
            $lpa->document->primaryAttorneys[] = $attorney;
        }

        return $lpa;
    }

    private function createRequest(
        string $method = 'GET',
        array $postData = [],
        ?Lpa $lpa = null
    ): ServerRequest {
        $lpa = $lpa ?? $this->createLpa(Correspondence::WHO_DONOR);

        $flowChecker = $this->createStub(FormFlowChecker::class);
        $flowChecker->method('nextRoute')->willReturn('lpa/correspondent');
        $flowChecker->method('getRouteOptions')->willReturn([]);

        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $flowChecker)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/applicant')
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

    public function testGetRequestRendersFormAndBindsStringApplicant(): void
    {
        $form = $this->mockProperty('form', ApplicantForm::class);
        $lpa  = $this->createLpa(Correspondence::WHO_DONOR);

        $form
            ->expects($this->once())
            ->method('setData')
            ->with(['whoIsRegistering' => Correspondence::WHO_DONOR]);

        $this->renderer->method('render')->willReturn('rendered-html');

        $response = $this->handler->handle($this->createRequest('GET', [], $lpa));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testGetBindsMultiplePrimaryAttorneysJointly(): void
    {
        $form = $this->mockProperty('form', ApplicantForm::class);
        $lpa  = $this->createLpa(
            [1, 2],
            3,
            AbstractDecisions::LPA_DECISION_HOW_JOINTLY
        );

        $form
            ->expects($this->once())
            ->method('setData')
            ->with(['whoIsRegistering' => '1,2']);

        $this->renderer->method('render')->willReturn('rendered-html');

        $response = $this->handler->handle($this->createRequest('GET', [], $lpa));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testGetBindsMultiplePrimaryAttorneysJointlyAndSeverally(): void
    {
        $form = $this->mockProperty('form', ApplicantForm::class);
        $lpa  = $this->createLpa(
            [1, 2],
            3,
            AbstractDecisions::LPA_DECISION_HOW_JOINTLY_AND_SEVERALLY
        );

        $form
            ->expects($this->once())
            ->method('setData')
            ->with([
                'whoIsRegistering' => '1,2,3',
                'attorneyList'     => [1, 2],
            ]);

        $this->renderer->method('render')->willReturn('rendered-html');

        $response = $this->handler->handle($this->createRequest('GET', [], $lpa));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostWithInvalidFormRendersForm(): void
    {
        $renderer = $this->mockProperty('renderer', TemplateRendererInterface::class);
        $this->form->method('isValid')->willReturn(false);

        $renderer
            ->expects($this->once())
            ->method('render')
            ->willReturn('rendered-html');

        $response = $this->handler->handle(
            $this->createRequest('POST', ['whoIsRegistering' => 'invalid', 'version' => self::IF_MATCH_VALUE])
        );

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostDonorRegisteringValueUnchangedSkipsSaveAndRedirects(): void
    {
        $lpaApplicationService = $this->mockProperty('lpaApplicationService', LpaApplicationService::class);
        $lpa                   = $this->createLpa(Correspondence::WHO_DONOR);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'whoIsRegistering' => Correspondence::WHO_DONOR,
        ]);

        $lpaApplicationService
            ->expects($this->never())
            ->method('setWhoIsRegistering');

        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/correspondent');

        $response = $this->handler->handle(
            $this->createRequest('POST', [
                'whoIsRegistering' => Correspondence::WHO_DONOR,
                'version'          => self::IF_MATCH_VALUE,
            ], $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('/lpa/91333263035/correspondent', $response->getHeaderLine('Location'));
    }

    public function testPostDonorRegisteringValueChangedSaves(): void
    {
        $lpaApplicationService = $this->mockProperty('lpaApplicationService', LpaApplicationService::class);
        $lpa                   = $this->createLpa([1]);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'whoIsRegistering' => Correspondence::WHO_DONOR,
        ]);

        $lpaApplicationService
            ->expects($this->once())
            ->method('setWhoIsRegistering')
            ->with($this->isInstanceOf(Lpa::class), Correspondence::WHO_DONOR)
            ->willReturn(true);

        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/correspondent');

        $response = $this->handler->handle(
            $this->createRequest('POST', [
                'whoIsRegistering' => Correspondence::WHO_DONOR,
                'version'          => self::IF_MATCH_VALUE,
            ], $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testPostThrowsExceptionWhenApiCallFails(): void
    {
        $lpa = $this->createLpa([1]);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'whoIsRegistering' => Correspondence::WHO_DONOR,
        ]);

        $this->lpaApplicationService
            ->method('setWhoIsRegistering')
            ->willReturn(false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('API client failed to set applicant for id: 91333263035');

        $this->handler->handle(
            $this->createRequest('POST', [
                'whoIsRegistering' => Correspondence::WHO_DONOR,
                'version'          => self::IF_MATCH_VALUE,
            ], $lpa)
        );
    }

    public function testPostAttorneyRegisteringJointlyChangedSuccessful(): void
    {
        $lpaApplicationService = $this->mockProperty('lpaApplicationService', LpaApplicationService::class);
        $lpa                   = $this->createLpa(
            Correspondence::WHO_DONOR,
            3,
            AbstractDecisions::LPA_DECISION_HOW_JOINTLY
        );

        $postData = [
            'whoIsRegistering' => '1',
            'attorneyList'     => '1,2,3',
            'version'          => self::IF_MATCH_VALUE,
        ];

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn($postData);

        $lpaApplicationService
            ->expects($this->once())
            ->method('setWhoIsRegistering')
            ->with($this->isInstanceOf(Lpa::class), ['1'])
            ->willReturn(true);

        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/correspondent');

        $response = $this->handler->handle(
            $this->createRequest('POST', $postData, $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('/lpa/91333263035/correspondent', $response->getHeaderLine('Location'));
    }

    public function testPostAttorneyRegisteringJointlyAndSeverallyChangedSuccessful(): void
    {
        $lpaApplicationService = $this->mockProperty('lpaApplicationService', LpaApplicationService::class);
        $lpa                   = $this->createLpa(
            Correspondence::WHO_DONOR,
            3,
            AbstractDecisions::LPA_DECISION_HOW_JOINTLY_AND_SEVERALLY
        );

        $postData = [
            'whoIsRegistering' => '1',
            'attorneyList'     => '1,2,3',
            'version'          => self::IF_MATCH_VALUE,
        ];

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn($postData);

        $lpaApplicationService
            ->expects($this->once())
            ->method('setWhoIsRegistering')
            ->with($this->isInstanceOf(Lpa::class), '1,2,3')
            ->willReturn(true);

        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/correspondent');

        $response = $this->handler->handle(
            $this->createRequest('POST', $postData, $lpa)
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('/lpa/91333263035/correspondent', $response->getHeaderLine('Location'));
    }
}
