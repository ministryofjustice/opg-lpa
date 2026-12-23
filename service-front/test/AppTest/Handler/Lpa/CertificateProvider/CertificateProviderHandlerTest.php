<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa\CertificateProvider;

use App\Handler\Lpa\CertificateProvider\CertificateProviderHandler;
use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use App\Service\Lpa\Application as LpaApplicationService;
use App\Service\Lpa\Metadata;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\FormElementManager;
use Laminas\Form\FormInterface;
use MakeShared\DataModel\Lpa\Document\CertificateProvider;
use MakeShared\DataModel\Lpa\Document\Document;
use MakeShared\DataModel\Lpa\Lpa;
use Mezzio\Helper\UrlHelper;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class CertificateProviderHandlerTest extends TestCase
{
    private const string IF_MATCH_VALUE = '5';

    private TemplateRendererInterface&Stub $renderer;
    private FormElementManager&Stub $formElementManager;
    private UrlHelper&Stub $urlHelper;
    private Metadata&Stub $metadata;
    private CertificateProviderHandler $handler;

    protected function setUp(): void
    {
        $this->renderer = $this->createStub(TemplateRendererInterface::class);
        $this->formElementManager = $this->createStub(FormElementManager::class);
        $this->urlHelper = $this->createStub(UrlHelper::class);
        $this->metadata = $this->createStub(Metadata::class);

        $this->handler = $this->buildHandler();
    }

    private function buildHandler(
        ?TemplateRendererInterface $renderer = null,
        ?Metadata $metadata = null
    ): CertificateProviderHandler {
        return new CertificateProviderHandler(
            $renderer ?? $this->renderer,
            $this->formElementManager,
            $this->createStub(LpaApplicationService::class),
            $this->urlHelper,
            $metadata ?? $this->metadata,
        );
    }

    private function createLpa(bool $withCp = false): Lpa
    {
        $lpa = new Lpa();
        $lpa->id = 91333263035;
        $lpa->document = new Document();
        $lpa->document->primaryAttorneys = [];
        $lpa->document->replacementAttorneys = [];
        $lpa->document->peopleToNotify = [];

        if ($withCp) {
            $lpa->document->certificateProvider = new CertificateProvider();
        }

        return $lpa;
    }

    private function createRequest(string $method = 'GET', ?Lpa $lpa = null, array $postData = []): ServerRequest
    {
        $lpa = $lpa ?? $this->createLpa();
        $flowChecker = $this->createStub(FormFlowChecker::class);
        $flowChecker->method('nextRoute')->willReturn('lpa/people-to-notify');
        $flowChecker->method('getRouteOptions')->willReturn([]);

        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $flowChecker)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/certificate-provider');

        if ($method === 'POST') {
            $request = $request->withParsedBody($postData);
        }

        return $request;
    }

    public function testGetRendersIndexPage(): void
    {
        $form = $this->createStub(FormInterface::class);
        $this->formElementManager->method('get')->willReturn($form);
        $form->method('setAttribute')->willReturnSelf();

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/lpa/certificate-provider/index.twig',
                $this->callback(function (array $params): bool {
                    $this->assertArrayHasKey('form', $params);
                    $this->assertArrayHasKey('nextRoute', $params);
                    $this->assertEquals('lpa/people-to-notify', $params['nextRoute']);
                    return true;
                })
            )
            ->willReturn('rendered-html');

        $response = $this->buildHandler($renderer)->handle($this->createRequest());
        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());
    }

    public function testPostWithValidFormSkipsCertificateProvider(): void
    {
        $form = $this->createStub(FormInterface::class);
        $this->formElementManager->method('get')->willReturn($form);
        $form->method('setAttribute')->willReturnSelf();
        $form->method('setData')->willReturnSelf();
        $form->method('isValid')->willReturn(true);

        $metadata = $this->createMock(Metadata::class);
        $metadata
            ->expects($this->once())
            ->method('setCertificateProviderSkipped');

        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/people-to-notify');

        $response = $this->buildHandler(null, $metadata)->handle(
            $this->createRequest('POST', null, ['submit' => 'skip', 'version' => self::IF_MATCH_VALUE])
        );
        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testPostWithInvalidFormRendersPage(): void
    {
        $form = $this->createStub(FormInterface::class);
        $this->formElementManager->method('get')->willReturn($form);
        $form->method('setAttribute')->willReturnSelf();
        $form->method('setData')->willReturnSelf();
        $form->method('isValid')->willReturn(false);

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer
            ->expects($this->once())
            ->method('render')
            ->willReturn('rendered-html');

        $response = $this->buildHandler($renderer)->handle(
            $this->createRequest('POST', null, ['submit' => 'skip', 'version' => self::IF_MATCH_VALUE])
        );
        $this->assertInstanceOf(HtmlResponse::class, $response);
    }
}
