<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa\CertificateProvider;

use App\Form\Lpa\AbstractActorForm;
use App\Handler\Lpa\CertificateProvider\CertificateProviderEditHandler;
use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use App\Service\Lpa\Application as LpaApplicationService;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\JsonResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\FormElementManager;
use MakeShared\DataModel\Common\Address;
use MakeShared\DataModel\Common\Name;
use MakeShared\DataModel\Lpa\Document\CertificateProvider;
use MakeShared\DataModel\Lpa\Document\Document;
use MakeShared\DataModel\Lpa\Lpa;
use Mezzio\Helper\UrlHelper;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CertificateProviderEditHandlerTest extends TestCase
{
    private const string IF_MATCH_VALUE = '5';

    private TemplateRendererInterface&Stub $renderer;
    private FormElementManager&Stub $formElementManager;
    private LpaApplicationService&Stub $lpaApplicationService;
    private UrlHelper&Stub $urlHelper;
    private CertificateProviderEditHandler $handler;

    protected function setUp(): void
    {
        $this->renderer              = $this->createStub(TemplateRendererInterface::class);
        $this->formElementManager    = $this->createStub(FormElementManager::class);
        $this->lpaApplicationService = $this->createStub(LpaApplicationService::class);
        $this->urlHelper             = $this->createStub(UrlHelper::class);

        $this->handler = $this->buildHandler();
    }

    private function buildHandler(): CertificateProviderEditHandler
    {
        return new CertificateProviderEditHandler(
            $this->renderer,
            $this->formElementManager,
            $this->lpaApplicationService,
            $this->urlHelper,
        );
    }

    private function createLpa(): Lpa
    {
        $lpa                                 = new Lpa();
        $lpa->id                             = 91333263035;
        $lpa->document                       = new Document();
        $lpa->document->primaryAttorneys     = [];
        $lpa->document->replacementAttorneys = [];
        $lpa->document->peopleToNotify       = [];

        $cp                                 = new CertificateProvider();
        $cp->name                           = new Name(['title' => 'Mrs', 'first' => 'Existing', 'last' => 'CP']);
        $cp->address                        = new Address(['address1' => '1 Road', 'postcode' => 'AB1 2CD']);
        $lpa->document->certificateProvider = $cp;

        return $lpa;
    }

    private function createRequest(
        string $method = 'GET',
        ?Lpa $lpa = null,
        array $postData = [],
    ): ServerRequest {
        $lpa = $lpa ?? $this->createLpa();

        $flowChecker = $this->createStub(FormFlowChecker::class);
        $flowChecker->method('nextRoute')->willReturn('lpa/people-to-notify');
        $flowChecker->method('getRouteOptions')->willReturn([]);

        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $flowChecker)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/certificate-provider/edit');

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

    public function testGetBindsExistingCertificateProviderToForm(): void
    {
        $renderer = $this->mockProperty('renderer', TemplateRendererInterface::class);
        $form     = $this->createForm(true);
        $form->expects($this->once())->method('bind');

        $this->formElementManager->method('get')->willReturn($form);

        $renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/lpa/certificate-provider/form.twig',
                $this->callback(function (array $params): bool {
                    $this->assertArrayHasKey('form', $params);
                    $this->assertArrayHasKey('isPopup', $params);
                    $this->assertArrayHasKey('cancelUrl', $params);
                    return true;
                })
            )
            ->willReturn('rendered-html');

        $response = $this->handler->handle($this->createRequest());
        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostWithValidFormUpdatesCertificateProvider(): void
    {
        $lpaApplicationService = $this->mockProperty('lpaApplicationService', LpaApplicationService::class);
        $form                  = $this->createForm();
        $form->method('setData')->willReturnSelf();
        $form->method('isValid')->willReturn(true);
        $form->method('getModelDataFromValidatedForm')->willReturn([
            'name'    => ['title' => 'Mrs', 'first' => 'Updated', 'last' => 'CP'],
            'address' => ['address1' => '2 Road', 'postcode' => 'EF3 4GH'],
        ]);

        $this->formElementManager->method('get')->willReturn($form);
        $lpaApplicationService->expects($this->once())
            ->method('setCertificateProvider')
            ->willReturn(true);
        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/people-to-notify');

        $response = $this->handler->handle(
            $this->createRequest('POST', null, ['name-first' => 'Updated', 'version' => self::IF_MATCH_VALUE])
        );
        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testPostWithValidFormPopupReturnsJson(): void
    {
        $form = $this->createForm();
        $form->method('setData')->willReturnSelf();
        $form->method('isValid')->willReturn(true);
        $form->method('getModelDataFromValidatedForm')->willReturn([
            'name'    => ['title' => 'Mrs', 'first' => 'Updated', 'last' => 'CP'],
            'address' => ['address1' => '2 Road', 'postcode' => 'EF3 4GH'],
        ]);

        $this->formElementManager->method('get')->willReturn($form);
        $this->lpaApplicationService->method('setCertificateProvider')->willReturn(true);

        $request = $this->createRequest('POST', null, ['name-first' => 'Updated', 'version' => self::IF_MATCH_VALUE])
            ->withHeader('X-Requested-With', 'XMLHttpRequest');

        $response = $this->handler->handle($request);
        $this->assertInstanceOf(JsonResponse::class, $response);
    }

    public function testPostWithInvalidFormRendersPage(): void
    {
        $form = $this->createForm();
        $form->method('setData')->willReturnSelf();
        $form->method('isValid')->willReturn(false);

        $this->formElementManager->method('get')->willReturn($form);
        $this->renderer->method('render')->willReturn('rendered-html');

        $response = $this->handler->handle(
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
            'name'    => ['title' => 'Mrs', 'first' => 'Updated', 'last' => 'CP'],
            'address' => ['address1' => '2 Road', 'postcode' => 'EF3 4GH'],
        ]);

        $this->formElementManager->method('get')->willReturn($form);
        $this->lpaApplicationService->method('setCertificateProvider')->willReturn(false);

        $this->expectException(RuntimeException::class);

        $this->handler->handle(
            $this->createRequest('POST', null, ['name-first' => 'Updated', 'version' => self::IF_MATCH_VALUE])
        );
    }
}
