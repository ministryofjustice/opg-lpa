<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa\CertificateProvider;

use App\Form\Lpa\AbstractActorForm;
use App\Handler\Lpa\CertificateProvider\CertificateProviderAddHandler;
use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use App\Service\Lpa\ActorReuseDetailsService;
use App\Service\Lpa\Application as LpaApplicationService;
use App\Service\Lpa\Metadata;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\JsonResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\FormElementManager;
use MakeShared\DataModel\Common\Name;
use MakeShared\DataModel\Lpa\Document\CertificateProvider;
use MakeShared\DataModel\Lpa\Document\Document;
use MakeShared\DataModel\Lpa\Lpa;
use MakeShared\DataModel\User\User;
use Mezzio\Helper\UrlHelper;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CertificateProviderAddHandlerTest extends TestCase
{
    private const string IF_MATCH_VALUE = '5';

    private TemplateRendererInterface&Stub $renderer;
    private FormElementManager&Stub $formElementManager;
    private LpaApplicationService&Stub $lpaApplicationService;
    private UrlHelper&Stub $urlHelper;
    private Metadata&Stub $metadata;
    private ActorReuseDetailsService&Stub $actorReuseDetailsService;

    protected function setUp(): void
    {
        $this->renderer                 = $this->createStub(TemplateRendererInterface::class);
        $this->formElementManager       = $this->createStub(FormElementManager::class);
        $this->lpaApplicationService    = $this->createStub(LpaApplicationService::class);
        $this->urlHelper                = $this->createStub(UrlHelper::class);
        $this->metadata                 = $this->createStub(Metadata::class);
        $this->actorReuseDetailsService = $this->createStub(ActorReuseDetailsService::class);
    }

    private function createHandler(
        ?TemplateRendererInterface $renderer = null,
        ?FormElementManager $formElementManager = null,
        ?LpaApplicationService $lpaApplicationService = null,
        ?UrlHelper $urlHelper = null,
        ?Metadata $metadata = null,
        ?ActorReuseDetailsService $actorReuseDetailsService = null,
    ): CertificateProviderAddHandler {
        return new CertificateProviderAddHandler(
            $renderer ?? $this->renderer,
            $formElementManager ?? $this->formElementManager,
            $lpaApplicationService ?? $this->lpaApplicationService,
            $urlHelper ?? $this->urlHelper,
            $metadata ?? $this->metadata,
            $actorReuseDetailsService ?? $this->actorReuseDetailsService,
        );
    }

    private function createLpa(bool $withCp = false): Lpa
    {
        $lpa                                 = new Lpa();
        $lpa->id                             = 91333263035;
        $lpa->document                       = new Document();
        $lpa->document->primaryAttorneys     = [];
        $lpa->document->replacementAttorneys = [];
        $lpa->document->peopleToNotify       = [];

        if ($withCp) {
            $lpa->document->certificateProvider = new CertificateProvider();
        }

        return $lpa;
    }

    private function createUser(string $first = 'Test', string $last = 'User'): User
    {
        $user       = new User();
        $user->name = new Name(['title' => 'Mr', 'first' => $first, 'last' => $last]);
        return $user;
    }

    private function createRequest(
        string $method = 'GET',
        ?Lpa $lpa = null,
        array $postData = [],
        ?User $user = null,
        array $queryParams = [],
    ): ServerRequest {
        $lpa  = $lpa ?? $this->createLpa();
        $user = $user ?? $this->createUser();

        $flowChecker = $this->createStub(FormFlowChecker::class);
        $flowChecker->method('nextRoute')->willReturn('lpa/people-to-notify');
        $flowChecker->method('getRouteOptions')->willReturn([]);

        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $flowChecker)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/certificate-provider/add')
            ->withAttribute(RequestAttribute::USER_DETAILS, $user)
            ->withQueryParams($queryParams);

        if ($method === 'POST') {
            $request = $request->withParsedBody($postData);
        }

        return $request;
    }

    private function createForm(bool $withExpectations = false): AbstractActorForm&Stub
    {
        $form = $withExpectations
            ? $this->createMock(AbstractActorForm::class)
            : $this->createStub(AbstractActorForm::class);
        $form->method('setAttribute')->willReturnSelf();
        $form->method('setActorData')->willReturnSelf();
        return $form;
    }

    public function testGetRedirectsWhenCpAlreadyExists(): void
    {
        $lpa = $this->createLpa(true);

        $this->actorReuseDetailsService->method('getActorReuseDetails')->willReturn([]);
        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/certificate-provider');

        $response = $this->createHandler()->handle($this->createRequest('GET', $lpa));
        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testGetWithOneReuseOptionShowsUseMyDetailsLink(): void
    {
        $form = $this->createForm();
        $this->formElementManager->method('get')->willReturn($form);

        $this->actorReuseDetailsService->method('getActorReuseDetails')->willReturn([
            ['label' => 'Test User (myself)', 'data' => ['name-first' => 'Test']],
        ]);

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/lpa/certificate-provider/form.twig',
                $this->callback(function (array $params): bool {
                    $this->assertTrue($params['displayReuseSessionUserLink'] ?? false);
                    return true;
                })
            )
            ->willReturn('rendered-html');

        $response = $this->createHandler(renderer: $renderer)->handle($this->createRequest());
        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostWithValidFormSavesCertificateProvider(): void
    {
        $form = $this->createForm();
        $form->method('setData')->willReturnSelf();
        $form->method('isValid')->willReturn(true);
        $form->method('getModelDataFromValidatedForm')->willReturn([
            'name'    => ['title' => 'Mr', 'first' => 'Test', 'last' => 'Provider'],
            'address' => ['address1' => '1 Street', 'postcode' => 'AB1 2CD'],
        ]);

        $this->formElementManager->method('get')->willReturn($form);
        $this->actorReuseDetailsService->method('getActorReuseDetails')->willReturn([]);
        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService->expects($this->once())
            ->method('setCertificateProvider')
            ->willReturn(true);
        $metadata = $this->createMock(Metadata::class);
        $metadata->expects($this->once())
            ->method('removeMetadata');
        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/people-to-notify');

        $response = $this->createHandler(lpaApplicationService: $lpaApplicationService, metadata: $metadata)->handle(
            $this->createRequest('POST', null, ['name-first' => 'Test', 'version' => self::IF_MATCH_VALUE])
        );
        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testPostWithValidFormPopupReturnsJson(): void
    {
        $form = $this->createForm();
        $form->method('setData')->willReturnSelf();
        $form->method('isValid')->willReturn(true);
        $form->method('getModelDataFromValidatedForm')->willReturn([
            'name'    => ['title' => 'Mr', 'first' => 'Test', 'last' => 'Provider'],
            'address' => ['address1' => '1 Street', 'postcode' => 'AB1 2CD'],
        ]);

        $this->formElementManager->method('get')->willReturn($form);
        $this->actorReuseDetailsService->method('getActorReuseDetails')->willReturn([]);
        $this->lpaApplicationService->method('setCertificateProvider')->willReturn(true);
        $this->metadata->method('removeMetadata');

        $request = $this->createRequest('POST', null, ['name-first' => 'Test', 'version' => self::IF_MATCH_VALUE])
            ->withHeader('X-Requested-With', 'XMLHttpRequest');

        $response = $this->createHandler()->handle($request);
        $this->assertInstanceOf(JsonResponse::class, $response);
    }

    public function testPostWithInvalidFormRendersForm(): void
    {
        $form = $this->createForm();
        $form->method('setData')->willReturnSelf();
        $form->method('isValid')->willReturn(false);

        $this->formElementManager->method('get')->willReturn($form);
        $this->actorReuseDetailsService->method('getActorReuseDetails')->willReturn([]);

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer
            ->expects($this->once())
            ->method('render')
            ->willReturn('rendered-html');

        $response = $this->createHandler(renderer: $renderer)->handle(
            $this->createRequest('POST', null, ['name-first' => '', 'version' => self::IF_MATCH_VALUE])
        );
        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostWithApiFailureThrowsException(): void
    {
        $form = $this->createForm();
        $form->method('setData')->willReturnSelf();
        $form->method('isValid')->willReturn(true);
        $form->method('getModelDataFromValidatedForm')->willReturn([
            'name'    => ['title' => 'Mr', 'first' => 'Test', 'last' => 'Provider'],
            'address' => ['address1' => '1 Street', 'postcode' => 'AB1 2CD'],
        ]);

        $this->formElementManager->method('get')->willReturn($form);
        $this->actorReuseDetailsService->method('getActorReuseDetails')->willReturn([]);
        $this->lpaApplicationService->method('setCertificateProvider')->willReturn(false);

        $this->expectException(RuntimeException::class);

        $this->createHandler()->handle(
            $this->createRequest('POST', null, ['name-first' => 'Test', 'version' => self::IF_MATCH_VALUE])
        );
    }

    public function testGetWithReuseDetailsIndexBindsDataToForm(): void
    {
        $form = $this->createForm(true);
        $form->expects($this->once())->method('bind');

        $this->formElementManager->method('get')->willReturn($form);
        $this->actorReuseDetailsService->method('getActorReuseDetails')->willReturn([
            ['label' => 'Test User (myself)', 'data' => ['name-first' => 'Test']],
        ]);
        $this->renderer->method('render')->willReturn('rendered-html');

        $response = $this->createHandler()->handle(
            $this->createRequest('GET', null, [], null, ['reuseDetailsIndex' => '0'])
        );
        $this->assertInstanceOf(HtmlResponse::class, $response);
    }
}
