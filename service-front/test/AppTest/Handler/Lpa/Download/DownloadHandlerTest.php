<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa\Download;

use App\Handler\Lpa\Download\DownloadHandler;
use App\Middleware\RequestAttribute;
use App\Middleware\StubMiddleware;
use App\Model\FormFlowChecker;
use App\Service\Lpa\Application as LpaApplicationService;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use MakeShared\DataModel\Lpa\Document\NotifiedPerson;
use MakeShared\DataModel\Lpa\Lpa;
use MakeSharedTest\DataModel\FixturesData;
use Mezzio\Helper\UrlHelper;
use Mezzio\Router\Route;
use Mezzio\Router\RouteResult;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

use function str_contains;

final class DownloadHandlerTest extends TestCase
{
    private TemplateRendererInterface&Stub $renderer;
    private LpaApplicationService&Stub $lpaApplicationService;
    private UrlHelper&Stub $urlHelper;
    private LoggerInterface&Stub $logger;

    protected function setUp(): void
    {
        $this->renderer              = $this->createStub(TemplateRendererInterface::class);
        $this->lpaApplicationService = $this->createStub(LpaApplicationService::class);
        $this->urlHelper             = $this->createStub(UrlHelper::class);
        $this->logger                = $this->createStub(LoggerInterface::class);

        $this->renderer->method('render')->willReturn('html');
    }

    private function createHandler(
        ?TemplateRendererInterface $renderer = null,
        ?LpaApplicationService $lpaApplicationService = null,
        ?UrlHelper $urlHelper = null,
        ?LoggerInterface $logger = null,
    ): DownloadHandler {
        return new DownloadHandler(
            $renderer ?? $this->renderer,
            $lpaApplicationService ?? $this->lpaApplicationService,
            $urlHelper ?? $this->urlHelper,
            $logger ?? $this->logger,
        );
    }

    private function createRequest(Lpa $lpa, string $pdfType): ServerRequest
    {
        $route       = new Route(
            '/lpa/:lpa-id/download/:pdf-type',
            new StubMiddleware(),
            null,
            'lpa/download'
        );
        $routeResult = RouteResult::fromRoute($route, [
            'lpa-id'   => $lpa->id,
            'pdf-type' => $pdfType,
        ]);

        return (new ServerRequest())
            ->withMethod('GET')
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $this->createStub(FormFlowChecker::class))
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/download')
            ->withAttribute(RouteResult::class, $routeResult);
    }

    public function testIndexReturns404PageWhenLpa120NotAvailable(): void
    {
        $lpa = FixturesData::getPfLpa();

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('debug')
            ->with('PDF type is lpa120', $this->anything());

        $logger->expects($this->once())
            ->method('warning')
            ->with('PDF not available', $this->anything());

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->once())
            ->method('render')
            ->with('error/404.twig', $this->anything())
            ->willReturn('html');

        $response = $this->createHandler(renderer: $renderer, logger: $logger)->handle($this->createRequest($lpa, 'lpa120'));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(404, $response->getStatusCode());
    }

    public function testIndexReturns404PageWhenLp3NotAvailable(): void
    {
        $lpa                           = FixturesData::getPfLpa();
        $lpa->document->peopleToNotify = [];

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->once())
            ->method('render')
            ->with('error/404.twig', $this->anything())
            ->willReturn('html');

        $response = $this->createHandler(renderer: $renderer)->handle($this->createRequest($lpa, 'lp3'));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(404, $response->getStatusCode());
    }

    public function testIndexRendersPollingPageWhenPdfInQueue(): void
    {
        $lpa = FixturesData::getPfLpa();

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService->expects($this->once())->method('getPdf')
            ->with($lpa->id, 'lp1')
            ->willReturn(['status' => 'in-queue']);

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->once())
            ->method('render')
            ->with('layout/download.twig', $this->anything())
            ->willReturn('html');

        $response = $this->createHandler(renderer: $renderer, lpaApplicationService: $lpaApplicationService)->handle($this->createRequest($lpa, 'lp1'));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testIndexRedirectsToCheckWhenLp1Ready(): void
    {
        $lpa = FixturesData::getPfLpa();

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService->expects($this->once())->method('getPdf')
            ->with($lpa->id, 'lp1')
            ->willReturn(['status' => 'ready']);

        $urlHelper = $this->createMock(UrlHelper::class);
        $urlHelper->expects($this->once())
            ->method('generate')
            ->with(
                'lpa/download/check',
                $this->callback(function (array $params) use ($lpa) {
                    return $params['lpa-id'] === $lpa->id
                        && $params['pdf-type'] === 'lp1'
                        && str_contains($params['pdf-filename'], 'LP1F.pdf');
                })
            )
            ->willReturn('/lpa/' . $lpa->id . '/download/lp1/check');

        $response = $this->createHandler(lpaApplicationService: $lpaApplicationService, urlHelper: $urlHelper)->handle($this->createRequest($lpa, 'lp1'));

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testIndexRedirectsWithDraftFilenameWhenLpaIncomplete(): void
    {
        $lpa = FixturesData::getPfLpa();
        $lpa->setPayment(null);

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService->expects($this->once())->method('getPdf')
            ->with($lpa->id, 'lp1')
            ->willReturn(['status' => 'ready']);

        $urlHelper = $this->createMock(UrlHelper::class);
        $urlHelper->expects($this->once())
            ->method('generate')
            ->with(
                'lpa/download/check',
                $this->callback(function (array $params) {
                    return str_contains($params['pdf-filename'], 'Draft-Lasting-Power-of-Attorney-LP1F.pdf');
                })
            )
            ->willReturn('/some-url');

        $response = $this->createHandler(lpaApplicationService: $lpaApplicationService, urlHelper: $urlHelper)->handle($this->createRequest($lpa, 'lp1'));

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testIndexRedirectsWithLp3FilenameWhenReady(): void
    {
        $lpa                           = FixturesData::getPfLpa();
        $lpa->document->peopleToNotify = [new NotifiedPerson()];

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService->expects($this->once())->method('getPdf')
            ->with($lpa->id, 'lp3')
            ->willReturn(['status' => 'ready']);

        $urlHelper = $this->createMock(UrlHelper::class);
        $urlHelper->expects($this->once())
            ->method('generate')
            ->with(
                'lpa/download/check',
                $this->callback(function (array $params): bool {
                    $this->assertSame('Lasting-Power-of-Attorney-LP3.pdf', $params['pdf-filename']);
                    return true;
                })
            )
            ->willReturn('/some-url');

        $response = $this->createHandler(lpaApplicationService: $lpaApplicationService, urlHelper: $urlHelper)->handle($this->createRequest($lpa, 'lp3'));

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testIndexRedirectsWithHwFilenameForHealthAndWelfareLpa(): void
    {
        $lpa = FixturesData::getHwLpa();

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService->expects($this->once())->method('getPdf')
            ->with($lpa->id, 'lp1')
            ->willReturn(['status' => 'ready']);

        $urlHelper = $this->createMock(UrlHelper::class);
        $urlHelper->expects($this->once())
            ->method('generate')
            ->with(
                'lpa/download/check',
                $this->callback(function (array $params) {
                    return str_contains($params['pdf-filename'], 'LP1H.pdf');
                })
            )
            ->willReturn('/some-url');

        $response = $this->createHandler(lpaApplicationService: $lpaApplicationService, urlHelper: $urlHelper)->handle($this->createRequest($lpa, 'lp1'));

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    #[DataProvider('pdfTypeNotAvailableProvider')]
    public function testIndexReturns404WhenPdfTypeNotAvailable(
        string $pdfType,
        callable $lpaModifier
    ): void {
        $lpa = FixturesData::getPfLpa();
        $lpaModifier($lpa);

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->once())
            ->method('render')
            ->with('error/404.twig', $this->anything())
            ->willReturn('html');

        $response = $this->createHandler(renderer: $renderer)->handle($this->createRequest($lpa, $pdfType));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(404, $response->getStatusCode());
    }

    /**
     * @return array<string, array{string, callable}>
     */
    public static function pdfTypeNotAvailableProvider(): array
    {
        return [
            'lpa120 not eligible'     => [
                'lpa120',
                function (Lpa $lpa): void {
                    // Default PF LPA is completed but not eligible for fee reduction
                },
            ],
            'lp3 no people to notify' => [
                'lp3',
                function (Lpa $lpa): void {
                    $lpa->document->peopleToNotify = [];
                },
            ],
        ];
    }
}
