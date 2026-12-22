<?php

declare(strict_types=1);

namespace AppTest\Middleware;

use App\Middleware\IdentityTokenRefreshMiddleware;
use App\Storage\MezzioSessionStorage;
use App\Service\ApiClient\Client as ApiClient;
use App\Service\ApiClient\Exception\ApiException;
use App\Authentication\AuthenticationService;
use App\Model\Service\Authentication\Identity\User as Identity;
use App\Service\UserDetails as UserService;
use DateTime;
use Laminas\Diactoros\Response;
use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\ServerRequest;
use Mezzio\Session\SessionInterface;
use Mezzio\Session\SessionMiddleware;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

final class IdentityTokenRefreshMiddlewareTest extends TestCase
{
    private AuthenticationService&Stub $authService;
    private UserService&Stub $userService;
    private MezzioSessionStorage&Stub $storage;
    private ApiClient&Stub $apiClient;
    private SessionInterface&Stub $session;
    private IdentityTokenRefreshMiddleware $middleware;

    protected function setUp(): void
    {
        $this->buildFixtures();
    }

    /** @param list<string> $mocks properties that need expectations in the calling test */
    private function buildFixtures(array $mocks = []): void
    {
        $this->authService = in_array('authService', $mocks, true)
            ? $this->createMock(AuthenticationService::class)
            : $this->createStub(AuthenticationService::class);
        $this->userService = in_array('userService', $mocks, true)
            ? $this->createMock(UserService::class)
            : $this->createStub(UserService::class);
        $this->storage = in_array('storage', $mocks, true)
            ? $this->createMock(MezzioSessionStorage::class)
            : $this->createStub(MezzioSessionStorage::class);
        $this->apiClient = in_array('apiClient', $mocks, true)
            ? $this->createMock(ApiClient::class)
            : $this->createStub(ApiClient::class);
        $this->session = in_array('session', $mocks, true)
            ? $this->createMock(SessionInterface::class)
            : $this->createStub(SessionInterface::class);

        $this->middleware = new IdentityTokenRefreshMiddleware(
            $this->authService,
            $this->userService,
            $this->storage,
            $this->apiClient,
            $this->createStub(LoggerInterface::class),
        );
    }

    private function makeHandler(): RequestHandlerInterface
    {
        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn(new Response());
        return $handler;
    }

    private function makeIdentity(string $token = 'test-token'): Identity
    {
        return new Identity('user-123', $token, 3600, new DateTime());
    }

    private function makeRequestWithSession(string $uri = 'https://example.com/dashboard'): ServerRequest
    {
        return (new ServerRequest(uri: $uri))
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $this->session);
    }

    public static function skipProvider(): array
    {
        return [
            ['https://example.com/health-check'],
            ['https://example.com/health-check/dependencies'],
            ['https://example.com/health-check/service'],
        ];
    }

    #[DataProvider('skipProvider')]
    public function testSkipsRefreshForPingsAndHealthChecks(string $uri): void
    {
        $this->buildFixtures(['authService', 'storage']);
        $this->authService->expects($this->never())->method('getIdentity');
        $this->storage->expects($this->never())->method('setSession');

        $request = new ServerRequest(uri: $uri);
        $this->middleware->process($request, $this->makeHandler());
    }

    public function testSetsSessionOnStorageAndPropagatesToken(): void
    {
        $this->buildFixtures(['storage', 'apiClient']);
        $identity = $this->makeIdentity();

        $this->storage->expects($this->once())->method('setSession')->with($this->session);
        $this->storage->expects($this->once())->method('read')->willReturn($identity);
        $this->apiClient->expects($this->once())->method('updateToken')->with('test-token');
        $this->authService->method('getIdentity')->willReturn(null);

        $this->middleware->process($this->makeRequestWithSession(), $this->makeHandler());
    }

    public function testDoesNothingWhenNoIdentityAfterRefresh(): void
    {
        $this->buildFixtures(['authService', 'userService']);
        $this->storage->method('read')->willReturn(null);
        $this->authService->expects($this->once())->method('getIdentity')->willReturn(null);
        $this->userService->expects($this->never())->method('getTokenInfo');

        $this->middleware->process($this->makeRequestWithSession(), $this->makeHandler());
    }

    public function testSkipsTokenUpdateForSessionStatePath(): void
    {
        $this->buildFixtures(['authService', 'userService']);
        $this->storage->method('read')->willReturn(null);
        $this->authService->expects($this->once())->method('getIdentity')->willReturn(null);
        $this->userService->expects($this->never())->method('getTokenInfo');

        $request = $this->makeRequestWithSession('https://example.com/session-state');
        $this->middleware->process($request, $this->makeHandler());
    }

    public function testUpdatesTokenExpiryOnSuccess(): void
    {
        $this->buildFixtures(['authService', 'userService', 'storage']);
        $identity = $this->makeIdentity();

        $this->storage->method('read')->willReturn($identity);
        $this->authService->expects($this->once())->method('getIdentity')->willReturn($identity);
        $this->userService->expects($this->once())
            ->method('getTokenInfo')
            ->with('test-token')
            ->willReturn(['success' => true, 'expiresIn' => 1800, 'failureCode' => null]);

        $this->authService->expects($this->never())->method('clearIdentity');
        $this->storage->expects($this->once())->method('write')->with($identity);

        $this->middleware->process($this->makeRequestWithSession(), $this->makeHandler());

        $this->assertNotNull($identity->tokenExpiresAt());
    }

    public function testClearsIdentityOnNonSuccessResponse(): void
    {
        $this->buildFixtures(['authService', 'userService', 'session']);
        $identity = $this->makeIdentity();

        $this->storage->method('read')->willReturn($identity);
        $this->authService->expects($this->once())->method('getIdentity')->willReturn($identity);
        $this->userService->expects($this->once())
            ->method('getTokenInfo')
            ->willReturn(['success' => false, 'expiresIn' => null, 'failureCode' => 401]);

        $this->authService->expects($this->once())->method('clearIdentity');
        $this->session->expects($this->never())->method('set');

        $this->middleware->process($this->makeRequestWithSession(), $this->makeHandler());
    }

    public function testRecordsFailureCodeInSessionOn500(): void
    {
        $this->buildFixtures(['authService', 'userService', 'session']);
        $identity = $this->makeIdentity();

        $this->storage->method('read')->willReturn($identity);
        $this->authService->expects($this->once())->method('getIdentity')->willReturn($identity);
        $this->userService->expects($this->once())
            ->method('getTokenInfo')
            ->willReturn(['success' => false, 'expiresIn' => null, 'failureCode' => 503]);

        $this->authService->expects($this->once())->method('clearIdentity');

        $this->session->expects($this->once())
            ->method('set')
            ->with(IdentityTokenRefreshMiddleware::SESSION_KEY_AUTH_FAILURE_CODE, 503);

        $this->middleware->process($this->makeRequestWithSession(), $this->makeHandler());
    }

    public function testDoesNotSetSessionKeyWhenFailureCodeBelow500(): void
    {
        $this->buildFixtures(['session']);
        $identity = $this->makeIdentity();

        $this->storage->method('read')->willReturn($identity);
        $this->authService->method('getIdentity')->willReturn($identity);
        $this->userService->method('getTokenInfo')
            ->willReturn(['success' => false, 'expiresIn' => null, 'failureCode' => 401]);

        $this->session->expects($this->never())->method('set');

        $this->middleware->process($this->makeRequestWithSession(), $this->makeHandler());
    }

    public function testClearsIdentityOnApiException(): void
    {
        $this->buildFixtures(['authService', 'userService']);
        $identity = $this->makeIdentity();

        $this->storage->method('read')->willReturn($identity);
        $this->authService->expects($this->once())->method('getIdentity')->willReturn($identity);
        $this->userService->expects($this->once())
            ->method('getTokenInfo')
            ->willThrowException(new ApiException(new EmptyResponse(500)));

        $this->authService->expects($this->once())->method('clearIdentity');

        $this->middleware->process($this->makeRequestWithSession(), $this->makeHandler());
    }

    public function testPassesThroughResponseFromHandler(): void
    {
        $this->storage->method('read')->willReturn(null);
        $this->authService->method('getIdentity')->willReturn(null);

        $expectedResponse = new Response();
        $request = $this->makeRequestWithSession();

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->once())->method('handle')->with($request)->willReturn($expectedResponse);

        $response = $this->middleware->process($request, $handler);

        $this->assertSame($expectedResponse, $response);
    }
}
