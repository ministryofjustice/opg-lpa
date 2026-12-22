<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa\Download;

use App\Handler\Lpa\Download\DownloadFileHandler;
use App\Middleware\RequestAttribute;
use App\Middleware\StubMiddleware;
use App\Model\FormFlowChecker;
use App\Service\Lpa\Application as LpaApplicationService;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use MakeShared\DataModel\Lpa\Lpa;
use MakeSharedTest\DataModel\FixturesData;
use Mezzio\Helper\UrlHelper;
use Mezzio\Router\Route;
use Mezzio\Router\RouteResult;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class DownloadFileHandlerTest extends TestCase
{
    private LpaApplicationService&MockObject $lpaApplicationService;
    private UrlHelper&MockObject $urlHelper;
    private DownloadFileHandler $handler;

    protected function setUp(): void
    {
        $this->lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $this->urlHelper = $this->createMock(UrlHelper::class);

        $this->handler = new DownloadFileHandler(
            $this->lpaApplicationService,
            $this->urlHelper,
            $this->createStub(LoggerInterface::class),
        );
    }

    private function createRequest(
        Lpa $lpa,
        string $pdfType,
        string $userAgent = ''
    ): ServerRequest {
        $route = new Route(
            '/lpa/:lpa-id/download/:pdf-type/:pdf-filename',
            new StubMiddleware(),
            null,
            'lpa/download/file'
        );
        $routeResult = RouteResult::fromRoute($route, [
            'lpa-id' => $lpa->id,
            'pdf-type' => $pdfType,
            'pdf-filename' => 'Lasting-Power-of-Attorney-LP1F.pdf',
        ]);

        $request = (new ServerRequest())
            ->withMethod('GET')
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $this->createStub(FormFlowChecker::class))
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/download/file')
            ->withAttribute(RouteResult::class, $routeResult);

        if ($userAgent !== '') {
            $request = $request->withHeader('User-Agent', $userAgent);
        }

        return $request;
    }

    public function testRedirectsToIndexWhenPdfNotReady(): void
    {
        $lpa = FixturesData::getPfLpa();

        $this->lpaApplicationService->method('getPdf')
            ->with($lpa->id, 'lp1')
            ->willReturn(['status' => 'in-queue']);

        $this->urlHelper->expects($this->once())
            ->method('generate')
            ->with('lpa/download', [
                'lpa-id' => $lpa->id,
                'pdf-type' => 'lp1',
            ])
            ->willReturn('/lpa/' . $lpa->id . '/download/lp1');

        $response = $this->handler->handle($this->createRequest($lpa, 'lp1'));

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testRedirectsWhenPdfContentsEmpty(): void
    {
        $lpa = FixturesData::getPfLpa();

        $this->lpaApplicationService->method('getPdf')
            ->with($lpa->id, 'lp1')
            ->willReturn(['status' => 'ready']);

        $this->lpaApplicationService->method('getPdfContents')
            ->with($lpa->id, 'lp1')
            ->willReturn('');

        $this->urlHelper->expects($this->once())
            ->method('generate')
            ->willReturn('/some-url');

        $response = $this->handler->handle($this->createRequest($lpa, 'lp1'));

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testRedirectsWhenPdfContentsFalse(): void
    {
        $lpa = FixturesData::getPfLpa();

        $this->lpaApplicationService->method('getPdf')
            ->with($lpa->id, 'lp1')
            ->willReturn(['status' => 'ready']);

        $this->lpaApplicationService->method('getPdfContents')
            ->with($lpa->id, 'lp1')
            ->willReturn(false);

        $this->urlHelper->expects($this->once())
            ->method('generate')
            ->willReturn('/some-url');

        $response = $this->handler->handle($this->createRequest($lpa, 'lp1'));

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testReturnsPdfResponseWhenReady(): void
    {
        $lpa = FixturesData::getPfLpa();
        $pdfContent = 'PDF binary content here';

        $this->lpaApplicationService->method('getPdf')
            ->with($lpa->id, 'lp1')
            ->willReturn(['status' => 'ready']);

        $this->lpaApplicationService->method('getPdfContents')
            ->with($lpa->id, 'lp1')
            ->willReturn($pdfContent);

        $response = $this->handler->handle($this->createRequest($lpa, 'lp1'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('application/pdf', $response->getHeaderLine('Content-Type'));
        $this->assertSame('Binary', $response->getHeaderLine('Content-Transfer-Encoding'));
        $this->assertSame('File Transfer', $response->getHeaderLine('Content-Description'));
        $this->assertSame('public', $response->getHeaderLine('Pragma'));
        $this->assertEquals('0', $response->getHeaderLine('Expires'));
        $this->assertSame('must-revalidate', $response->getHeaderLine('Cache-Control'));
        $this->assertSame((string) strlen($pdfContent), $response->getHeaderLine('Content-Length'));
        $this->assertStringContainsString('inline', $response->getHeaderLine('Content-Disposition'));
        $this->assertStringContainsString('LP1F.pdf', $response->getHeaderLine('Content-Disposition'));

        $response->getBody()->rewind();
        $this->assertSame($pdfContent, $response->getBody()->getContents());
    }

    public function testReturnsAttachmentDispositionForEdgeBrowser(): void
    {
        $lpa = FixturesData::getPfLpa();
        $pdfContent = 'PDF binary content';

        $this->lpaApplicationService->method('getPdf')
            ->with($lpa->id, 'lp1')
            ->willReturn(['status' => 'ready']);

        $this->lpaApplicationService->method('getPdfContents')
            ->with($lpa->id, 'lp1')
            ->willReturn($pdfContent);

        $response = $this->handler->handle(
            $this->createRequest($lpa, 'lp1', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Edge/18.18363')
        );

        $this->assertStringContainsString('attachment', $response->getHeaderLine('Content-Disposition'));
    }

    public function testReturnsInlineDispositionForNonEdgeBrowser(): void
    {
        $lpa = FixturesData::getPfLpa();
        $pdfContent = 'PDF binary content';

        $this->lpaApplicationService->method('getPdf')
            ->with($lpa->id, 'lp1')
            ->willReturn(['status' => 'ready']);

        $this->lpaApplicationService->method('getPdfContents')
            ->with($lpa->id, 'lp1')
            ->willReturn($pdfContent);

        $response = $this->handler->handle(
            $this->createRequest($lpa, 'lp1', 'Mozilla/5.0 Chrome/100.0')
        );

        $this->assertStringContainsString('inline', $response->getHeaderLine('Content-Disposition'));
    }

    public function testReturnsCorrectFilenameForHwLpa(): void
    {
        $lpa = FixturesData::getHwLpa();
        $pdfContent = 'PDF binary content';

        $this->lpaApplicationService->method('getPdf')
            ->with($lpa->id, 'lp1')
            ->willReturn(['status' => 'ready']);

        $this->lpaApplicationService->method('getPdfContents')
            ->with($lpa->id, 'lp1')
            ->willReturn($pdfContent);

        $response = $this->handler->handle($this->createRequest($lpa, 'lp1'));

        $this->assertStringContainsString('LP1H.pdf', $response->getHeaderLine('Content-Disposition'));
    }

    public function testReturnsCorrectFilenameForLp3(): void
    {
        $lpa = FixturesData::getPfLpa();
        $pdfContent = 'PDF binary content';

        $this->lpaApplicationService->method('getPdf')
            ->with($lpa->id, 'lp3')
            ->willReturn(['status' => 'ready']);

        $this->lpaApplicationService->method('getPdfContents')
            ->with($lpa->id, 'lp3')
            ->willReturn($pdfContent);

        $route = new Route(
            '/lpa/:lpa-id/download/:pdf-type/:pdf-filename',
            new StubMiddleware(),
            null,
            'lpa/download/file'
        );
        $routeResult = RouteResult::fromRoute($route, [
            'lpa-id' => $lpa->id,
            'pdf-type' => 'lp3',
            'pdf-filename' => 'Lasting-Power-of-Attorney-LP3.pdf',
        ]);

        $request = (new ServerRequest())
            ->withMethod('GET')
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $this->createStub(FormFlowChecker::class))
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/download/file')
            ->withAttribute(RouteResult::class, $routeResult);

        $response = $this->handler->handle($request);

        $this->assertStringContainsString('LP3.pdf', $response->getHeaderLine('Content-Disposition'));
    }

    public function testReturnsCorrectFilenameForDraftLpa(): void
    {
        $lpa = FixturesData::getPfLpa();
        $lpa->setPayment(null);
        $pdfContent = 'PDF binary content';

        $this->lpaApplicationService->method('getPdf')
            ->with($lpa->id, 'lp1')
            ->willReturn(['status' => 'ready']);

        $this->lpaApplicationService->method('getPdfContents')
            ->with($lpa->id, 'lp1')
            ->willReturn($pdfContent);

        $response = $this->handler->handle($this->createRequest($lpa, 'lp1'));

        $this->assertStringContainsString('Draft-Lasting-Power-of-Attorney-LP1F.pdf', $response->getHeaderLine('Content-Disposition'));
    }
}
