<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa\PeopleToNotify;

use App\Form\Lpa\AbstractActorForm;
use App\Handler\Lpa\PeopleToNotify\PeopleToNotifyAddHandler;
use App\Middleware\CsrfValidationMiddleware;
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
use MakeShared\DataModel\Common\Address;
use MakeShared\DataModel\Common\Name;
use MakeShared\DataModel\Lpa\Document\Document;
use MakeShared\DataModel\Lpa\Document\NotifiedPerson;
use MakeShared\DataModel\Lpa\Lpa;
use MakeShared\DataModel\User\User;
use Mezzio\Helper\UrlHelper;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PeopleToNotifyAddHandlerTest extends TestCase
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
    ): PeopleToNotifyAddHandler {
        return new PeopleToNotifyAddHandler(
            $renderer ?? $this->renderer,
            $formElementManager ?? $this->formElementManager,
            $lpaApplicationService ?? $this->lpaApplicationService,
            $urlHelper ?? $this->urlHelper,
            $metadata ?? $this->metadata,
            $actorReuseDetailsService ?? $this->actorReuseDetailsService,
        );
    }

    private function createLpa(int $numPeople = 0): Lpa
    {
        $lpa                                 = new Lpa();
        $lpa->id                             = 91333263035;
        $lpa->document                       = new Document();
        $lpa->document->primaryAttorneys     = [];
        $lpa->document->replacementAttorneys = [];
        $lpa->document->peopleToNotify       = [];
        $lpa->metadata                       = [];

        for ($i = 0; $i < $numPeople; $i++) {
            $np                              = new NotifiedPerson();
            $np->id                          = $i + 1;
            $np->name                        = new Name(['title' => 'Mr', 'first' => 'Person' . $i, 'last' => 'Notify']);
            $np->address                     = new Address(['address1' => $i . ' Road', 'postcode' => 'AB1 2CD']);
            $lpa->document->peopleToNotify[] = $np;
        }

        return $lpa;
    }

    private function createUser(): User
    {
        $user     = new User();
        $user->id = 'user-id-123';
        return $user;
    }

    private function createRequest(
        string $method,
        Lpa $lpa,
        array $postData = [],
        array $queryParams = [],
        array $headers = []
    ): ServerRequest {
        $flowChecker = $this->createStub(FormFlowChecker::class);
        $flowChecker->method('nextRoute')->willReturn('lpa/people-to-notify');
        $flowChecker->method('getRouteOptions')->willReturn([]);

        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $flowChecker)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/people-to-notify/add')
            ->withAttribute(RequestAttribute::USER_DETAILS, $this->createUser())
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token')
            ->withQueryParams($queryParams);

        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        if ($method === 'POST') {
            $request = $request->withParsedBody($postData);
        }

        return $request;
    }

    public function testGetRedirectsWhenFivePeopleAlreadyExist(): void
    {
        $lpa = $this->createLpa(5);

        $this->actorReuseDetailsService->method('getActorReuseDetails')->willReturn([]);
        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/people-to-notify');

        $response = $this->createHandler()->handle($this->createRequest('GET', $lpa));

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testGetRedirectsToReuseDetailsWhenMultipleOptions(): void
    {
        $lpa = $this->createLpa(0);

        $this->actorReuseDetailsService->method('getActorReuseDetails')->willReturn([
            ['label' => 'Person 1', 'data' => []],
            ['label' => 'Person 2', 'data' => []],
        ]);
        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/reuse-details');

        $response = $this->createHandler()->handle($this->createRequest('GET', $lpa));

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testGetShowsFormWithSingleReuseOption(): void
    {
        $lpa = $this->createLpa(0);

        $this->actorReuseDetailsService->method('getActorReuseDetails')->willReturn([
            ['label' => 'Person 1', 'data' => []],
        ]);

        $form = $this->createStub(AbstractActorForm::class);
        $this->formElementManager->method('get')->willReturn($form);
        $this->urlHelper->method('generate')->willReturn('/some-url');
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->once())->method('render')->willReturn('<html>form</html>');

        $response = $this->createHandler(renderer: $renderer)->handle($this->createRequest('GET', $lpa));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testGetWithReuseDetailsIndexBindsForm(): void
    {
        $lpa = $this->createLpa(0);

        $reuseData = [
            '-1' => ['label' => 'Person 1', 'data' => ['name-first' => 'Test']],
        ];
        $this->actorReuseDetailsService->method('getActorReuseDetails')->willReturn($reuseData);

        $form = $this->createMock(AbstractActorForm::class);
        $form->expects($this->once())->method('bind')->with(['name-first' => 'Test']);
        $this->formElementManager->method('get')->willReturn($form);
        $this->urlHelper->method('generate')->willReturn('/some-url');
        $this->renderer->method('render')->willReturn('<html>form</html>');

        $response = $this->createHandler()->handle(
            $this->createRequest('GET', $lpa, [], ['reuseDetailsIndex' => '-1'])
        );

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostValidAddsPersonAndRedirects(): void
    {
        $lpa = $this->createLpa(0);

        $this->actorReuseDetailsService->method('getActorReuseDetails')->willReturn([]);

        $form = $this->createStub(AbstractActorForm::class);
        $form->method('isValid')->willReturn(true);
        $form->method('getModelDataFromValidatedForm')->willReturn([
            'name'    => ['title' => 'Mr', 'first' => 'New', 'last' => 'Person'],
            'address' => ['address1' => '1 Road', 'postcode' => 'AB1 2CD'],
        ]);
        $this->formElementManager->method('get')->willReturn($form);

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService->expects($this->once())
            ->method('addNotifiedPerson')
            ->willReturn(true);

        $metadata = $this->createMock(Metadata::class);
        $metadata->expects($this->once())->method('setPeopleToNotifyConfirmed');
        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/people-to-notify');

        $response = $this->createHandler(lpaApplicationService: $lpaApplicationService, metadata: $metadata)->handle(
            $this->createRequest('POST', $lpa, ['name-first' => 'New', 'version' => self::IF_MATCH_VALUE])
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testPostValidReturnsJsonWhenPopup(): void
    {
        $lpa = $this->createLpa(0);

        $this->actorReuseDetailsService->method('getActorReuseDetails')->willReturn([]);

        $form = $this->createStub(AbstractActorForm::class);
        $form->method('isValid')->willReturn(true);
        $form->method('getModelDataFromValidatedForm')->willReturn([
            'name'    => ['title' => 'Mr', 'first' => 'New', 'last' => 'Person'],
            'address' => ['address1' => '1 Road', 'postcode' => 'AB1 2CD'],
        ]);
        $this->formElementManager->method('get')->willReturn($form);

        $this->lpaApplicationService->method('addNotifiedPerson')->willReturn(true);
        $this->urlHelper->method('generate')->willReturn('/some-url');

        $response = $this->createHandler()->handle(
            $this->createRequest('POST', $lpa, ['name-first' => 'New', 'version' => self::IF_MATCH_VALUE], [], ['X-Requested-With' => 'XMLHttpRequest'])
        );

        $this->assertInstanceOf(JsonResponse::class, $response);
    }

    public function testPostThrowsOnApiFailure(): void
    {
        $lpa = $this->createLpa(0);

        $this->actorReuseDetailsService->method('getActorReuseDetails')->willReturn([]);

        $form = $this->createStub(AbstractActorForm::class);
        $form->method('isValid')->willReturn(true);
        $form->method('getModelDataFromValidatedForm')->willReturn([
            'name'    => ['title' => 'Mr', 'first' => 'New', 'last' => 'Person'],
            'address' => ['address1' => '1 Road', 'postcode' => 'AB1 2CD'],
        ]);
        $this->formElementManager->method('get')->willReturn($form);

        $this->lpaApplicationService->method('addNotifiedPerson')->willReturn(false);

        $this->expectException(RuntimeException::class);

        $this->createHandler()->handle($this->createRequest('POST', $lpa, ['name-first' => 'New', 'version' => self::IF_MATCH_VALUE]));
    }

    public function testPostInvalidRendersForm(): void
    {
        $lpa = $this->createLpa(0);

        $this->actorReuseDetailsService->method('getActorReuseDetails')->willReturn([]);

        $form = $this->createStub(AbstractActorForm::class);
        $form->method('isValid')->willReturn(false);
        $this->formElementManager->method('get')->willReturn($form);
        $this->urlHelper->method('generate')->willReturn('/some-url');
        $this->renderer->method('render')->willReturn('<html>form</html>');

        $response = $this->createHandler()->handle($this->createRequest('POST', $lpa, ['version' => self::IF_MATCH_VALUE]));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostDoesNotSetMetadataWhenAlreadySet(): void
    {
        $lpa           = $this->createLpa(0);
        $lpa->metadata = [Lpa::PEOPLE_TO_NOTIFY_CONFIRMED => true];

        $this->actorReuseDetailsService->method('getActorReuseDetails')->willReturn([]);

        $form = $this->createStub(AbstractActorForm::class);
        $form->method('isValid')->willReturn(true);
        $form->method('getModelDataFromValidatedForm')->willReturn([
            'name'    => ['title' => 'Mr', 'first' => 'New', 'last' => 'Person'],
            'address' => ['address1' => '1 Road', 'postcode' => 'AB1 2CD'],
        ]);
        $this->formElementManager->method('get')->willReturn($form);

        $this->lpaApplicationService->method('addNotifiedPerson')->willReturn(true);
        $metadata = $this->createMock(Metadata::class);
        $metadata->expects($this->never())->method('setPeopleToNotifyConfirmed');
        $this->urlHelper->method('generate')->willReturn('/some-url');

        $this->createHandler(metadata: $metadata)->handle($this->createRequest('POST', $lpa, ['name-first' => 'New', 'version' => self::IF_MATCH_VALUE]));
    }
}
