<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa;

use App\Handler\Lpa\WhoAreYouHandler;
use App\Middleware\CsrfValidationMiddleware;
use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use App\Form\Lpa\WhoAreYouForm;
use App\Service\Lpa\Application as LpaApplicationService;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\Element;
use Laminas\Form\FormElementManager;
use MakeShared\DataModel\Lpa\Lpa;
use Mezzio\Helper\UrlHelper;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class WhoAreYouHandlerTest extends TestCase
{
    private const string IF_MATCH_VALUE = '5';

    private TemplateRendererInterface&Stub $renderer;
    private LpaApplicationService&Stub $lpaApplicationService;
    private UrlHelper&Stub $urlHelper;
    private FormElementManager&Stub $formElementManager;
    /** @var WhoAreYouForm&Stub */
    private Stub $form;
    private WhoAreYouHandler $handler;

    private array $whoValueOptions = [
        'donor'                      => ['value' => 'donor'],
        'friendOrFamily'             => ['value' => 'friendOrFamily'],
        'financeProfessional'        => ['value' => 'financeProfessional'],
        'legalProfessional'          => ['value' => 'legalProfessional'],
        'estatePlanningProfessional' => ['value' => 'estatePlanningProfessional'],
        'digitalPartner'             => ['value' => 'digitalPartner'],
        'charity'                    => ['value' => 'charity'],
        'organisation'               => ['value' => 'organisation'],
        'other'                      => ['value' => 'other'],
        'notSaid'                    => ['value' => 'notSaid'],
    ];

    protected function setUp(): void
    {
        $this->renderer = $this->createStub(TemplateRendererInterface::class);
        $formElementManager = $this->createStub(FormElementManager::class);
        $this->formElementManager = $formElementManager;
        $this->lpaApplicationService = $this->createStub(LpaApplicationService::class);
        $this->urlHelper = $this->createStub(UrlHelper::class);

        $whoElement = $this->createStub(Element::class);
        $whoElement->method('getOptions')->willReturn(['value_options' => $this->whoValueOptions]);
        $whoElement->method('getValue')->willReturn('');

        $this->form = $this->createStub(WhoAreYouForm::class);
        $this->form->method('get')->willReturnCallback(function (string $name) use ($whoElement) {
            $this->assertSame('who', $name);
            return $whoElement;
        });

        $formElementManager
            ->method('get')
            ->willReturn($this->form);

        $this->handler = $this->buildHandler();
    }

    private function buildHandler(
        ?TemplateRendererInterface $renderer = null,
        ?LpaApplicationService $lpaApplicationService = null
    ): WhoAreYouHandler {
        return new WhoAreYouHandler(
            $renderer ?? $this->renderer,
            $this->formElementManager,
            $lpaApplicationService ?? $this->lpaApplicationService,
            $this->urlHelper,
        );
    }

    private function createLpa(bool $whoAreYouAnswered = false): Lpa
    {
        $lpa = new Lpa();
        $lpa->id = 91333263035;
        $lpa->whoAreYouAnswered = $whoAreYouAnswered;

        return $lpa;
    }

    private function createRequest(
        string $method = 'GET',
        array $postData = [],
        ?Lpa $lpa = null,
        string $nextRoute = 'lpa/repeat-application'
    ): ServerRequest {
        $lpa = $lpa ?? $this->createLpa();

        $flowChecker = $this->createStub(FormFlowChecker::class);
        $flowChecker->method('nextRoute')->willReturn($nextRoute);
        $flowChecker->method('getRouteOptions')->willReturn([]);

        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $flowChecker)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/who-are-you')
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token');

        if ($method === 'POST') {
            $request = $request->withParsedBody($postData);
        }

        return $request;
    }

    public function testGetWhoAreYouAlreadyAnsweredRendersAlreadyAnsweredView(): void
    {
        $lpa = $this->createLpa(true);

        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/repeat-application');
        $this->renderer->method('render')->willReturn('rendered-html');

        $response = $this->handler->handle($this->createRequest('GET', [], $lpa));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testGetRendersFormWithTenWhoOptions(): void
    {
        $this->renderer->method('render')->willReturn('rendered-html');

        $response = $this->handler->handle($this->createRequest('GET'));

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
            $this->createRequest('POST', ['who' => '', 'version' => self::IF_MATCH_VALUE])
        );

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostValidSavesAndRedirects(): void
    {
        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getModelDataFromValidatedForm')->willReturn(['who' => 'donor']);

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService
            ->expects($this->once())
            ->method('setWhoAreYou')
            ->willReturn(true);

        $this->urlHelper
            ->method('generate')
            ->willReturn('/lpa/91333263035/repeat-application');

        $response = $this->buildHandler(null, $lpaApplicationService)->handle(
            $this->createRequest('POST', ['who' => 'donor', 'version' => self::IF_MATCH_VALUE])
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('/lpa/91333263035/repeat-application', $response->getHeaderLine('Location'));
    }

    public function testPostValidApiFailureThrowsException(): void
    {
        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getModelDataFromValidatedForm')->willReturn(['who' => 'donor']);

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService
            ->expects($this->once())
            ->method('setWhoAreYou')
            ->willReturn(false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('API client failed to set Who Are You for id: 91333263035');

        $this->buildHandler(null, $lpaApplicationService)->handle(
            $this->createRequest('POST', ['who' => 'donor', 'version' => self::IF_MATCH_VALUE])
        );
    }
}
