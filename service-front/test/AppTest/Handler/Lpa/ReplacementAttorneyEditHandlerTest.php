<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa;

use App\Handler\Lpa\ReplacementAttorneyEditHandler;
use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use App\Service\Lpa\ActorReuseDetailsService;
use App\Service\Lpa\Application as LpaApplicationService;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\JsonResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\FormElementManager;
use MakeShared\DataModel\Lpa\Lpa;
use MakeSharedTest\DataModel\FixturesData;
use Mezzio\Helper\UrlHelper;
use Mezzio\Router\RouteResult;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ReplacementAttorneyEditHandlerTest extends TestCase
{
    private TemplateRendererInterface&Stub $renderer;
    private FormElementManager&Stub $formElementManager;
    private LpaApplicationService&Stub $lpaApplicationService;
    private ActorReuseDetailsService&Stub $actorReuseDetailsService;
    private ReplacementAttorneyEditHandler $handler;

    private array $postDataHuman = [
        'name' => ['title' => 'Miss', 'first' => 'Unit', 'last' => 'Test'],
        'address' => [
            'address1' => 'Address line 1',
            'address2' => 'Address line 2',
            'address3' => 'Address line 3',
            'postcode' => 'PO5 3DE',
        ],
        'email' => ['address' => 'unit@test.com'],
        'dob' => ['day' => '01', 'month' => '02', 'year' => '1980'],
        'version' => '5',
    ];

    private array $postDataTrust = [
        'name' => 'Unit Test Company',
        'number' => '0123456789',
        'address' => [
            'address1' => 'Address line 1',
            'address2' => 'Address line 2',
            'address3' => 'Address line 3',
            'postcode' => 'PO5 3DE',
        ],
        'email' => ['address' => 'unit@test.com'],
        'version' => '5',
    ];

    protected function setUp(): void
    {
        $this->renderer = $this->createStub(TemplateRendererInterface::class);
        $this->formElementManager = $this->createStub(FormElementManager::class);
        $this->lpaApplicationService = $this->createStub(LpaApplicationService::class);
        $this->actorReuseDetailsService = $this->createStub(ActorReuseDetailsService::class);

        $this->actorReuseDetailsService->method('getActorsList')->willReturn([]);

        $this->handler = $this->buildHandler();
    }

    private function buildHandler(
        ?TemplateRendererInterface $renderer = null,
        ?ActorReuseDetailsService $actorReuseDetailsService = null
    ): ReplacementAttorneyEditHandler {
        $urlHelper = $this->createStub(UrlHelper::class);
        $urlHelper->method('generate')->willReturnCallback(
            fn(string $route, array $params = [], array $options = []): string =>
                '/lpa/' . ($params['lpa-id'] ?? '') . '/' . $route
        );

        return new ReplacementAttorneyEditHandler(
            $renderer ?? $this->renderer,
            $this->formElementManager,
            $this->lpaApplicationService,
            $urlHelper,
            $actorReuseDetailsService ?? $this->actorReuseDetailsService,
        );
    }

    private function createLpa(bool $withTrust = false): Lpa
    {
        $lpa = FixturesData::getPfLpa();
        if ($withTrust) {
            $lpa->document->replacementAttorneys[] = FixturesData::getAttorneyTrust();
        }
        return $lpa;
    }

    /**
     * @psalm-param int<-1, max> $idx
     */
    private function createRequest(
        string $method = 'GET',
        array $postData = [],
        ?Lpa $lpa = null,
        int $idx = 0,
        bool $isXhr = false,
    ): ServerRequest {
        $lpa = $lpa ?? $this->createLpa();
        $flowChecker = $this->createStub(FormFlowChecker::class);
        $flowChecker->method('nextRoute')->willReturn('lpa/replacement-attorney');
        $flowChecker->method('getRouteOptions')->willReturn([]);

        $routeResult = $this->createStub(RouteResult::class);
        $routeResult->method('getMatchedParams')->willReturn(['lpa-id' => $lpa->id, 'idx' => $idx]);

        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $flowChecker)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/replacement-attorney/edit')
            ->withAttribute(RouteResult::class, $routeResult);

        if ($method === 'POST') {
            $request = $request->withParsedBody($postData);
        }

        if ($isXhr) {
            $request = $request->withHeader('X-Requested-With', 'XMLHttpRequest');
        }

        return $request;
    }

    public function testGetWithInvalidIdxReturns404(): void
    {
        $response = $this->handler->handle($this->createRequest('GET', [], null, -1));

        $this->assertSame(404, $response->getStatusCode());
    }

    public function testGetHumanAttorneyRendersPersonForm(): void
    {
        $lpa = $this->createLpa();
        $form = $this->createMock(\App\Form\Lpa\AttorneyForm::class);
        $this->formElementManager->method('get')->willReturn($form);
        $form->expects($this->once())->method('bind');

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->once())->method('render')
            ->with(
                'application/authenticated/lpa/replacement-attorney/person-form.twig',
                $this->callback(function (array $vars): bool {
                    $this->assertArrayHasKey('form', $vars);
                    $this->assertNotNull($vars['form']);
                    $this->assertArrayHasKey('cancelUrl', $vars);
                    $this->assertNotNull($vars['cancelUrl']);
                    return true;
                })
            )
            ->willReturn('html');

        $response = $this->buildHandler($renderer)->handle($this->createRequest('GET', [], $lpa, 0));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testGetHumanAttorneyExcludesEditedAttorneyFromActorsList(): void
    {
        $lpa = $this->createLpa();
        $idx = 0;
        $form = $this->createStub(\App\Form\Lpa\AttorneyForm::class);
        $this->formElementManager->method('get')->willReturn($form);

        $actorReuseDetailsService = $this->createMock(ActorReuseDetailsService::class);
        $actorReuseDetailsService->expects($this->once())
            ->method('getActorsList')
            ->with($lpa, false, $idx)
            ->willReturn([]);

        $this->renderer->method('render')->willReturn('html');

        $this->buildHandler(actorReuseDetailsService: $actorReuseDetailsService)->handle($this->createRequest('GET', [], $lpa, $idx));
    }

    public function testGetTrustAttorneyRendersTrustForm(): void
    {
        $lpa = $this->createLpa(true);
        $trustIdx = count($lpa->document->replacementAttorneys) - 1;

        $form = $this->createMock(\App\Form\Lpa\TrustCorporationForm::class);
        $this->formElementManager->method('get')->willReturn($form);
        $form->expects($this->once())->method('bind');

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->once())->method('render')
            ->with('application/authenticated/lpa/replacement-attorney/trust-form.twig', $this->anything())
            ->willReturn('html');

        $response = $this->buildHandler($renderer)->handle($this->createRequest('GET', [], $lpa, $trustIdx));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testGetPopupAddsIsPopupParam(): void
    {
        $form = $this->createStub(\App\Form\Lpa\AttorneyForm::class);
        $this->formElementManager->method('get')->willReturn($form);

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->once())->method('render')
            ->with($this->anything(), $this->callback(function (array $vars): bool {
                $this->assertTrue($vars['isPopup'] ?? false);
                return true;
            }))
            ->willReturn('html');

        $response = $this->buildHandler($renderer)->handle($this->createRequest('GET', [], null, 0, true));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostInvalidRendersForm(): void
    {
        $form = $this->createStub(\App\Form\Lpa\AttorneyForm::class);
        $form->method('isValid')->willReturn(false);
        $this->formElementManager->method('get')->willReturn($form);

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->once())->method('render')->willReturn('html');

        $response = $this->buildHandler($renderer)->handle($this->createRequest('POST', $this->postDataHuman, null, 0));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostValidThrowsExceptionWhenApiCallFails(): void
    {
        $form = $this->createStub(\App\Form\Lpa\AttorneyForm::class);
        $form->method('isValid')->willReturn(true);
        $form->method('getModelDataFromValidatedForm')->willReturn($this->postDataHuman);
        $this->formElementManager->method('get')->willReturn($form);
        $this->lpaApplicationService->method('setReplacementAttorney')->willReturn(false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('API client failed to update replacement attorney');

        $this->handler->handle($this->createRequest('POST', $this->postDataHuman, null, 0));
    }

    public function testPostValidRedirectsOnSuccess(): void
    {
        $form = $this->createStub(\App\Form\Lpa\AttorneyForm::class);
        $form->method('isValid')->willReturn(true);
        $form->method('getModelDataFromValidatedForm')->willReturn($this->postDataHuman);
        $this->formElementManager->method('get')->willReturn($form);
        $this->lpaApplicationService->method('setReplacementAttorney')->willReturn(true);

        $response = $this->handler->handle($this->createRequest('POST', $this->postDataHuman, null, 0));

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testPostValidReturnsJsonForPopup(): void
    {
        $form = $this->createStub(\App\Form\Lpa\AttorneyForm::class);
        $form->method('isValid')->willReturn(true);
        $form->method('getModelDataFromValidatedForm')->willReturn($this->postDataHuman);
        $this->formElementManager->method('get')->willReturn($form);
        $this->lpaApplicationService->method('setReplacementAttorney')->willReturn(true);

        $response = $this->handler->handle($this->createRequest('POST', $this->postDataHuman, null, 0, true));

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertStringContainsString('"success":true', (string) $response->getBody());
    }

    public function testPostValidTrustAttorneyRedirectsOnSuccess(): void
    {
        $lpa = $this->createLpa(true);
        $trustIdx = count($lpa->document->replacementAttorneys) - 1;

        $form = $this->createStub(\App\Form\Lpa\TrustCorporationForm::class);
        $form->method('isValid')->willReturn(true);
        $form->method('getModelDataFromValidatedForm')->willReturn($this->postDataTrust);
        $this->formElementManager->method('get')->willReturn($form);
        $this->lpaApplicationService->method('setReplacementAttorney')->willReturn(true);

        $response = $this->handler->handle($this->createRequest('POST', $this->postDataTrust, $lpa, $trustIdx));

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }
}
