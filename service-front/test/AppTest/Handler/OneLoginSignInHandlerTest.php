<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Handler\OneLoginSignInHandler;
use App\Service\OneLogin\OneLoginService;
use App\Service\OneLogin\RedirectUriBuilder;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Diactoros\Uri;
use Mezzio\Session\SessionInterface;
use Mezzio\Session\SessionMiddleware;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class OneLoginSignInHandlerTest extends TestCase
{
    private OneLoginService&Stub $oneLoginService;
    private SessionInterface&Stub $session;
    private OneLoginSignInHandler $handler;

    protected function setUp(): void
    {
        $this->oneLoginService    = $this->createStub(OneLoginService::class);
        $this->session            = $this->createStub(SessionInterface::class);
        $redirectUriBuilder = new RedirectUriBuilder();
        $this->handler            = new OneLoginSignInHandler($this->oneLoginService, $redirectUriBuilder);
    }

    private function buildRequest(
        string $scheme = 'https',
        string $host = 'localhost:7002',
        ?SessionInterface $session = null
    ): ServerRequest {
        return (new ServerRequest())
            ->withUri(new Uri($scheme . '://' . $host . '/auth/onelogin'))
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $session ?? $this->session);
    }

    public function testAlreadySignedInUserIsRedirectedWithoutStartingAuthentication(): void
    {
        $oneLoginService = $this->createMock(OneLoginService::class);
        $session = $this->createMock(SessionInterface::class);
        $handler = new OneLoginSignInHandler($oneLoginService, new RedirectUriBuilder());

        $session->expects($this->atLeastOnce())->method('has')->with('identity')->willReturn(true);

        $oneLoginService->expects($this->never())->method('start');
        $session->expects($this->never())->method('set');

        $response = $handler->handle($this->buildRequest(session: $session));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/user/dashboard', $response->getHeaderLine('Location'));
    }

    public function testHandleRedirectsToServiceUrl(): void
    {
        $authUrl = 'https://auth.example.com/authorize?state=abc&nonce=def';

        $oneLoginService = $this->createMock(OneLoginService::class);
        $session = $this->createMock(SessionInterface::class);
        $handler = new OneLoginSignInHandler($oneLoginService, new RedirectUriBuilder());

        $oneLoginService
            ->expects($this->once())
            ->method('start')
            ->willReturn(['state' => 'abc', 'nonce' => 'def', 'codeVerifier' => 'ghi', 'url' => $authUrl]);

        $session
            ->expects($this->once())
            ->method('set')
            ->with('onelogin_auth', $this->callback(function (array $data): bool {
                return $data['state'] === 'abc'
                    && $data['nonce'] === 'def'
                    && str_ends_with($data['redirect_uri'], '/auth/redirect');
            }));

        $response = $handler->handle($this->buildRequest(session: $session));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame($authUrl, $response->getHeaderLine('Location'));
    }

    public function testHandlePassesCorrectRedirectUriDerivedFromRequest(): void
    {
        $capturedRedirectUri = null;

        $this->oneLoginService
            ->method('start')
            ->willReturnCallback(function (string $redirectUri) use (&$capturedRedirectUri) {
                $capturedRedirectUri = $redirectUri;
                return ['state' => 'x', 'nonce' => 'y', 'codeVerifier' => 'z', 'url' => 'https://auth.example.com'];
            });

        $this->session->method('set');

        $this->handler->handle($this->buildRequest('https', 'localhost:7002'));

        $this->assertSame('https://localhost:7002/auth/redirect', $capturedRedirectUri);
    }

    public function testRedirectUriIsPersistentInSession(): void
    {
        $this->oneLoginService
            ->method('start')
            ->willReturn(['state' => 'x', 'nonce' => 'y', 'codeVerifier' => 'z', 'url' => 'https://auth.example.com']);

        $sessionData = null;
        $this->session
            ->method('set')
            ->willReturnCallback(function (string $key, mixed $value) use (&$sessionData): void {
                if ($key === 'onelogin_auth') {
                    $sessionData = $value;
                }
            });

        $this->handler->handle($this->buildRequest('https', 'myservice.example.com'));

        $this->assertIsArray($sessionData);
        $this->assertSame('https://myservice.example.com/auth/redirect', $sessionData['redirect_uri']);
    }

    public function testSessionReceivesExactStateNonceAndCodeVerifierUnderOneloginAuthKey(): void
    {
        $state        = 'state-abc-123';
        $nonce        = 'nonce-xyz-456';
        $codeVerifier = 'verifier-789';

        $oneLoginService = $this->createStub(OneLoginService::class);
        $session = $this->createMock(SessionInterface::class);
        $handler = new OneLoginSignInHandler($oneLoginService, new RedirectUriBuilder());

        $oneLoginService
            ->method('start')
            ->willReturn([
                'state'        => $state,
                'nonce'        => $nonce,
                'codeVerifier' => $codeVerifier,
                'url'          => 'https://auth.example.com',
            ]);

        $session
            ->expects($this->once())
            ->method('set')
            ->with('onelogin_auth', $this->callback(function (array $data) use ($state, $nonce, $codeVerifier): bool {
                $this->assertSame($state, $data['state']);
                $this->assertSame($nonce, $data['nonce']);
                $this->assertSame($codeVerifier, $data['code_verifier']);
                return true;
            }));

        $handler->handle($this->buildRequest(session: $session));
    }

    public function testConfiguredBaseUrlOverridesRequestUri(): void
    {
        $builder = new RedirectUriBuilder('https://production.example.gov.uk');
        $handler = new OneLoginSignInHandler($this->oneLoginService, $builder);

        $capturedRedirectUri = null;
        $this->oneLoginService
            ->method('start')
            ->willReturnCallback(function (string $redirectUri) use (&$capturedRedirectUri) {
                $capturedRedirectUri = $redirectUri;
                return ['state' => 'x', 'nonce' => 'y', 'codeVerifier' => 'z', 'url' => 'https://auth.example.com'];
            });

        $this->session->method('set');

        $handler->handle($this->buildRequest('http', 'localhost:7002'));

        $this->assertSame('https://production.example.gov.uk/auth/redirect', $capturedRedirectUri);
    }
}
