<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Handler\SharedSpaceDashboardHandler;
use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use App\Model\Service\Authentication\Identity\User;
use App\Service\Lpa\Application as LpaApplicationService;
use DateTime;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\ServerRequest;
use MakeShared\DataModel\User\User as UserDetails;
use Mezzio\Router\RouteResult;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class SharedSpaceDashboardHandlerTest extends TestCase
{
    private TemplateRendererInterface&Stub $renderer;
    private LpaApplicationService&Stub $lpaApplicationService;
    private FormFlowChecker&\PHPUnit\Framework\MockObject\Stub $flowChecker;
    private SharedSpaceDashboardHandler $handler;

    protected function setUp(): void
    {
        $this->buildFixtures();
    }

    /** @param list<string> $mocks properties that need expectations in the calling test */
    private function buildFixtures(array $mocks = []): void
    {
        $this->renderer = in_array('renderer', $mocks, true)
            ? $this->createMock(TemplateRendererInterface::class)
            : $this->createStub(TemplateRendererInterface::class);
        $this->lpaApplicationService = in_array('lpaApplicationService', $mocks, true)
            ? $this->createMock(LpaApplicationService::class)
            : $this->createStub(LpaApplicationService::class);
        $this->flowChecker = $this->createStub(FormFlowChecker::class);

        $this->handler = new SharedSpaceDashboardHandler(
            $this->renderer,
            $this->lpaApplicationService,
            $this->createStub(LoggerInterface::class),
            $this->flowChecker,
        );
    }

    private function createRequest(
        int $page = 1,
        ?string $search = null,
        ?User $identity = null,
    ): ServerRequest {
        $routeResult = $this->createStub(RouteResult::class);
        $routeResult->method('getMatchedParams')->willReturn(['page' => $page]);

        $identity ??= $this->createStub(User::class);

        $request = (new ServerRequest())
            ->withMethod('GET')
            ->withAttribute(RouteResult::class, $routeResult)
            ->withAttribute(RequestAttribute::IDENTITY, $identity)
            ->withAttribute(RequestAttribute::USER_DETAILS, (new UserDetails())->setIsSharedSpaceAdmin(false));

        if ($search !== null) {
            $request = $request->withQueryParams(['search' => $search]);
        }

        return $request;
    }

    public function testRendersDashboardCreateWhenNoLpas(): void
    {
        $this->buildFixtures(['renderer', 'lpaApplicationService']);
        $this->lpaApplicationService
            ->expects($this->once())
            ->method('getSharedSpaceLpaSummaries')
            ->with(null, 1, 50)
            ->willReturn([
                'name'            => 'My space',
                'applications'    => [],
                'total'           => 0,
                'trackingEnabled' => false,
            ]);

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->willReturn('<html>dashboard</html>');

        $response = $this->handler->handle($this->createRequest());

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());
    }

    public function testRendersDashboardWhenLpasExist(): void
    {
        $this->buildFixtures(['renderer', 'lpaApplicationService']);
        $lastLogin = new DateTime('2026-06-01 10:00:00');
        $identity = $this->createMock(User::class);
        $identity->expects($this->once())->method('lastLogin')->willReturn($lastLogin);

        $lpas = [
            ['id' => 1001, 'donor' => 'Alice Example'],
            ['id' => 1002, 'donor' => 'Bob Example'],
        ];

        $this->lpaApplicationService
            ->expects($this->once())
            ->method('getSharedSpaceLpaSummaries')
            ->with(null, 1, 50)
            ->willReturn([
                'name'            => 'My space',
                'applications'    => $lpas,
                'total'           => 2,
                'trackingEnabled' => true,
            ]);

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/shared-space/dashboard.twig',
                $this->callback(function (array $params) use ($lpas, $lastLogin): bool {
                    $this->assertSame($lpas, $params['lpas']);
                    $this->assertSame(2, $params['lpaTotalCount']);
                    $this->assertNull($params['freeText']);
                    $this->assertFalse($params['isSearch']);
                    $this->assertTrue($params['trackingEnabled']);
                    $this->assertSame($lastLogin, $params['user']['lastLogin']);
                    $this->assertSame(1, $params['paginationControlData']['page']);
                    $this->assertSame(1, $params['paginationControlData']['pageCount']);
                    $this->assertSame([1], $params['paginationControlData']['pagesInRange']);
                    $this->assertEquals('My space', $params['sharedSpaceName']);
                    $this->assertSame($this->flowChecker, $params['flowChecker']);
                    return true;
                })
            )
            ->willReturn('<html>dashboard</html>');

        $response = $this->handler->handle($this->createRequest(identity: $identity));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());
    }

    public function testRendersDashboardWhenSearchHasNoResults(): void
    {
        $this->buildFixtures(['renderer', 'lpaApplicationService']);
        $identity = $this->createStub(User::class);
        $identity->method('lastLogin')->willReturn(new DateTime('2026-06-01 10:00:00'));

        $this->lpaApplicationService
            ->expects($this->once())
            ->method('getSharedSpaceLpaSummaries')
            ->with('smith', 1, 50)
            ->willReturn([
                'name'            => 'My space',
                'applications'    => [],
                'total'           => 0,
                'trackingEnabled' => false,
            ]);

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/shared-space/dashboard.twig',
                $this->callback(function (array $params): bool {
                    $this->assertSame('smith', $params['freeText']);
                    $this->assertTrue($params['isSearch']);
                    $this->assertSame([], $params['lpas']);
                    return true;
                })
            )
            ->willReturn('<html>search results</html>');

        $response = $this->handler->handle($this->createRequest(search: 'smith', identity: $identity));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testRendersInsteadOfFailingWhenTheLpasCannotBeFetched(): void
    {
        $this->buildFixtures(['renderer', 'lpaApplicationService']);
        $identity = $this->createStub(User::class);
        $identity->method('lastLogin')->willReturn(new DateTime('2026-06-01 10:00:00'));

        $this->lpaApplicationService
            ->expects($this->once())
            ->method('getSharedSpaceLpaSummaries')
            ->with('A687 5462 5068', 1, 50)
            ->willReturn([
                'applications'    => [],
                'trackingEnabled' => true,
            ]);

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/shared-space/dashboard.twig',
                $this->callback(function (array $params): bool {
                    $this->assertSame('Professional Team', $params['sharedSpaceName']);
                    $this->assertSame([], $params['lpas']);
                    $this->assertSame(0, $params['lpaTotalCount']);
                    return true;
                })
            )
            ->willReturn('<html>dashboard</html>');

        $request = $this->createRequest(search: 'A687 5462 5068', identity: $identity)
            ->withAttribute(
                RequestAttribute::USER_DETAILS,
                (new UserDetails())->setIsSharedSpaceAdmin(true)->setSharedSpaceName('Professional Team'),
            );

        $response = $this->handler->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());
    }

    public function testCalculatesPaginationCorrectly(): void
    {
        $this->buildFixtures(['renderer', 'lpaApplicationService']);
        $identity = $this->createStub(User::class);
        $identity->method('lastLogin')->willReturn(new DateTime('2026-06-01 10:00:00'));

        $this->lpaApplicationService
            ->expects($this->once())
            ->method('getSharedSpaceLpaSummaries')
            ->with(null, 2, 50)
            ->willReturn([
                'name'            => 'My space',
                'applications'    => [
                    ['id' => 2001],
                ],
                'total'           => 120,
                'trackingEnabled' => false,
            ]);

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/shared-space/dashboard.twig',
                $this->callback(function (array $params): bool {
                    $pagination = $params['paginationControlData'];
                    $this->assertSame(2, $pagination['page']);
                    $this->assertSame(3, $pagination['pageCount']);
                    $this->assertSame([1, 2, 3], array_values($pagination['pagesInRange']));
                    $this->assertSame(51, $pagination['firstItemNumber']);
                    $this->assertSame(100, $pagination['lastItemNumber']);
                    $this->assertSame(120, $pagination['totalItemCount']);
                    return true;
                })
            )
            ->willReturn('<html>page 2</html>');

        $response = $this->handler->handle($this->createRequest(page: 2, identity: $identity));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }
}
