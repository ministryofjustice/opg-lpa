<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa\Download;

use App\Handler\Lpa\Download\DownloadCheckHandler;
use App\Middleware\RequestAttribute;
use App\Middleware\StubMiddleware;
use App\Model\FormFlowChecker;
use App\Service\Lpa\Application as LpaApplicationService;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use MakeShared\DataModel\Lpa\Lpa;
use MakeSharedTest\DataModel\FixturesData;
use Mezzio\Helper\UrlHelper;
use Mezzio\Router\Route;
use Mezzio\Router\RouteResult;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

use function str_contains;
use function str_starts_with;

final class DownloadCheckHandlerTest extends TestCase
{
    private TemplateRendererInterface&Stub $renderer;
    private LpaApplicationService&Stub $lpaApplicationService;
    private UrlHelper&Stub $urlHelper;

    protected function setUp(): void
    {
        $this->renderer              = $this->createStub(TemplateRendererInterface::class);
        $this->lpaApplicationService = $this->createStub(LpaApplicationService::class);
        $this->urlHelper             = $this->createStub(UrlHelper::class);

        $this->renderer->method('render')->willReturn('html');
    }

    private function createHandler(
        ?TemplateRendererInterface $renderer = null,
        ?LpaApplicationService $lpaApplicationService = null,
        ?UrlHelper $urlHelper = null,
    ): DownloadCheckHandler {
        return new DownloadCheckHandler(
            $renderer ?? $this->renderer,
            $lpaApplicationService ?? $this->lpaApplicationService,
            $urlHelper ?? $this->urlHelper,
            $this->createStub(LoggerInterface::class),
        );
    }

    private function createRequest(Lpa $lpa, string $pdfType): ServerRequest
    {
        $route       = new Route(
            '/lpa/:lpa-id/download/:pdf-type/check',
            new StubMiddleware(),
            null,
            'lpa/download/check'
        );
        $routeResult = RouteResult::fromRoute($route, [
            'lpa-id'   => $lpa->id,
            'pdf-type' => $pdfType,
        ]);

        return (new ServerRequest())
            ->withMethod('GET')
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $this->createStub(FormFlowChecker::class))
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/download/check')
            ->withAttribute(RouteResult::class, $routeResult);
    }

    public function testRedirectsToIndexWhenPdfNotReady(): void
    {
        $lpa = FixturesData::getPfLpa();

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService->expects($this->once())->method('getPdf')
            ->with($lpa->id, 'lp1')
            ->willReturn(['status' => 'in-queue']);

        $urlHelper = $this->createMock(UrlHelper::class);
        $urlHelper->expects($this->once())
            ->method('generate')
            ->with('lpa/download', [
                'lpa-id'   => $lpa->id,
                'pdf-type' => 'lp1',
            ])
            ->willReturn('/lpa/' . $lpa->id . '/download/lp1');

        $response = $this->createHandler(null, $lpaApplicationService, $urlHelper)->handle($this->createRequest($lpa, 'lp1'));

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testRendersDownloadingPageWhenPdfReady(): void
    {
        $lpa = FixturesData::getPfLpa();

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService->expects($this->once())->method('getPdf')
            ->with($lpa->id, 'lp1')
            ->willReturn(['status' => 'ready']);

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->once())
            ->method('render')
            ->with(
                'layout/downloading.twig',
                $this->callback(function (array $vars) use ($lpa) {
                    return $vars['data']['lpaid'] === $lpa->id
                        && $vars['data']['pdftype'] === 'lp1'
                        && str_contains($vars['data']['pdffilename'], 'LP1F.pdf');
                })
            )
            ->willReturn('html');

        $response = $this->createHandler($renderer, $lpaApplicationService)->handle($this->createRequest($lpa, 'lp1'));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testRendersDownloadingPageWithCorrectHwFilename(): void
    {
        $lpa = FixturesData::getHwLpa();

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService->expects($this->once())->method('getPdf')
            ->with($lpa->id, 'lp1')
            ->willReturn(['status' => 'ready']);

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->once())
            ->method('render')
            ->with(
                'layout/downloading.twig',
                $this->callback(function (array $vars) {
                    return str_contains($vars['data']['pdffilename'], 'LP1H.pdf');
                })
            )
            ->willReturn('html');

        $response = $this->createHandler($renderer, $lpaApplicationService)->handle($this->createRequest($lpa, 'lp1'));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testRendersDownloadingPageWithDraftFilename(): void
    {
        $lpa = FixturesData::getPfLpa();
        $lpa->setPayment(null);

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService->expects($this->once())->method('getPdf')
            ->with($lpa->id, 'lp1')
            ->willReturn(['status' => 'ready']);

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->once())
            ->method('render')
            ->with(
                'layout/downloading.twig',
                $this->callback(function (array $vars) {
                    return str_starts_with($vars['data']['pdffilename'], 'Draft-');
                })
            )
            ->willReturn('html');

        $response = $this->createHandler($renderer, $lpaApplicationService)->handle($this->createRequest($lpa, 'lp1'));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testRendersDownloadingPageWithLp3Filename(): void
    {
        $lpa = FixturesData::getPfLpa();

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService->expects($this->once())->method('getPdf')
            ->with($lpa->id, 'lp3')
            ->willReturn(['status' => 'ready']);

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->once())
            ->method('render')
            ->with(
                'layout/downloading.twig',
                $this->callback(function (array $vars): bool {
                    $this->assertSame('Lasting-Power-of-Attorney-LP3.pdf', $vars['data']['pdffilename']);
                    return true;
                })
            )
            ->willReturn('html');

        $response = $this->createHandler($renderer, $lpaApplicationService)->handle($this->createRequest($lpa, 'lp3'));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testRedirectsWhenPdfReturnsNonArrayFalsyResult(): void
    {
        $lpa = FixturesData::getPfLpa();

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService->expects($this->once())->method('getPdf')
            ->with($lpa->id, 'lp1')
            ->willReturn(false);

        $urlHelper = $this->createMock(UrlHelper::class);
        $urlHelper->expects($this->once())
            ->method('generate')
            ->willReturn('/some-url');

        $response = $this->createHandler(null, $lpaApplicationService, $urlHelper)->handle($this->createRequest($lpa, 'lp1'));

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }
}
