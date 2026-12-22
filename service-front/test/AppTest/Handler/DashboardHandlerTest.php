<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Handler\DashboardHandler;
use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use App\Model\Service\Authentication\Identity\User;
use App\Service\Lpa\Application as LpaApplicationService;
use DateTime;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use MakeShared\DataModel\User\User as UserModel;
use Mezzio\Router\RouteResult;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class DashboardHandlerTest extends TestCase
{
    private TemplateRendererInterface&MockObject $renderer;
    private LpaApplicationService&MockObject $lpaApplicationService;
    private FormFlowChecker&\PHPUnit\Framework\MockObject\Stub $flowChecker;
    private DashboardHandler $handler;

    protected function setUp(): void
    {
        $this->renderer = $this->createMock(TemplateRendererInterface::class);
        $this->lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $this->flowChecker = $this->createStub(FormFlowChecker::class);

        $this->handler = new DashboardHandler(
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
        ?UserModel $user = null,
    ): ServerRequest {
        $routeResult = $this->createMock(RouteResult::class);
        $routeResult->method('getMatchedParams')->willReturn(['page' => $page]);

        $identity ??= $this->createMock(User::class);
        $user ??= $this->createMock(UserModel::class);

        $request = (new ServerRequest())
            ->withMethod('GET')
            ->withAttribute(RouteResult::class, $routeResult)
            ->withAttribute(RequestAttribute::IDENTITY, $identity)
            ->withAttribute(RequestAttribute::USER_DETAILS, $user);

        if ($search !== null) {
            $request = $request->withQueryParams(['search' => $search]);
        }

        return $request;
    }

    public function testRedirectsToSharedSpaceDashboardIfInSpace(): void
    {
        $identity = $this->createMock(User::class);
        $identity->method('getSharedSpaceId')->willReturn('some-id');

        $response = $this->handler->handle($this->createRequest(identity: $identity));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/shared-space/dashboard', $response->getHeaderLine('Location'));
    }

    /**
     * AC: a user with a Make account and no LPAs lands on the Dashboard rather than being
     * redirected to create an LPA. Also covers the brand-new-account scenario, which reaches
     * this handler by the same route.
     *
     * The ticket's shared-space scenarios are NOT covered here and need no change: sign-in
     * sends a shared-space member to /shared-space/dashboard instead (LoginHandler:47), which
     * is served by SharedSpaceDashboardHandler and has never had this redirect.
     */
    public function testRendersDashboardWhenNoLpas(): void
    {
        $lastLogin = new DateTime('2026-06-01 10:00:00');
        $identity = $this->createMock(User::class);
        $identity->expects($this->once())->method('lastLogin')->willReturn($lastLogin);

        $this->lpaApplicationService
            ->expects($this->once())
            ->method('getPersonalLpaSummaries')
            ->with(null, 1, 50)
            ->willReturn([
                'applications'    => [],
                'total'           => 0,
                'trackingEnabled' => false,
            ]);

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/dashboard/index.twig',
                $this->callback(function (array $params) use ($lastLogin): bool {
                    $this->assertSame([], $params['lpas']);
                    $this->assertSame(0, $params['lpaTotalCount']);
                    $this->assertFalse($params['isSearch']);
                    $this->assertNull($params['freeText']);
                    $this->assertSame($lastLogin, $params['user']['lastLogin']);
                    return true;
                })
            )
            ->willReturn('<html>dashboard</html>');

        $response = $this->handler->handle($this->createRequest(identity: $identity));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());
    }

    public function testRendersDashboardWhenLpasExist(): void
    {
        $lastLogin = new DateTime('2026-06-01 10:00:00');
        $identity = $this->createMock(User::class);
        $identity->expects($this->once())->method('lastLogin')->willReturn($lastLogin);

        $user = $this->createMock(UserModel::class);
        $user->expects($this->once())->method('getIsProfessional')->willReturn(true);

        $lpas = [
            ['id' => 1001, 'donor' => 'Alice Example'],
            ['id' => 1002, 'donor' => 'Bob Example'],
        ];

        $this->lpaApplicationService
            ->expects($this->once())
            ->method('getPersonalLpaSummaries')
            ->with(null, 1, 50)
            ->willReturn([
                'applications'    => $lpas,
                'total'           => 2,
                'trackingEnabled' => true,
            ]);

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/dashboard/index.twig',
                $this->callback(function (array $params) use ($lpas, $lastLogin): bool {
                    $this->assertSame($lpas, $params['lpas']);
                    $this->assertSame(2, $params['lpaTotalCount']);
                    $this->assertNull($params['freeText']);
                    $this->assertFalse($params['isSearch']);
                    $this->assertTrue($params['trackingEnabled']);
                    $this->assertSame($lastLogin, $params['user']['lastLogin']);
                    $this->assertTrue($params['user']['isProfessional']);
                    $this->assertSame(1, $params['paginationControlData']['page']);
                    $this->assertSame(1, $params['paginationControlData']['pageCount']);
                    $this->assertSame([1], $params['paginationControlData']['pagesInRange']);
                    $this->assertSame($this->flowChecker, $params['flowChecker']);
                    return true;
                })
            )
            ->willReturn('<html>dashboard</html>');

        $response = $this->handler->handle($this->createRequest(identity: $identity, user: $user));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());
    }

    public function testRendersDashboardWhenSearchHasNoResults(): void
    {
        $identity = $this->createMock(User::class);
        $identity->method('lastLogin')->willReturn(new DateTime('2026-06-01 10:00:00'));

        $this->lpaApplicationService
            ->expects($this->once())
            ->method('getPersonalLpaSummaries')
            ->with('smith', 1, 50)
            ->willReturn([
                'applications'    => [],
                'total'           => 0,
                'trackingEnabled' => false,
            ]);

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/dashboard/index.twig',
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

    public function testCalculatesPaginationCorrectly(): void
    {
        $identity = $this->createMock(User::class);
        $identity->method('lastLogin')->willReturn(new DateTime('2026-06-01 10:00:00'));

        $this->lpaApplicationService
            ->expects($this->once())
            ->method('getPersonalLpaSummaries')
            ->with(null, 2, 50)
            ->willReturn([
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
                'application/authenticated/dashboard/index.twig',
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
