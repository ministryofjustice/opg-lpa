<?php

declare(strict_types=1);

namespace AppTest\Middleware;

use App\Middleware\AuthenticationMiddleware;
use App\Middleware\IdentityTokenRefreshMiddleware;
use App\Middleware\RequestAttribute;
use App\Authentication\AuthenticationService;
use App\Model\Service\Authentication\Identity\User;
use App\Service\OneLogin\OneLoginSessionManager;
use App\Service\OneLogin\OneLoginSignOut;
use App\Service\OneLogin\RedirectUriBuilder;
use App\Service\OneLogin\SignedOutSubjects;
use DateTime;
use Laminas\Diactoros\Response as PSR7Response;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Mezzio\Router\Route;
use Mezzio\Router\RouteResult;
use Mezzio\Session\SessionInterface;
use Mezzio\Session\SessionMiddleware;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class AuthenticationMiddlewareTest extends TestCase
{
    private AuthenticationService&Stub $authenticationService;
    private LoggerInterface&Stub $logger;
    private OneLoginSignOut&Stub $oneLoginSignOut;
    private AuthenticationMiddleware $middleware;

    private const string ID_TOKEN = 'header.payload.sig';
    private const string ONE_LOGIN_LOGOUT_URL = 'https://oidc.example.com/logout?id_token_hint=header.payload.sig';

    protected function setUp(): void
    {
        $this->authenticationService = $this->createStub(AuthenticationService::class);
        $this->logger = $this->createStub(LoggerInterface::class);
        $this->oneLoginSignOut = $this->createStub(OneLoginSignOut::class);

        $this->middleware = $this->buildMiddleware();
    }

    private function buildMiddleware(
        ?AuthenticationService $authenticationService = null,
        ?LoggerInterface $logger = null,
        ?OneLoginSignOut $oneLoginSignOut = null
    ): AuthenticationMiddleware {
        return new AuthenticationMiddleware(
            $authenticationService ?? $this->authenticationService,
            $logger ?? $this->logger,
            new OneLoginSessionManager($this->createStub(SignedOutSubjects::class), new NullLogger()),
            $oneLoginSignOut ?? $this->oneLoginSignOut,
            new RedirectUriBuilder('https://front.example.com'),
        );
    }

    private function stubMiddleware(): MiddlewareInterface
    {
        return new class implements MiddlewareInterface {
            public function process(
                ServerRequestInterface $request,
                RequestHandlerInterface $handler
            ): ResponseInterface {
                return $handler->handle($request);
            }
        };
    }

    private function makeRouteResult(string $routeName, array $options = []): RouteResult
    {
        $route = new Route('/' . $routeName, $this->stubMiddleware(), null, $routeName);
        $route->setOptions($options);
        return RouteResult::fromRoute($route, []);
    }

    public function testProcessWhenNoRoute(): void
    {
        $request = new ServerRequest();
        $expectedResponse = new PSR7Response();

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->once())->method('handle')->with($request)->willReturn($expectedResponse);

        $result = $this->middleware->process($request, $handler);

        $this->assertSame($expectedResponse, $result);
    }

    public function testProcessWhenRouteDoesNotRequireAuth(): void
    {
        $routeResult = $this->makeRouteResult('application.login', ['unauthenticated_route' => true]);
        $request = new ServerRequest()->withAttribute(RouteResult::class, $routeResult);
        $expectedResponse = new PSR7Response();

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->once())->method('handle')->willReturn($expectedResponse);

        $result = $this->middleware->process($request, $handler);

        $this->assertEquals($expectedResponse, $result);
    }

    public function testProcessWhenUserIsAuthenticated(): void
    {
        $authenticationService = $this->createMock(AuthenticationService::class);
        $middleware = $this->buildMiddleware(authenticationService: $authenticationService);
        $identity = new User('user-1', 'token', 10000, new DateTime('2001-01-01'));

        $authenticationService->expects($this->once())->method('getIdentity')->willReturn($identity);

        $routeResult = $this->makeRouteResult('user/dashboard', ['requires_auth' => true]);
        $request = new ServerRequest()->withAttribute(RouteResult::class, $routeResult);
        $expectedResponse = new PSR7Response();

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->once())
            ->method('handle')
            ->willReturnCallback(function ($req) use ($expectedResponse, $identity): PSR7Response {
                $this->assertSame($identity, $req->getAttribute(RequestAttribute::IDENTITY));
                $this->assertIsInt($req->getAttribute('secondsUntilSessionExpires'));
                return $expectedResponse;
            });

        $result = $middleware->process($request, $handler);

        $this->assertEquals($expectedResponse, $result);
    }

    public static function unauthenticatedDataProvider(): array
    {
        return [
            'timeout - lpa route stores pre-auth url' => [
                'routeName' => 'lpa/view-docs',
                'requestPath' => '/lpa/12345678/view-docs',
                'authFailureCode' => null,
                'expectedState' => 'timeout',
                'shouldSetPreAuthUrl' => true,
            ],
            'internal system error' => [
                'routeName' => 'lpa/view-docs',
                'requestPath' => '/lpa/12345678/view-docs',
                'authFailureCode' => 503,
                'expectedState' => 'internal-system-error',
                'shouldSetPreAuthUrl' => true,
            ],
            'user delete route does not store url' => [
                'routeName' => 'user/delete',
                'requestPath' => '/user/delete',
                'authFailureCode' => null,
                'expectedState' => 'timeout',
                'shouldSetPreAuthUrl' => false,
            ],
            'user dashboard route does not store url' => [
                'routeName' => 'user/dashboard/settings',
                'requestPath' => '/user/dashboard/settings',
                'authFailureCode' => null,
                'expectedState' => 'timeout',
                'shouldSetPreAuthUrl' => false,
            ],
        ];
    }

    #[DataProvider('unauthenticatedDataProvider')]
    public function testProcessWhenUnauthenticated(
        string $routeName,
        string $requestPath,
        ?int $authFailureCode,
        string $expectedState,
        bool $shouldSetPreAuthUrl
    ): void {
        $authenticationService = $this->createMock(AuthenticationService::class);
        $middleware = $this->buildMiddleware(authenticationService: $authenticationService);
        $authenticationService->expects($this->once())->method('getIdentity')->willReturn(null);

        $session = $this->createMock(SessionInterface::class);

        if ($shouldSetPreAuthUrl) {
            $session->expects($this->once())
                ->method('set')
                ->with('pre_auth_request_url', $requestPath);
        } else {
            $session->expects($this->never())->method('set');
        }

        $session->method('get')->willReturnCallback(
            fn(string $key) => $key === IdentityTokenRefreshMiddleware::SESSION_KEY_AUTH_FAILURE_CODE ? $authFailureCode : null
        );

        $routeResult = $this->makeRouteResult($routeName);
        $request = new ServerRequest(uri: $requestPath)
            ->withAttribute(RouteResult::class, $routeResult)
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $session);

        $expectedUrl = '/home/' . $expectedState;

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->never())->method('handle');

        $result = $middleware->process($request, $handler);

        $this->assertInstanceOf(RedirectResponse::class, $result);
        $this->assertSame($expectedUrl, $result->getHeaderLine('Location'));
    }

    #[DataProvider('hostilePathDataProvider')]
    public function testStoredPreAuthUrlIsAlwaysSameSite(string $requestPath, ?string $expected): void
    {
        $authenticationService = $this->createMock(AuthenticationService::class);
        $middleware = $this->buildMiddleware(authenticationService: $authenticationService);
        $authenticationService->expects($this->once())->method('getIdentity')->willReturn(null);

        $stored  = [];
        $cleared = [];

        $session = $this->createStub(SessionInterface::class);
        $session->method('set')->willReturnCallback(
            function (string $key, mixed $value) use (&$stored): void {
                $stored[$key] = $value;
            }
        );
        $session->method('unset')->willReturnCallback(
            function (string $key) use (&$cleared): void {
                $cleared[] = $key;
            }
        );
        $session->method('get')->willReturn(null);

        $request = new ServerRequest(uri: $requestPath)
            ->withAttribute(RouteResult::class, RouteResult::fromRouteFailure(Route::HTTP_METHOD_ANY))
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $session);


        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->never())->method('handle');

        $middleware->process($request, $handler);

        $key = AuthenticationMiddleware::SESSION_KEY_PRE_AUTH_URL;

        $this->assertSame($expected, $stored[$key] ?? null);

        if ($expected === null) {
            $this->assertContains($key, $cleared, 'A rejected path must clear any earlier destination');
        }
    }

    /**
     * @return array<string, array{0: string, 1: ?string}>
     */
    public static function hostilePathDataProvider(): array
    {
        return [
            'protocol relative'   => ['//evil.example/', '/'],
            'backslash authority' => ['/\\evil.example', '/%5Cevil.example'],
            'absolute url'        => ['https://evil.example/x', '/x'],
            'crlf injection'      => ["/user/dashboard\r\nX-Injected: 1", '/user/dashboard__X-Injected:%201'],
            'fragment'            => ['/user/dashboard#x', '/user/dashboard'],
        ];
    }

    public function testLegitimateDeepLinkIsStored(): void
    {
        $authenticationService = $this->createMock(AuthenticationService::class);
        $logger = $this->createMock(LoggerInterface::class);
        $middleware = $this->buildMiddleware(authenticationService: $authenticationService, logger: $logger);
        $authenticationService->expects($this->once())->method('getIdentity')->willReturn(null);

        $session = $this->createMock(SessionInterface::class);
        $session->expects($this->once())
            ->method('set')
            ->with(AuthenticationMiddleware::SESSION_KEY_PRE_AUTH_URL, '/lpa/12345678/checkout');
        $session->method('get')->willReturn(null);

        $logger->expects($this->never())->method('warning');

        $request = new ServerRequest(uri: '/lpa/12345678/checkout')
            ->withAttribute(RouteResult::class, $this->makeRouteResult('lpa/checkout'))
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $session);


        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->never())->method('handle');

        $middleware->process($request, $handler);
    }

    /**
     * @param array<string, mixed> $stored
     * @param list<string> $unset receives every key the middleware unsets
     */
    private function unauthenticatedRequest(array $stored, array &$unset, bool $isXhr = false): ServerRequest
    {
        $this->authenticationService->method('getIdentity')->willReturn(null);

        $session = $this->createStub(SessionInterface::class);
        $session->method('get')->willReturnCallback(fn(string $key) => $stored[$key] ?? null);
        $session->method('unset')->willReturnCallback(function (string $key) use (&$unset): void {
            $unset[] = $key;
        });


        $request = new ServerRequest(uri: '/lpa/12345678/checkout')
            ->withAttribute(RouteResult::class, $this->makeRouteResult('lpa/checkout'))
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $session);

        return $isXhr ? $request->withHeader('X-Requested-With', 'XMLHttpRequest') : $request;
    }

    public function testTimedOutOneLoginUserIsSentToOneLoginLogoutAndBackToTheTimeoutPage(): void
    {
        $oneLoginSignOut = $this->createMock(OneLoginSignOut::class);
        $middleware = $this->buildMiddleware(oneLoginSignOut: $oneLoginSignOut);
        $unset   = [];
        $request = $this->unauthenticatedRequest(['onelogin_id_token' => self::ID_TOKEN], $unset);

        $oneLoginSignOut
            ->expects($this->once())
            ->method('url')
            ->with(
                self::ID_TOKEN,
                'https://front.example.com/home/timeout',
                'https://front.example.com/auth/redirect',
            )
            ->willReturn(self::ONE_LOGIN_LOGOUT_URL);

        $result = $middleware->process($request, $this->createStub(RequestHandlerInterface::class));

        $this->assertInstanceOf(RedirectResponse::class, $result);
        $this->assertSame(self::ONE_LOGIN_LOGOUT_URL, $result->getHeaderLine('Location'));
        $this->assertSame(['onelogin_id_token'], $unset, 'Only the ID token is removed, so the deep link survives');
    }

    public function testTimedOutUserKeepsTheIdTokenWhenOneLoginUrlIsUnavailable(): void
    {
        $unset   = [];
        $request = $this->unauthenticatedRequest(['onelogin_id_token' => self::ID_TOKEN], $unset);

        $this->oneLoginSignOut->method('url')->willReturn(null);

        $result = $this->middleware->process($request, $this->createStub(RequestHandlerInterface::class));

        $this->assertSame('/home/timeout', $result->getHeaderLine('Location'));
        $this->assertSame([], $unset, 'The ID token is kept so a later sign-out can still end the One Login session');
    }

    public function testTimedOutBackgroundRequestLeavesTheIdTokenForTheNextPageLoad(): void
    {
        $oneLoginSignOut = $this->createMock(OneLoginSignOut::class);
        $middleware = $this->buildMiddleware(oneLoginSignOut: $oneLoginSignOut);
        $unset   = [];
        $request = $this->unauthenticatedRequest(['onelogin_id_token' => self::ID_TOKEN], $unset, isXhr: true);

        $oneLoginSignOut->expects($this->never())->method('url');

        $result = $middleware->process($request, $this->createStub(RequestHandlerInterface::class));

        $this->assertSame('/home/timeout', $result->getHeaderLine('Location'));
        $this->assertSame([], $unset);
    }

    public function testTimedOutPasswordUserGoesStraightToTheTimeoutPage(): void
    {
        $oneLoginSignOut = $this->createMock(OneLoginSignOut::class);
        $middleware = $this->buildMiddleware(oneLoginSignOut: $oneLoginSignOut);
        $unset   = [];
        $request = $this->unauthenticatedRequest([], $unset);

        $oneLoginSignOut->expects($this->never())->method('url');

        $result = $middleware->process($request, $this->createStub(RequestHandlerInterface::class));

        $this->assertSame('/home/timeout', $result->getHeaderLine('Location'));
        $this->assertSame([], $unset);
    }

    public function testInternalSystemErrorDoesNotGoThroughOneLogin(): void
    {
        $oneLoginSignOut = $this->createMock(OneLoginSignOut::class);
        $middleware = $this->buildMiddleware(oneLoginSignOut: $oneLoginSignOut);
        $unset   = [];
        $request = $this->unauthenticatedRequest([
            'onelogin_id_token'                                           => self::ID_TOKEN,
            IdentityTokenRefreshMiddleware::SESSION_KEY_AUTH_FAILURE_CODE => 503,
        ], $unset);

        $oneLoginSignOut->expects($this->never())->method('url');

        $result = $middleware->process($request, $this->createStub(RequestHandlerInterface::class));

        $this->assertSame('/home/internal-system-error', $result->getHeaderLine('Location'));
        $this->assertSame([], $unset);
    }

    /**
     * @return array<string, array{bool, bool, bool}>
     */
    public static function oneLoginOnboardingProvider(): array
    {
        return [
            'onboarding user on a route that allows it' => [true, true, true],
            'no pending One Login link'                  => [true, false, false],
            'route does not allow onboarding users'      => [false, true, false],
        ];
    }

    #[DataProvider('oneLoginOnboardingProvider')]
    public function testARouteCanBeOpenedToOneLoginUsersStillOnboarding(
        bool $routeAllowsOnboarding,
        bool $hasPendingLink,
        bool $allowed,
    ): void {
        $this->authenticationService->method('getIdentity')->willReturn(null);

        $session = $this->createStub(SessionInterface::class);
        $session->method('get')->willReturnCallback(
            fn (string $key) => $hasPendingLink && $key === 'onelogin_pending_link'
                ? ['sub' => 'urn:fdc:gov.uk:2022:newuser', 'email' => 'new@example.com', 'idToken' => self::ID_TOKEN, 'signedInAt' => time()]
                : null,
        );

        $routeResult = $this->makeRouteResult('postcode', $routeAllowsOnboarding ? ['allowOneLoginOnboarding' => true] : []);
        $request = new ServerRequest(uri: '/address-lookup')
            ->withAttribute(RouteResult::class, $routeResult)
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $session);


        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($allowed ? $this->once() : $this->never())->method('handle')->willReturn(new PSR7Response());

        $result = $this->middleware->process($request, $handler);

        $this->assertSame($allowed, !$result instanceof RedirectResponse);
    }
}
