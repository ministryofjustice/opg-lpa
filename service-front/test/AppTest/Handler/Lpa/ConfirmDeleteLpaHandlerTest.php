<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa;

use App\Handler\Lpa\ConfirmDeleteLpaHandler;
use App\Service\Lpa\Application as LpaApplicationService;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\ServerRequest;
use MakeShared\DataModel\Lpa\Lpa;
use Mezzio\Router\RouteResult;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class ConfirmDeleteLpaHandlerTest extends TestCase
{
    private TemplateRendererInterface&Stub $renderer;
    private LpaApplicationService&Stub $lpaApplicationService;
    private ConfirmDeleteLpaHandler $handler;

    protected function setUp(): void
    {
        $this->renderer              = $this->createStub(TemplateRendererInterface::class);
        $this->lpaApplicationService = $this->createStub(LpaApplicationService::class);

        $this->handler = $this->buildHandler();
    }

    private function buildHandler(): ConfirmDeleteLpaHandler
    {
        return new ConfirmDeleteLpaHandler(
            $this->renderer,
            $this->lpaApplicationService,
        );
    }

    private function createRequest(bool $isXhr = false): ServerRequest
    {
        $routeResult = $this->createStub(RouteResult::class);
        $routeResult->method('getMatchedParams')->willReturn(['lpa-id' => '123']);

        $request = (new ServerRequest())
            ->withMethod('GET')
            ->withAttribute(RouteResult::class, $routeResult)
            ->withQueryParams(['page' => '2']);

        if ($isXhr) {
            $request = $request->withHeader('X-Requested-With', 'XMLHttpRequest');
        }

        return $request;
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

    public function testRendersConfirmDeleteTemplateWithLpaAndPage(): void
    {
        $lpaApplicationService = $this->mockProperty('lpaApplicationService', LpaApplicationService::class);
        $renderer              = $this->mockProperty('renderer', TemplateRendererInterface::class);
        $lpa                   = new Lpa(['id' => 123]);

        $lpaApplicationService
            ->expects($this->once())
            ->method('getApplication')
            ->with('123')
            ->willReturn($lpa);

        $renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/dashboard/confirm-delete.twig',
                $this->callback(fn(array $params): bool => $params['lpa'] === $lpa
                    && $params['page'] === '2'
                    && ! isset($params['isPopup']))
            )
            ->willReturn('<html>confirm delete</html>');

        $response = $this->handler->handle($this->createRequest());

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testSetsIsPopupWhenRequestIsXhr(): void
    {
        $renderer = $this->mockProperty('renderer', TemplateRendererInterface::class);
        $lpa      = new Lpa(['id' => 123]);

        $this->lpaApplicationService->method('getApplication')->willReturn($lpa);

        $renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/dashboard/confirm-delete.twig',
                $this->callback(function (array $params): bool {
                    $this->assertTrue($params['isPopup'] ?? false);
                    return true;
                })
            )
            ->willReturn('<html>confirm delete popup</html>');

        $response = $this->handler->handle($this->createRequest(true));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }
}
