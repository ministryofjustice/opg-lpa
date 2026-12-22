<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Handler\LogoutHandler;
use App\Service\OneLogin\OneLoginSessionManager;
use App\Service\OneLogin\OneLoginSignOut;
use App\Service\OneLogin\RedirectUriBuilder;
use App\Service\OneLogin\SignedOutSubjects;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use MakeShared\Logging\MetricsLogger;
use Mezzio\Session\SessionInterface;
use Mezzio\Session\SessionMiddleware;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

use function time;

final class LogoutHandlerTest extends TestCase
{
    private const string DONE_URL             = 'https://www.gov.uk/done/lasting-power-of-attorney';
    private const string ID_TOKEN             = 'header.payload.sig';
    private const string ONE_LOGIN_LOGOUT_URL = 'https://oidc.example.com/logout?id_token_hint=header.payload.sig';
    private const string MOCK_REDIRECT_URI    = 'https://front.example.com/auth/redirect';

    private SessionInterface&Stub $session;
    private OneLoginSignOut&Stub $oneLoginSignOut;
    private MetricsLogger&Stub $metrics;

    protected function setUp(): void
    {
        $this->session         = $this->createStub(SessionInterface::class);
        $this->oneLoginSignOut = $this->createStub(OneLoginSignOut::class);
        $this->metrics         = $this->createStub(MetricsLogger::class);
    }

    private function createHandler(
        array $config = ['redirects' => ['logout' => self::DONE_URL]],
        ?OneLoginSignOut $oneLoginSignOut = null,
        ?MetricsLogger $metrics = null,
    ): LogoutHandler {
        return new LogoutHandler(
            $config,
            new OneLoginSessionManager($this->createStub(SignedOutSubjects::class), new NullLogger()),
            $oneLoginSignOut ?? $this->oneLoginSignOut,
            new RedirectUriBuilder('https://front.example.com'),
            $metrics ?? $this->metrics,
        );
    }

    private function createRequest(
        ?string $idToken = null,
        ?array $pendingLink = null,
        ?SessionInterface $session = null,
    ): ServerRequest {
        $session ??= $this->session;
        $session
            ->method('get')
            ->willReturnCallback(fn(string $key) => match ($key) {
                'onelogin_id_token'     => $idToken,
                'onelogin_pending_link' => $pendingLink,
                default                 => null,
            });

        return (new ServerRequest())
            ->withMethod('GET')
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $session);
    }

    public function testASignedInUserLoggingOutIsRecorded(): void
    {
        $this->session->method('has')->willReturnCallback(fn(string $key) => $key === 'identity');
        $metrics = $this->createMock(MetricsLogger::class);
        $metrics->expects($this->once())->method('userLoggedOut');

        $this->createHandler(metrics: $metrics)->handle($this->createRequest());
    }

    public function testLoggingOutWithoutAnIdentityIsNotRecorded(): void
    {
        $this->session->method('has')->willReturn(false);
        $metrics = $this->createMock(MetricsLogger::class);
        $metrics->expects($this->never())->method('userLoggedOut');

        $this->createHandler(metrics: $metrics)->handle($this->createRequest());
    }

    public function testSessionIsClearedAndRegenerated(): void
    {
        $session = $this->createMock(SessionInterface::class);
        $session->expects($this->once())->method('clear');
        $session->expects($this->once())->method('regenerate');

        $this->createHandler()->handle($this->createRequest(session: $session));
    }

    public function testPasswordUserIsRedirectedToConfiguredLogoutUrl(): void
    {
        $signOut = $this->createMock(OneLoginSignOut::class);
        $signOut
            ->expects($this->once())
            ->method('url')
            ->with(null, '/goodbye', self::MOCK_REDIRECT_URI)
            ->willReturn(null);

        $response = $this->createHandler(['redirects' => ['logout' => '/goodbye']], $signOut)->handle($this->createRequest());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/goodbye', $response->getHeaderLine('Location'));
    }

    public function testUserStillOnboardingIsSignedOutOfOneLoginWithThePendingLinksIdToken(): void
    {
        $signOut = $this->createMock(OneLoginSignOut::class);
        $signOut
            ->expects($this->once())
            ->method('url')
            ->with('pending.id.token', '/goodbye')
            ->willReturn('https://oidc.example.com/logout?id_token_hint=pending.id.token');

        $response = $this->createHandler(['redirects' => ['logout' => '/goodbye']], $signOut)->handle($this->createRequest(
            null,
            ['sub' => 'urn:fdc:gov.uk:2022:newuser', 'email' => 'new@example.com', 'idToken' => 'pending.id.token', 'signedInAt' => time()],
        ));

        $this->assertSame('https://oidc.example.com/logout?id_token_hint=pending.id.token', $response->getHeaderLine('Location'));
    }

    public function testASignedInUsersIdTokenIsUsedRatherThanALeftoverPendingLink(): void
    {
        $signOut = $this->createMock(OneLoginSignOut::class);
        $signOut
            ->expects($this->once())
            ->method('url')
            ->with('session.id.token', '/goodbye')
            ->willReturn(null);

        $this->createHandler(['redirects' => ['logout' => '/goodbye']], $signOut)->handle($this->createRequest(
            'session.id.token',
            ['sub' => 'urn:fdc:gov.uk:2022:newuser', 'email' => 'new@example.com', 'idToken' => 'pending.id.token', 'signedInAt' => time()],
        ));
    }

    public function testRedirectsToRootAndSkipsOneLoginWhenNoConfiguredUrl(): void
    {
        $signOut = $this->createMock(OneLoginSignOut::class);
        $signOut->expects($this->never())->method('url');

        $response = $this->createHandler([], $signOut)->handle($this->createRequest(self::ID_TOKEN));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/', $response->getHeaderLine('Location'));
    }

    public function testHandlesNullSessionGracefully(): void
    {
        $signOut = $this->createMock(OneLoginSignOut::class);
        $signOut->expects($this->once())->method('url')->with(null, self::DONE_URL, self::MOCK_REDIRECT_URI)->willReturn(null);

        $request = (new ServerRequest())
            ->withMethod('GET')
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, null);

        $response = $this->createHandler(oneLoginSignOut: $signOut)->handle($request);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(self::DONE_URL, $response->getHeaderLine('Location'));
    }

    public function testOneLoginUserIsSignedOutLocallyThenSentToOneLogin(): void
    {
        $calls = [];

        $this->session->method('clear')->willReturnCallback(function () use (&$calls): void {
            $calls[] = 'clear';
        });

        $signOut = $this->createMock(OneLoginSignOut::class);
        $signOut
            ->expects($this->once())
            ->method('url')
            ->with(self::ID_TOKEN, self::DONE_URL, self::MOCK_REDIRECT_URI)
            ->willReturnCallback(function () use (&$calls): string {
                $calls[] = 'url';

                return self::ONE_LOGIN_LOGOUT_URL;
            });

        $response = $this->createHandler(oneLoginSignOut: $signOut)->handle($this->createRequest(self::ID_TOKEN));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(self::ONE_LOGIN_LOGOUT_URL, $response->getHeaderLine('Location'));
        $this->assertSame(['clear', 'url'], $calls);
    }

    public function testFallsBackToConfiguredLogoutUrlWhenOneLoginUrlIsUnavailable(): void
    {
        $this->oneLoginSignOut->method('url')->willReturn(null);

        $response = $this->createHandler()->handle($this->createRequest(self::ID_TOKEN));

        $this->assertSame(self::DONE_URL, $response->getHeaderLine('Location'));
    }
}
