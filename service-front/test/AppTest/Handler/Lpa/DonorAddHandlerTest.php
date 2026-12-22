<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa;

use App\Form\Lpa\DonorForm;
use App\Handler\Lpa\DonorAddHandler;
use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use App\Service\Lpa\ActorReuseDetailsService;
use App\Service\Lpa\Application as LpaApplicationService;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\JsonResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\FormElementManager;
use MakeShared\DataModel\Common\Dob;
use MakeShared\DataModel\Common\LongName;
use MakeShared\DataModel\Lpa\Document\Document;
use MakeShared\DataModel\Lpa\Document\Donor;
use MakeShared\DataModel\Lpa\Lpa;
use MakeShared\DataModel\User\User;
use Mezzio\Helper\UrlHelper;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DonorAddHandlerTest extends TestCase
{
    private TemplateRendererInterface $renderer;
    private FormElementManager $formElementManager;
    private LpaApplicationService $lpaApplicationService;
    private UrlHelper $urlHelper;
    private DonorForm $form;
    private ActorReuseDetailsService $reuseService;
    private DonorAddHandler $handler;

    private array $postData = [
        'name' => ['title' => 'Miss', 'first' => 'Unit', 'last' => 'Test'],
        'email' => ['address' => 'unit@test.com'],
        'dob' => ['day' => 1, 'month' => 2, 'year' => 1970],
        'canSign' => true,
        'version' => '5',
    ];

    protected function setUp(): void
    {
        $this->renderer = $this->createStub(TemplateRendererInterface::class);
        $this->formElementManager = $this->createStub(FormElementManager::class);
        $this->lpaApplicationService = $this->createStub(LpaApplicationService::class);
        $this->urlHelper = $this->createStub(UrlHelper::class);
        $actorReuseDetailsService = $this->createStub(ActorReuseDetailsService::class);
        $actorReuseDetailsService->method('getActorReuseDetails')->willReturn([]);
        $this->form = $this->createStub(DonorForm::class);
        $this->formElementManager->method('get')->willReturnCallback(fn(): DonorForm => $this->form);
        $this->reuseService = $actorReuseDetailsService;
        $this->handler = $this->buildHandler();
    }

    private function buildHandler(?ActorReuseDetailsService $reuseService = null): DonorAddHandler
    {
        return new DonorAddHandler(
            $this->renderer,
            $this->formElementManager,
            $this->lpaApplicationService,
            $this->urlHelper,
            $reuseService ?? $this->reuseService,
        );
    }

    private function mockRenderer(): MockObject&TemplateRendererInterface
    {
        $mock = $this->createMock(TemplateRendererInterface::class);
        $this->renderer = $mock;
        $this->handler = $this->buildHandler();

        return $mock;
    }

    private function mockLpaApplicationService(): MockObject&LpaApplicationService
    {
        $mock = $this->createMock(LpaApplicationService::class);
        $this->lpaApplicationService = $mock;
        $this->handler = $this->buildHandler();

        return $mock;
    }

    private function mockForm(): MockObject&DonorForm
    {
        $mock = $this->createMock(DonorForm::class);
        $this->form = $mock;

        return $mock;
    }

    private function createLpa(?Donor $donor = null): Lpa
    {
        $lpa = new Lpa();
        $lpa->id = 91333263035;
        $lpa->document = new Document();
        $lpa->document->donor = $donor;
        return $lpa;
    }

    private function createDonor(): Donor
    {
        $donor = new Donor();
        $donor->name = new LongName(['title' => 'Miss', 'first' => 'Unit', 'last' => 'Test']);
        $donor->dob = new Dob(['date' => '1970-02-01']);
        return $donor;
    }

    private function createRequest(
        string $method = 'GET',
        array $postData = [],
        ?Lpa $lpa = null,
        bool $isXhr = false,
    ): ServerRequest {
        $lpa = $lpa ?? $this->createLpa();
        $flowChecker = $this->createStub(FormFlowChecker::class);
        $flowChecker->method('nextRoute')->willReturn('lpa/when-lpa-starts');
        $flowChecker->method('getRouteOptions')->willReturn([]);
        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $flowChecker)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/donor/add')
            ->withAttribute(RequestAttribute::USER_DETAILS, $this->createStub(User::class));
        if ($method === 'POST') {
            $request = $request->withParsedBody($postData);
        }
        if ($isXhr) {
            $request = $request->withHeader('X-Requested-With', 'XMLHttpRequest');
        }
        return $request;
    }

    public function testGetRedirectsWhenDonorAlreadyExists(): void
    {
        $lpa = $this->createLpa($this->createDonor());
        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/donor');
        $response = $this->handler->handle($this->createRequest('GET', [], $lpa));
        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    private function createHandlerWithReuseDetails(array $reuseDetails): DonorAddHandler
    {
        $reuseService = $this->createStub(ActorReuseDetailsService::class);
        $reuseService->method('getActorReuseDetails')->willReturn($reuseDetails);

        return $this->buildHandler($reuseService);
    }

    public function testGetWithOneReuseOptionShowsUseMyDetailsLink(): void
    {
        $this->urlHelper->method('generate')->willReturn('/url');
        $this->mockRenderer()->expects($this->once())->method('render')
            ->with('application/authenticated/lpa/donor/form.twig', $this->callback(
                function (array $vars): bool {
                    $this->assertTrue($vars['displayReuseSessionUserLink']);
                    return true;
                }
            ))
            ->willReturn('html');

        $handler = $this->createHandlerWithReuseDetails([['label' => 'Me', 'data' => []]]);
        $response = $handler->handle($this->createRequest());
        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testGetWithMultipleReuseOptionsRedirectsToReuseDetails(): void
    {
        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/reuse-details');

        $handler = $this->createHandlerWithReuseDetails([
            ['label' => 'Me', 'data' => []],
            ['label' => 'Other', 'data' => []],
        ]);
        $response = $handler->handle($this->createRequest());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('reuse-details', $response->getHeaderLine('Location'));
    }

    public function testGetNoDonorRendersForm(): void
    {
        $this->urlHelper->method('generate')->willReturnCallback(
            fn(string $route): string => match ($route) {
                'lpa/donor/add' => '/lpa/91333263035/donor/add',
                default => '/lpa/91333263035/donor',
            }
        );
        $this->mockRenderer()->expects($this->once())->method('render')
            ->with('application/authenticated/lpa/donor/form.twig', $this->callback(
                fn(array $vars) => isset($vars['form'])
                    && $vars['cancelUrl'] === '/lpa/91333263035/donor'
                    && !isset($vars['isPopup'])
            ))
            ->willReturn('html');
        $response = $this->handler->handle($this->createRequest());
        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testGetNoDonorPopupRendersFormWithIsPopup(): void
    {
        $this->urlHelper->method('generate')->willReturnCallback(
            fn(string $route): string => match ($route) {
                'lpa/donor/add' => '/lpa/91333263035/donor/add',
                default => '/lpa/91333263035/donor',
            }
        );
        $this->mockRenderer()->expects($this->once())->method('render')
            ->with('application/authenticated/lpa/donor/form.twig', $this->callback(
                function (array $vars): bool {
                    $this->assertArrayHasKey('form', $vars);
                    $this->assertNotNull($vars['form']);
                    $this->assertTrue($vars['isPopup']);
                    return true;
                }
            ))
            ->willReturn('html');
        $response = $this->handler->handle($this->createRequest('GET', [], null, true));
        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostInvalidRendersForm(): void
    {
        $this->form->method('isValid')->willReturn(false);
        $this->urlHelper->method('generate')->willReturn('/url');
        $this->mockRenderer()->expects($this->once())->method('render')->willReturn('html');
        $response = $this->handler->handle($this->createRequest('POST', $this->postData));
        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostUseMyDetailsPrefillsFormAndRenders(): void
    {
        $this->urlHelper->method('generate')->willReturn('/url');
        $this->mockForm()->expects($this->once())->method('setData')->with($this->postData);
        $this->mockRenderer()->expects($this->once())->method('render')->willReturn('html');

        $handler = $this->createHandlerWithReuseDetails([
            ['label' => 'Me', 'data' => $this->postData],
        ]);
        $response = $handler->handle($this->createRequest('POST', ['reuse-details' => '0']));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostValidApiFailureThrowsException(): void
    {
        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getModelDataFromValidatedForm')->willReturn($this->postData);
        $this->urlHelper->method('generate')->willReturn('/url');
        $this->lpaApplicationService->method('setDonor')->willReturn(false);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('API client failed to save LPA donor for id: 91333263035');
        $this->handler->handle($this->createRequest('POST', $this->postData));
    }

    public function testPostValidSuccessRedirects(): void
    {
        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getModelDataFromValidatedForm')->willReturn($this->postData);
        $this->urlHelper->method('generate')->willReturnCallback(
            fn(string $route): string => match ($route) {
                'lpa/when-lpa-starts' => '/lpa/91333263035/when-lpa-starts',
                default => '/url',
            }
        );
        $this->mockLpaApplicationService()->expects($this->once())->method('setDonor')->willReturn(true);
        $response = $this->handler->handle($this->createRequest('POST', $this->postData));
        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testPostValidXhrReturnsJsonSuccess(): void
    {
        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getModelDataFromValidatedForm')->willReturn($this->postData);
        $this->urlHelper->method('generate')->willReturn('/url');
        $this->mockLpaApplicationService()->expects($this->once())->method('setDonor')->willReturn(true);
        $response = $this->handler->handle($this->createRequest('POST', $this->postData, null, true));
        $this->assertInstanceOf(JsonResponse::class, $response);
        $body = json_decode($response->getBody()->__toString(), true);
        $this->assertTrue($body['success']);
    }
}
