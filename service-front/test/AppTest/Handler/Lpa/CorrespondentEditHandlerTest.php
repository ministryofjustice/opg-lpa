<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa;

use App\Handler\Lpa\CorrespondentEditHandler;
use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use App\Service\CorrespondenceSetService;
use App\Service\Lpa\ActorReuseDetailsService;
use App\Service\Lpa\Application as LpaApplicationService;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\JsonResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\FormElementManager;
use MakeShared\DataModel\Common\Address;
use MakeShared\DataModel\Common\LongName;
use MakeShared\DataModel\Lpa\Document\Correspondence;
use MakeShared\DataModel\Lpa\Document\Document;
use MakeShared\DataModel\Lpa\Document\Donor;
use MakeShared\DataModel\Lpa\Lpa;
use MakeShared\DataModel\User\User;
use Mezzio\Helper\UrlHelper;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class CorrespondentEditHandlerTest extends TestCase
{
    private const string IF_MATCH_VALUE = '5';

    private TemplateRendererInterface&Stub $renderer;
    private ActorReuseDetailsService&Stub $actorReuseDetailsService;
    private CorrespondenceSetService&Stub $correspondenceSetService;
    /** @var Stub&\App\Form\Lpa\CorrespondentForm */
    private Stub $form;
    private CorrespondentEditHandler $handler;

    protected function setUp(): void
    {
        $this->renderer = $this->createStub(TemplateRendererInterface::class);
        $this->actorReuseDetailsService = $this->createStub(ActorReuseDetailsService::class);
        $this->correspondenceSetService = $this->createStub(CorrespondenceSetService::class);
        $this->form = $this->createStub(\App\Form\Lpa\CorrespondentForm::class);

        $this->handler = $this->buildHandler();
    }

    private function buildHandler(
        ?TemplateRendererInterface $renderer = null,
        ?CorrespondenceSetService $correspondenceSetService = null,
        ?\App\Form\Lpa\CorrespondentForm $form = null
    ): CorrespondentEditHandler {
        $formElementManager = $this->createStub(FormElementManager::class);
        $formElementManager
            ->method('get')
            ->willReturn($form ?? $this->form);

        $urlHelper = $this->createStub(UrlHelper::class);
        $urlHelper
            ->method('generate')
            ->willReturn('/lpa/123/correspondent/edit');

        return new CorrespondentEditHandler(
            $renderer ?? $this->renderer,
            $formElementManager,
            $this->createStub(LpaApplicationService::class),
            $urlHelper,
            $this->actorReuseDetailsService,
            $correspondenceSetService ?? $this->correspondenceSetService,
        );
    }

    private function createUser(): User
    {
        $user = new User();
        $user->name = new \MakeShared\DataModel\Common\Name(['title' => 'Mr', 'first' => 'Test', 'last' => 'User']);

        return $user;
    }

    private function createLpa(
        ?Correspondence $correspondent = null,
        string $whoIsRegistering = Correspondence::WHO_DONOR
    ): Lpa {
        $lpa = new Lpa();
        $lpa->id = 91333263035;
        $lpa->version = 5;
        $lpa->document = new Document();
        $lpa->document->whoIsRegistering = $whoIsRegistering;

        $donor = new Donor();
        $donor->name = new LongName(['title' => 'Mr', 'first' => 'John', 'last' => 'Doe']);
        $donor->address = new Address(['address1' => '1 Test Road', 'postcode' => 'AB1 2CD']);
        $lpa->document->donor = $donor;

        $lpa->document->correspondent = $correspondent;
        $lpa->document->primaryAttorneys = [];
        $lpa->document->replacementAttorneys = [];
        $lpa->document->peopleToNotify = [];

        return $lpa;
    }

    private function createCorrespondence(): Correspondence
    {
        $correspondence = new Correspondence();
        $correspondence->who = Correspondence::WHO_OTHER;
        $correspondence->name = new LongName(['title' => 'Mrs', 'first' => 'Jane', 'last' => 'Smith']);
        $correspondence->address = new Address(['address1' => '2 Test Road', 'postcode' => 'EF3 4GH']);
        $correspondence->contactByPost = true;
        $correspondence->contactInWelsh = false;

        return $correspondence;
    }

    private function createRequest(
        string $method = 'GET',
        array $postData = [],
        ?Lpa $lpa = null,
        array $queryParams = []
    ): ServerRequest {
        $lpa = $lpa ?? $this->createLpa($this->createCorrespondence());

        $flowChecker = $this->createStub(FormFlowChecker::class);
        $flowChecker->method('nextRoute')->willReturn('lpa/date-check');
        $flowChecker->method('getRouteOptions')->willReturn([]);

        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::USER_DETAILS, $this->createUser())
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $flowChecker)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/correspondent/edit')
            ->withQueryParams($queryParams);

        if ($method === 'POST') {
            $request = $request->withParsedBody($postData);
        }

        return $request;
    }

    public function testGetWithMultipleReuseDetailsRedirectsToReuseScreen(): void
    {
        $this->actorReuseDetailsService
            ->method('getCorrespondentReuseDetails')
            ->willReturn([
                ['label' => 'Actor 1', 'data' => []],
                ['label' => 'Actor 2', 'data' => []],
            ]);

        $response = $this->handler->handle($this->createRequest());

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testGetWithSingleReuseDetailRendersForm(): void
    {
        $this->actorReuseDetailsService
            ->method('getCorrespondentReuseDetails')
            ->willReturn([
                ['label' => 'Actor 1', 'data' => []],
            ]);

        $this->renderer->method('render')->willReturn('<html></html>');

        $response = $this->handler->handle($this->createRequest());

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testGetEditingExistingCorrespondentRendersFormWithBoundData(): void
    {
        $lpa = $this->createLpa($this->createCorrespondence());

        $form = $this->createMock(\App\Form\Lpa\CorrespondentForm::class);
        $form
            ->expects($this->once())
            ->method('bind');

        $this->actorReuseDetailsService
            ->method('getCorrespondentReuseDetails')
            ->willReturn([]);

        $this->renderer->method('render')->willReturn('<html></html>');

        $response = $this->buildHandler(form: $form)->handle(
            $this->createRequest('GET', [], $lpa, ['reuse-details' => 'existing-correspondent'])
        );

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testGetReturningFromReuseDetailsWithEditableDataRendersForm(): void
    {
        $this->actorReuseDetailsService
            ->method('getCorrespondentReuseDetails')
            ->willReturn([
                0 => ['label' => 'Other Person', 'data' => ['who' => 'other', 'name-first' => 'Jane']],
            ]);

        $this->form->method('isEditable')->willReturn(true);

        $this->renderer->method('render')->willReturn('<html></html>');

        $response = $this->handler->handle(
            $this->createRequest('GET', [], null, ['reuseDetailsIndex' => '0', 'callingUrl' => '/lpa/123/correspondent/edit'])
        );

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostValidFormSavesAndRedirects(): void
    {
        $redirect = new RedirectResponse('');

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getModelDataFromValidatedForm')->willReturn([
            'who' => 'other',
            'name' => ['title' => 'Mrs', 'first' => 'Jane', 'last' => 'Smith'],
            'address' => ['address1' => '2 Test Road'],
        ]);

        $correspondenceSetService = $this->createMock(CorrespondenceSetService::class);
        $correspondenceSetService
            ->expects($this->once())
            ->method('setCorrespondent')
            ->willReturn($redirect);

        $response = $this->buildHandler(correspondenceSetService: $correspondenceSetService)->handle($this->createRequest('POST', [
            'who' => 'other',
            'name-title' => 'Mrs',
            'name-first' => 'Jane',
            'name-last' => 'Smith',
            'version' => self::IF_MATCH_VALUE,
        ]));

        $this->assertEquals($redirect, $response);
    }

    public function testPostInvalidFormRendersFormAgain(): void
    {
        $this->form->method('isValid')->willReturn(false);

        $this->actorReuseDetailsService
            ->method('getCorrespondentReuseDetails')
            ->willReturn([]);

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer
            ->expects($this->once())
            ->method('render')
            ->willReturn('<html></html>');

        $response = $this->buildHandler($renderer)->handle(
            $this->createRequest('POST', ['name-first' => '', 'version' => self::IF_MATCH_VALUE])
        );

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostPopupReturnsJsonOnSuccess(): void
    {
        $json = new JsonResponse([]);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getModelDataFromValidatedForm')->willReturn([
            'who' => 'other',
            'name' => ['title' => 'Mrs', 'first' => 'Jane', 'last' => 'Smith'],
        ]);

        $this->correspondenceSetService
            ->method('setCorrespondent')
            ->willReturn($json);

        $lpa = $this->createLpa($this->createCorrespondence());

        $flowChecker = $this->createStub(FormFlowChecker::class);
        $flowChecker->method('nextRoute')->willReturn('lpa/date-check');
        $flowChecker->method('getRouteOptions')->willReturn([]);

        $request = (new ServerRequest())
            ->withMethod('POST')
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::USER_DETAILS, $this->createUser())
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $flowChecker)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/correspondent/edit')
            ->withParsedBody(['name-first' => 'Jane', 'version' => self::IF_MATCH_VALUE]);

        $response = $this->handler->handle($request);

        $this->assertEquals($json, $response);
    }
}
