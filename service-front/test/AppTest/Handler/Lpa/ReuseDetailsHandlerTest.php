<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa;

use App\Form\Lpa\CorrespondentForm;
use App\Handler\Lpa\ReuseDetailsHandler;
use App\Middleware\CsrfValidationMiddleware;
use App\Form\Lpa\ReuseDetailsForm;
use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use App\Service\CorrespondenceSetService;
use App\Service\Lpa\ActorReuseDetailsService;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Diactoros\Uri;
use Laminas\Form\FormElementManager;
use MakeShared\DataModel\Lpa\Document\Document;
use MakeShared\DataModel\Lpa\Lpa;
use MakeShared\DataModel\User\User;
use Mezzio\Helper\UrlHelper;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class ReuseDetailsHandlerTest extends TestCase
{
    private TemplateRendererInterface $renderer;
    private ActorReuseDetailsService $actorReuseDetailsService;
    private ReuseDetailsForm $form;
    private CorrespondentForm $correspondentForm;
    private CorrespondenceSetService $correspondenceSetService;
    private LoggerInterface $logger;
    private FormElementManager $formElementManager;
    private UrlHelper $urlHelper;
    private ReuseDetailsHandler $handler;

    private array $reuseDetails = [
        0 => ['label' => 'Alice Smith (myself)', 'data' => ['name-first' => 'Alice', 'name-last' => 'Smith']],
        1 => ['label' => 'Bob Jones (was the donor)', 'data' => ['name-first' => 'Bob', 'name-last' => 'Jones']],
    ];

    protected function setUp(): void
    {
        $this->renderer = $this->createStub(TemplateRendererInterface::class);
        $this->formElementManager = $this->createStub(FormElementManager::class);
        $this->urlHelper = $this->createStub(UrlHelper::class);
        $this->actorReuseDetailsService = $this->createStub(ActorReuseDetailsService::class);
        $this->form = $this->createStub(ReuseDetailsForm::class);
        $this->correspondentForm = $this->createStub(CorrespondentForm::class);
        $this->correspondenceSetService = $this->createStub(CorrespondenceSetService::class);
        $this->logger = $this->createStub(LoggerInterface::class);

        $formCalls = 0;
        $this->formElementManager->method('get')
            ->willReturnCallback(function () use (&$formCalls) {
                return $formCalls++ === 0 ? $this->form : $this->correspondentForm;
            });
        $this->urlHelper->method('generate')->willReturn('/lpa/123/reuse-details');

        $this->handler = $this->buildHandler();
    }

    private function buildHandler(): ReuseDetailsHandler
    {
        return new ReuseDetailsHandler(
            $this->renderer,
            $this->formElementManager,
            $this->urlHelper,
            $this->actorReuseDetailsService,
            $this->correspondenceSetService,
            $this->logger,
        );
    }

    private function mockRenderer(): MockObject&TemplateRendererInterface
    {
        $mock = $this->createMock(TemplateRendererInterface::class);
        $this->renderer = $mock;
        $this->handler = $this->buildHandler();

        return $mock;
    }

    private function mockActorReuseDetailsService(): MockObject&ActorReuseDetailsService
    {
        $mock = $this->createMock(ActorReuseDetailsService::class);
        $this->actorReuseDetailsService = $mock;
        $this->handler = $this->buildHandler();

        return $mock;
    }

    private function mockLogger(): MockObject&LoggerInterface
    {
        $mock = $this->createMock(LoggerInterface::class);
        $this->logger = $mock;
        $this->handler = $this->buildHandler();

        return $mock;
    }

    private function createLpa(): Lpa
    {
        $lpa = new Lpa();
        $lpa->id = 123;
        $lpa->version = 5;
        $lpa->document = new Document();
        return $lpa;
    }

    private function createRequest(
        string $method = 'GET',
        array $queryParams = [],
        array $postData = [],
    ): ServerRequest {
        $lpa = $this->createLpa();

        $flowChecker = $this->createStub(FormFlowChecker::class);
        $flowChecker->method('nextRoute')->willReturn('lpa/date-check');
        $flowChecker->method('getRouteOptions')->willReturn([]);

        $request = (new ServerRequest())
            ->withMethod($method)
            ->withUri(new Uri('/lpa/123/reuse-details'))
            ->withQueryParams($queryParams)
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::USER_DETAILS, $this->createStub(User::class))
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $flowChecker)
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token');

        if ($method === 'POST') {
            $request = $request->withParsedBody($postData);
        }

        return $request;
    }

    private function defaultQueryParams(): array
    {
        return [
            'calling-url'    => '/lpa/123/donor/add',
            'include-trusts' => '0',
            'actor-name'     => 'Donor',
        ];
    }

    public function testGetThrowsExceptionWhenRequiredParamsMissing(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Required data missing when attempting to load the reuse details screen');

        $this->handler->handle($this->createRequest('GET', []));
    }

    public function testGetRendersFormForNonCorrespondent(): void
    {
        $actorReuseDetailsService = $this->mockActorReuseDetailsService();

        $actorReuseDetailsService
            ->expects($this->once())
            ->method('getActorReuseDetails')
            ->willReturn($this->reuseDetails);

        $actorReuseDetailsService
            ->expects($this->never())
            ->method('getCorrespondentReuseDetails');

        $this->mockRenderer()->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/lpa/reuse-details/index.twig',
                $this->callback(function (array $vars): bool {
                    $this->assertArrayHasKey('form', $vars);
                    $this->assertNotNull($vars['form']);
                    $this->assertSame('Donor', $vars['actorName']);
                    $this->assertSame('/lpa/123/donor', $vars['cancelUrl']);
                    return true;
                })
            )
            ->willReturn('<html>form</html>');

        $response = $this->handler->handle($this->createRequest('GET', $this->defaultQueryParams()));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testGetRendersFormForCorrespondent(): void
    {
        $actorReuseDetailsService = $this->mockActorReuseDetailsService();

        $actorReuseDetailsService
            ->expects($this->once())
            ->method('getCorrespondentReuseDetails')
            ->willReturn($this->reuseDetails);

        $actorReuseDetailsService
            ->expects($this->never())
            ->method('getActorReuseDetails');

        $this->renderer->method('render')->willReturn('<html>form</html>');

        $queryParams = [
            'calling-url'    => '/lpa/123/correspondent/edit',
            'include-trusts' => '0',
            'actor-name'     => 'Correspondent',
        ];

        $response = $this->handler->handle($this->createRequest('GET', $queryParams));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testGetSetsPopupFlagWhenXhrRequest(): void
    {
        $this->actorReuseDetailsService->method('getActorReuseDetails')->willReturn($this->reuseDetails);

        $this->mockRenderer()->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/lpa/reuse-details/index.twig',
                $this->callback(function (array $vars): bool {
                    $this->assertArrayHasKey('isPopup', $vars);
                    $this->assertNotNull($vars['isPopup']);
                    $this->assertTrue($vars['isPopup']);
                    return true;
                })
            )
            ->willReturn('<html>popup</html>');

        $lpa = $this->createLpa();
        $user = $this->createStub(User::class);

        $request = (new ServerRequest())
            ->withMethod('GET')
            ->withUri(new Uri('/lpa/123/reuse-details'))
            ->withQueryParams($this->defaultQueryParams())
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::USER_DETAILS, $user)
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token');

        $response = $this->handler->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostWithInvalidFormRendersForm(): void
    {
        $this->actorReuseDetailsService->method('getActorReuseDetails')->willReturn($this->reuseDetails);
        $this->form->method('isValid')->willReturn(false);
        $this->renderer->method('render')->willReturn('<html>form with errors</html>');

        $response = $this->handler->handle(
            $this->createRequest('POST', $this->defaultQueryParams(), ['reuse-details' => ''])
        );

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostWithValidFormRedirectsWithReuseDetailsIndex(): void
    {
        $this->actorReuseDetailsService->method('getActorReuseDetails')->willReturn($this->reuseDetails);
        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn(['reuse-details' => '1']);

        $response = $this->handler->handle(
            $this->createRequest('POST', $this->defaultQueryParams(), ['reuse-details' => '1'])
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $location = $response->getHeaderLine('Location');
        $this->assertStringContainsString('/lpa/123/donor/add', $location);
        $this->assertStringContainsString('reuseDetailsIndex=1', $location);
        $this->assertStringContainsString('callingUrl=', $location);
    }

    #[DataProvider('offSiteCallingUrlDataProvider')]
    public function testOffSiteCallingUrlIsRejected(string $callingUrl): void
    {
        $this->mockLogger()->expects($this->once())
            ->method('warning')
            ->with('lpa.reuse_details.calling_url_rejected', $this->anything());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('calling-url must be a path on this service');

        $this->handler->handle($this->createRequest('GET', [
            'calling-url'    => $callingUrl,
            'include-trusts' => '0',
            'actor-name'     => 'Donor',
        ]));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function offSiteCallingUrlDataProvider(): array
    {
        return [
            'absolute https'      => ['https://evil.example'],
            'absolute http'       => ['http://evil.example/x'],
            'protocol relative'   => ['//evil.example'],
            'javascript scheme'   => ['javascript:alert(1)'],
            'relative path'       => ['lpa/123/donor/add'],
        ];
    }

    public function testPostWithTrustSelectionAppendsTrustToUrl(): void
    {
        $this->actorReuseDetailsService->method('getActorReuseDetails')->willReturn($this->reuseDetails);
        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn(['reuse-details' => 't']);

        $queryParams = [
            'calling-url'    => '/lpa/123/primary-attorney/add',
            'include-trusts' => '1',
            'actor-name'     => 'Attorney',
        ];

        $response = $this->handler->handle(
            $this->createRequest('POST', $queryParams, ['reuse-details' => 't'])
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $location = $response->getHeaderLine('Location');
        $this->assertStringContainsString('/lpa/123/primary-attorney/add-trust', $location);
        $this->assertStringContainsString('reuseDetailsIndex=t', $location);
    }

    public function testCorrespondentReturningFromReuseDetailsWithNonEditableDataProcessesDirectly(): void
    {
        $redirect = new RedirectResponse('');

        $this->actorReuseDetailsService
            ->method('getCorrespondentReuseDetails')
            ->willReturn([
                0 => ['label' => 'John Doe (donor)', 'data' => ['who' => 'donor', 'name-first' => 'John']],
            ]);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn(['reuse-details' => '0']);

        $this->correspondentForm->method('isEditable')->willReturn(false);
        $this->correspondentForm->method('isValid')->willReturn(true);
        $this->correspondentForm
            ->method('getModelDataFromValidatedForm')
            ->willReturn([
                'who' => 'donor',
                'name' => ['title' => 'Mr', 'first' => 'John', 'last' => 'Doe'],
            ]);

        $this->correspondenceSetService->method('setCorrespondent')->willReturn($redirect);

        $queryParams = [
            'calling-url'    => '/lpa/123/correspondent',
            'include-trusts' => '0',
            'actor-name'     => 'Correspondent',
        ];

        $response = $this->handler->handle(
            $this->createRequest('POST', $queryParams, ['reuse-details' => '0', 'version' => '5'])
        );

        $this->assertEquals($redirect, $response);
    }
}
