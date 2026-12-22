<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa;

use App\Form\Lpa\TrustCorporationForm;
use App\Handler\Lpa\ReplacementAttorneyAddTrustHandler;
use App\Middleware\CsrfValidationMiddleware;
use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use App\Service\Lpa\ActorReuseDetailsService;
use App\Service\Lpa\Application as LpaApplicationService;
use App\Service\Lpa\Metadata;
use App\Service\Lpa\ReplacementAttorneyCleanup;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\FormElementManager;
use MakeShared\DataModel\Lpa\Lpa;
use MakeShared\DataModel\User\User;
use MakeSharedTest\DataModel\FixturesData;
use Mezzio\Helper\UrlHelper;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ReplacementAttorneyAddTrustHandlerTest extends TestCase
{
    private TemplateRendererInterface&Stub $renderer;
    private LpaApplicationService&Stub $lpaApplicationService;
    private UrlHelper&Stub $urlHelper;
    private Metadata&Stub $metadata;
    private ReplacementAttorneyCleanup&Stub $replacementAttorneyCleanup;
    /** @var TrustCorporationForm&Stub */
    private Stub $form;
    private ReplacementAttorneyAddTrustHandler $handler;

    private array $postDataTrust = [
        'name'    => 'Unit Test Company',
        'number'  => '0123456789',
        'address' => [
            'address1' => 'Address line 1',
            'address2' => 'Address line 2',
            'address3' => 'Address line 3',
            'postcode' => 'PO5 3DE',
        ],
        'email'   => ['address' => 'unit@test.com'],
        'version' => '5',
    ];

    protected function setUp(): void
    {
        $this->renderer                   = $this->createStub(TemplateRendererInterface::class);
        $this->lpaApplicationService      = $this->createStub(LpaApplicationService::class);
        $this->urlHelper                  = $this->createStub(UrlHelper::class);
        $this->metadata                   = $this->createStub(Metadata::class);
        $this->replacementAttorneyCleanup = $this->createStub(ReplacementAttorneyCleanup::class);
        $this->form                       = $this->createStub(TrustCorporationForm::class);

        $this->urlHelper->method('generate')->willReturnCallback(
            fn(string $route, array $params = [], array $options = []): string =>
                '/lpa/' . ($params['lpa-id'] ?? '') . '/' . $route
        );

        $this->handler = $this->buildHandler();
    }

    private function buildHandler(): ReplacementAttorneyAddTrustHandler
    {
        $actorReuseDetailsService = $this->createStub(ActorReuseDetailsService::class);
        $actorReuseDetailsService->method('getActorReuseDetails')->willReturn([]);
        $actorReuseDetailsService->method('getActorsList')->willReturn([]);
        $actorReuseDetailsService->method('allowTrust')->willReturn(true);

        return $this->makeHandler($actorReuseDetailsService);
    }

    private function makeHandler(ActorReuseDetailsService $reuseService): ReplacementAttorneyAddTrustHandler
    {
        $formElementManager = $this->createStub(FormElementManager::class);
        $formElementManager->method('get')->willReturn($this->form);

        return new ReplacementAttorneyAddTrustHandler(
            $this->renderer,
            $formElementManager,
            $this->lpaApplicationService,
            $this->urlHelper,
            $reuseService,
            $this->metadata,
            $this->replacementAttorneyCleanup,
        );
    }

    private function createLpa(): Lpa
    {
        $lpa                                 = FixturesData::getPfLpa();
        $lpa->document->replacementAttorneys = [];
        return $lpa;
    }

    private function createRequest(
        string $method = 'GET',
        array $postData = [],
        ?Lpa $lpa = null,
    ): ServerRequest {
        $lpa         = $lpa ?? $this->createLpa();
        $flowChecker = $this->createStub(FormFlowChecker::class);
        $flowChecker->method('nextRoute')->willReturn('lpa/when-replacement-attorney-step-in');
        $flowChecker->method('getRouteOptions')->willReturn([]);

        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $flowChecker)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/replacement-attorney/add-trust')
            ->withAttribute(RequestAttribute::USER_DETAILS, $this->createStub(User::class))
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token');

        if ($method === 'POST') {
            $request = $request->withParsedBody($postData);
        }

        return $request;
    }

    private function createHandlerWithTrustDisallowed(): ReplacementAttorneyAddTrustHandler
    {
        $reuseService = $this->createStub(ActorReuseDetailsService::class);
        $reuseService->method('getActorReuseDetails')->willReturn([]);
        $reuseService->method('getActorsList')->willReturn([]);
        $reuseService->method('allowTrust')->willReturn(false);

        return $this->makeHandler($reuseService);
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

    public function testGetRedirectsToAddHumanWhenTrustNotAllowed(): void
    {
        $handler = $this->createHandlerWithTrustDisallowed();

        $response = $handler->handle($this->createRequest());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('replacement-attorney/add', $response->getHeaderLine('Location'));
    }

    public function testGetRendersForm(): void
    {
        $renderer = $this->mockProperty('renderer', TemplateRendererInterface::class);
        $renderer->expects($this->once())->method('render')
            ->with(
                'application/authenticated/lpa/replacement-attorney/trust-form.twig',
                $this->callback(
                    function (array $vars): bool {
                        $this->assertArrayHasKey('form', $vars);
                        $this->assertNotNull($vars['form']);
                        $this->assertArrayHasKey('cancelUrl', $vars);
                        $this->assertNotNull($vars['cancelUrl']);
                        $this->assertSame('lpa/replacement-attorney/add', $vars['switchAttorneyTypeRoute']);
                        return true;
                    }
                )
            )
            ->willReturn('html');

        $response = $this->handler->handle($this->createRequest());

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostInvalidRendersForm(): void
    {
        $renderer = $this->mockProperty('renderer', TemplateRendererInterface::class);
        $this->form->method('isValid')->willReturn(false);
        $renderer->expects($this->once())->method('render')->willReturn('html');

        $response = $this->handler->handle($this->createRequest('POST', $this->postDataTrust));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostValidThrowsExceptionWhenApiCallFails(): void
    {
        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getModelDataFromValidatedForm')->willReturn($this->postDataTrust);
        $this->lpaApplicationService->method('addReplacementAttorney')->willReturn(false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('API client failed to add trust corporation replacement attorney');

        $this->handler->handle($this->createRequest('POST', $this->postDataTrust));
    }

    public function testPostValidRedirectsOnSuccess(): void
    {
        $replacementAttorneyCleanup = $this->mockProperty('replacementAttorneyCleanup', ReplacementAttorneyCleanup::class);
        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getModelDataFromValidatedForm')->willReturn($this->postDataTrust);
        $this->lpaApplicationService->method('addReplacementAttorney')->willReturn(true);
        $replacementAttorneyCleanup->expects($this->once())->method('cleanUp');

        $response = $this->handler->handle($this->createRequest('POST', $this->postDataTrust));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('when-replacement-attorney-step-in', $response->getHeaderLine('Location'));
    }

    public function testPostValidSetsMetadataWhenNotAlreadyConfirmed(): void
    {
        $metadata = $this->mockProperty('metadata', Metadata::class);
        $lpa      = $this->createLpa();
        unset($lpa->metadata[Lpa::REPLACEMENT_ATTORNEYS_CONFIRMED]);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getModelDataFromValidatedForm')->willReturn($this->postDataTrust);
        $this->lpaApplicationService->method('addReplacementAttorney')->willReturn(true);
        $this->replacementAttorneyCleanup->method('cleanUp');
        $metadata->expects($this->once())->method('setReplacementAttorneysConfirmed');

        $response = $this->handler->handle($this->createRequest('POST', $this->postDataTrust, $lpa));

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testPostValidDoesNotSetMetadataWhenAlreadyConfirmed(): void
    {
        $metadata                                            = $this->mockProperty('metadata', Metadata::class);
        $lpa                                                 = $this->createLpa();
        $lpa->metadata[Lpa::REPLACEMENT_ATTORNEYS_CONFIRMED] = true;

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getModelDataFromValidatedForm')->willReturn($this->postDataTrust);
        $this->lpaApplicationService->method('addReplacementAttorney')->willReturn(true);
        $this->replacementAttorneyCleanup->method('cleanUp');
        $metadata->expects($this->never())->method('setReplacementAttorneysConfirmed');

        $this->handler->handle($this->createRequest('POST', $this->postDataTrust, $lpa));
    }
}
