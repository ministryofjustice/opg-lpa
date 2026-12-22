<?php

declare(strict_types=1);

namespace AppTest\Middleware;

use App\Authentication\AuthenticationService;
use App\Middleware\RequestAttribute;
use App\Middleware\UserDetailsMiddleware;
use App\Model\Service\Authentication\Identity\User;
use App\Model\UserDetailsHolder;
use App\Service\UserDetails as Details;
use Laminas\Diactoros\Response as PSR7Response;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use MakeShared\DataModel\Common\Name;
use MakeShared\DataModel\User\User as UserDataModel;
use MakeSharedTest\DataModel\FixturesData;
use Mezzio\Router\Route;
use Mezzio\Router\RouteResult;
use Mezzio\Session\SessionInterface;
use Mezzio\Session\SessionMiddleware;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

use function str_repeat;

final class UserDetailsMiddlewareTest extends TestCase
{
    private Details&Stub $userService;
    private AuthenticationService&Stub $authenticationService;
    private UserDetailsHolder $userDetailsHolder;
    private LoggerInterface&Stub $logger;

    protected function setUp(): void
    {
        $this->userService           = $this->createStub(Details::class);
        $this->authenticationService = $this->createStub(AuthenticationService::class);
        $this->authenticationService->method('getIdentity')->willReturn($this->createStub(User::class));
        $this->userDetailsHolder = new UserDetailsHolder();
        $this->logger            = $this->createStub(LoggerInterface::class);
    }

    private function makeMiddleware(
        ?Details $userService = null,
        ?AuthenticationService $authenticationService = null,
        ?LoggerInterface $logger = null,
    ): UserDetailsMiddleware {
        return new UserDetailsMiddleware(
            $userService ?? $this->userService,
            $authenticationService ?? $this->authenticationService,
            $this->userDetailsHolder,
            $logger ?? $this->logger,
        );
    }

    public function testProcessWhenNoRouteResult(): void
    {
        // No RouteResult on the request — pass through without fetching user details
        $request          = new ServerRequest();
        $expectedResponse = new PSR7Response();

        $userService = $this->createMock(Details::class);
        $userService->expects($this->never())->method('getUserDetails');

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->once())->method('handle')->with($request)->willReturn($expectedResponse);

        $result = $this->makeMiddleware(userService: $userService)->process($request, $handler);

        $this->assertEquals($expectedResponse, $result);
    }

    public function testProcessWithoutASignedInUserDoesNotLoadUserDetails(): void
    {
        $authenticationService = $this->createStub(AuthenticationService::class);
        $authenticationService->method('getIdentity')->willReturn(null);
        $this->authenticationService = $authenticationService;

        $route = $this->createStub(Route::class);
        $route->method('getOptions')->willReturn(['allowOneLoginOnboarding' => true]);

        $routeResult = $this->createStub(RouteResult::class);
        $routeResult->method('getMatchedRoute')->willReturn($route);

        $request          = new ServerRequest()->withAttribute(RouteResult::class, $routeResult);
        $expectedResponse = new PSR7Response();

        $userService = $this->createMock(Details::class);
        $userService->expects($this->never())->method('getUserDetails');

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->once())->method('handle')->with($request)->willReturn($expectedResponse);

        $this->assertSame($expectedResponse, $this->makeMiddleware(userService: $userService)->process($request, $handler));
    }

    public function testProcessWhenRouteIsUnauthenticated(): void
    {
        $route = $this->createStub(Route::class);
        $route->method('getOptions')->willReturn(['unauthenticated_route' => true]);

        $routeResult = $this->createStub(RouteResult::class);
        $routeResult->method('getMatchedRoute')->willReturn($route);

        $request          = new ServerRequest()->withAttribute(RouteResult::class, $routeResult);
        $expectedResponse = new PSR7Response();

        $userService = $this->createMock(Details::class);
        $userService->expects($this->never())->method('getUserDetails');

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->once())->method('handle')->with($request)->willReturn($expectedResponse);

        $this->assertEquals($expectedResponse, $this->makeMiddleware(userService: $userService)->process($request, $handler));
    }

    public function testProcessWhenUserDetailsNotAvailable(): void
    {
        $userService = $this->createMock(Details::class);
        $userService->expects($this->once())->method('getUserDetails')->willReturn(false);

        $route = $this->createStub(Route::class);
        $route->method('getOptions')->willReturn([]);

        $routeResult = $this->createStub(RouteResult::class);
        $routeResult->method('getMatchedRoute')->willReturn($route);

        $request          = new ServerRequest()->withAttribute(RouteResult::class, $routeResult);
        $expectedResponse = new PSR7Response();

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->once())->method('handle')->willReturnCallback(function ($req) use ($expectedResponse): PSR7Response {
            $this->assertNull($req->getAttribute(RequestAttribute::USER_DETAILS));
            return $expectedResponse;
        });

        $this->assertEquals($expectedResponse, $this->makeMiddleware(userService: $userService)->process($request, $handler));
    }

    public function testProcessWhenUserDetailsAvailable(): void
    {
        $userDetails = FixturesData::getUser();

        $userService = $this->createMock(Details::class);
        $userService->expects($this->once())->method('getUserDetails')->willReturn($userDetails);

        $route = $this->createStub(Route::class);
        $route->method('getOptions')->willReturn([]);

        $routeResult = $this->createStub(RouteResult::class);
        $routeResult->method('getMatchedRoute')->willReturn($route);

        $request          = new ServerRequest()->withAttribute(RouteResult::class, $routeResult);
        $expectedResponse = new PSR7Response();

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->once())->method('handle')->willReturnCallback(function ($req) use ($userDetails, $expectedResponse): PSR7Response {
            $this->assertSame($userDetails, $req->getAttribute(RequestAttribute::USER_DETAILS));
            return $expectedResponse;
        });

        $result = $this->makeMiddleware(userService: $userService)->process($request, $handler);

        $this->assertEquals($expectedResponse, $result);
        $this->assertSame($userDetails, $this->userDetailsHolder->get());
    }

    public function testProcessWhenIncompleteUserAndRouteAllowsIt(): void
    {
        $userDetails       = FixturesData::getUser();
        $userDetails->name = null;

        $userService = $this->createMock(Details::class);
        $userService->expects($this->once())->method('getUserDetails')->willReturn($userDetails);

        $route = $this->createStub(Route::class);
        $route->method('getOptions')->willReturn(['allowIncompleteUser' => true]);

        $routeResult = $this->createStub(RouteResult::class);
        $routeResult->method('getMatchedRoute')->willReturn($route);

        $request          = new ServerRequest()->withAttribute(RouteResult::class, $routeResult);
        $expectedResponse = new PSR7Response();

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->once())->method('handle')->willReturn($expectedResponse);

        $result = $this->makeMiddleware(userService: $userService)->process($request, $handler);

        $this->assertEquals($expectedResponse, $result);
    }

    public function testProcessWhenIncompleteUserRedirectsToAboutYou(): void
    {
        $userDetails       = FixturesData::getUser();
        $userDetails->name = null;

        $userService = $this->createMock(Details::class);
        $userService->expects($this->once())->method('getUserDetails')->willReturn($userDetails);

        $route = $this->createStub(Route::class);
        $route->method('getOptions')->willReturn([]);

        $routeResult = $this->createStub(RouteResult::class);
        $routeResult->method('getMatchedRoute')->willReturn($route);

        $request = new ServerRequest()->withAttribute(RouteResult::class, $routeResult);

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->never())->method('handle');

        $result = $this->makeMiddleware(userService: $userService)->process($request, $handler);

        $this->assertInstanceOf(RedirectResponse::class, $result);
        $this->assertSame('/user/about-you/new', $result->getHeaderLine('Location'));
    }

    public function testProcessWhenUserValidationFails(): void
    {
        $userDetails = $this->createStub(UserDataModel::class);

        $userDetails->method('getName')->willReturn(new Name(['first' => 'Test', 'last' => 'User']));
        $userDetails->method('toArray')->willReturn([
            'id'   => str_repeat('a', 32),
            'name' => 'invalid-string-not-array',
        ]);

        $userService = $this->createMock(Details::class);
        $userService->expects($this->once())->method('getUserDetails')->willReturn($userDetails);
        $authenticationService = $this->createMock(AuthenticationService::class);
        $authenticationService->method('getIdentity')->willReturn($this->createStub(User::class));
        $authenticationService->expects($this->once())->method('clearIdentity');

        $session = $this->createMock(SessionInterface::class);
        $session->expects($this->once())->method('clear');
        $session->expects($this->once())->method('regenerate');

        $route = $this->createStub(Route::class);
        $route->method('getOptions')->willReturn([]);

        $routeResult = $this->createStub(RouteResult::class);
        $routeResult->method('getMatchedRoute')->willReturn($route);

        $request = (new ServerRequest())
            ->withAttribute(RouteResult::class, $routeResult)
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $session);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')->with(
            'constructing User data from session failed',
            $this->callback(function ($ctx): bool {
                $this->assertArrayHasKey('exception', $ctx);
                $this->assertNotNull($ctx['exception']);
                return true;
            }),
        );

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->never())->method('handle');

        $result = $this->makeMiddleware(userService: $userService, authenticationService: $authenticationService, logger: $logger)->process($request, $handler);

        $this->assertInstanceOf(RedirectResponse::class, $result);
        $this->assertSame('/home/timeout', $result->getHeaderLine('Location'));
    }
}
