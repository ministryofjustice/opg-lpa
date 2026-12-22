<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Handler\OneLoginCallbackHandler;
use App\Service\OneLogin\OneLoginService;
use App\Service\OneLogin\OneLoginSessionManager;
use App\Service\OneLogin\SignedOutSubjects;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Diactoros\Uri;
use Mezzio\Session\SessionInterface;
use Mezzio\Session\SessionMiddleware;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use MakeShared\Logging\MetricsLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

final class OneLoginCallbackHandlerTest extends TestCase
{
    private TemplateRendererInterface&Stub $renderer;
    private OneLoginService&Stub $oneLoginService;
    private LoggerInterface&Stub $logger;
    private MetricsLogger&Stub $metrics;
    private SessionInterface&Stub $session;
    private OneLoginCallbackHandler $handler;

    private const array VALID_SESSION = [
        'state'         => 'valid-state-abc',
        'nonce'         => 'valid-nonce-xyz',
        'code_verifier' => 'valid-code-verifier',
        'redirect_uri'  => 'https://service.example.com/auth/redirect',
    ];

    private const array LINKED_RESULT = [
        'linked'     => true,
        'sub'        => 'urn:fdc:gov.uk:2022:abc123',
        'email'      => 'user@example.com',
        'idToken'    => 'linked.id.token',
        'signedInAt' => 1791280000,
        'identity'   => [
            'userId'         => 'user-id-1',
            'token'          => 'tok-abc',
            'tokenExpiresAt' => '2030-01-01T00:00:00+00:00',
            'lastLogin'      => '2025-01-01T00:00:00+00:00',
            'sharedSpaceId'  => 'shared-space-9',
        ],
    ];

    private const array UNLINKED_RESULT = [
        'linked'     => false,
        'sub'        => 'urn:fdc:gov.uk:2022:newuser',
        'email'      => 'newuser@example.com',
        'idToken'    => 'unlinked.id.token',
        'signedInAt' => 1791280000,
    ];

    protected function setUp(): void
    {
        $this->renderer        = $this->createStub(TemplateRendererInterface::class);
        $this->oneLoginService = $this->createStub(OneLoginService::class);
        $this->logger          = $this->createStub(LoggerInterface::class);
        $this->metrics         = $this->createStub(MetricsLogger::class);
        $this->session         = $this->createStub(SessionInterface::class);
        $this->handler         = $this->createHandler();
    }

    private function createHandler(
        ?TemplateRendererInterface $renderer = null,
        ?OneLoginService $oneLoginService = null,
        ?LoggerInterface $logger = null,
        ?MetricsLogger $metrics = null,
    ): OneLoginCallbackHandler {
        return new OneLoginCallbackHandler(
            $renderer ?? $this->renderer,
            $oneLoginService ?? $this->oneLoginService,
            new OneLoginSessionManager($this->createStub(SignedOutSubjects::class), new NullLogger()),
            $logger ?? $this->logger,
            $metrics ?? $this->metrics,
        );
    }

    private function buildRequest(
        string $queryString = 'code=authcode&state=valid-state-abc',
        ?array $sessionData = null,
    ): ServerRequest {
        $queryParams = [];
        parse_str($queryString, $queryParams);

        $this->session
            ->method('has')
            ->willReturnCallback(
                fn(string $key): bool => ($sessionData !== null && array_key_exists($key, $sessionData))
            );

        $this->session
            ->method('get')
            ->willReturnCallback(
                fn(string $key) => $sessionData[$key] ?? null
            );

        return (new ServerRequest())
            ->withUri(new Uri('https://service.example.com/auth/redirect?' . $queryString))
            ->withQueryParams($queryParams)
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $this->session);
    }

    // ─── Provider error path ───────────────────────────────────────────────

    public function testProviderErrorParameterLogsAndRendersError(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $metrics = $this->createMock(MetricsLogger::class);
        $metrics->expects($this->once())->method('userFailedToLogin')->with('provider_error', ['error' => 'access_denied', 'error_description' => 'User denied']);

        $renderer
            ->expects($this->once())
            ->method('render')
            ->with('application/general/auth/onelogin-error.twig', $this->arrayHasKey('errorType'))
            ->willReturn('<html>error</html>');

        $request = (new ServerRequest())
            ->withUri(new Uri('https://service.example.com/auth/redirect?error=access_denied&error_description=User+denied'))
            ->withQueryParams(['error' => 'access_denied', 'error_description' => 'User denied'])
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $this->session);

        $response = $this->createHandler(renderer: $renderer, metrics: $metrics)->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(400, $response->getStatusCode());
    }

    /**
     * The error page words each One Login error itself: unauthorized_client is a problem on our
     * side, so it points to support rather than offering another sign-in.
     */
    public static function providerErrors(): array
    {
        return [
            'user cancelled'     => ['access_denied'],
            'client not allowed' => ['unauthorized_client'],
            'anything else'      => ['temporarily_unavailable'],
        ];
    }

    #[DataProvider('providerErrors')]
    public function testProviderErrorIsPassedToTheErrorPageWithoutCallingTheApi(string $error): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $oneLoginService = $this->createMock(OneLoginService::class);
        $oneLoginService->expects($this->never())->method('callback');

        $renderer
            ->expects($this->once())
            ->method('render')
            ->with('application/general/auth/onelogin-error.twig', ['errorType' => $error])
            ->willReturn('<html>error</html>');

        $request = (new ServerRequest())
            ->withQueryParams(['error' => $error])
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $this->session);

        $this->assertSame(400, $this->createHandler(renderer: $renderer, oneLoginService: $oneLoginService)->handle($request)->getStatusCode());
    }

    // ─── Missing code / state ──────────────────────────────────────────────

    public function testMissingCodeReturnsErrorPage(): void
    {
        $metrics = $this->createMock(MetricsLogger::class);
        $metrics->expects($this->once())->method('userFailedToLogin')->with('incomplete_request');
        $this->renderer->method('render')->willReturn('<html>error</html>');

        $response = $this->createHandler(metrics: $metrics)->handle($this->buildRequest('state=valid-state-abc'));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(400, $response->getStatusCode());
    }

    public function testMissingStateReturnsErrorPage(): void
    {
        $this->renderer->method('render')->willReturn('<html>error</html>');

        $response = $this->handler->handle($this->buildRequest('code=authcode'));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(400, $response->getStatusCode());
    }

    // ─── Missing session ──────────────────────────────────────────────────

    public function testMissingSessionDataLogsAndRendersError(): void
    {
        $metrics = $this->createMock(MetricsLogger::class);
        $metrics->expects($this->once())->method('userFailedToLogin')->with('session_missing');

        $this->renderer->method('render')->willReturn('<html>error</html>');

        $response = $this->createHandler(metrics: $metrics)->handle($this->buildRequest('code=c&state=s', []));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(400, $response->getStatusCode());
    }

    public function testSessionWithoutCodeVerifierLogsAndRendersError(): void
    {
        $oneLoginService = $this->createMock(OneLoginService::class);
        $metrics = $this->createMock(MetricsLogger::class);
        $metrics->expects($this->once())->method('userFailedToLogin')->with('session_missing');

        $oneLoginService->expects($this->never())->method('callback');
        $this->renderer->method('render')->willReturn('<html>error</html>');

        $sessionWithoutVerifier = self::VALID_SESSION;
        unset($sessionWithoutVerifier['code_verifier']);

        $response = $this->createHandler(oneLoginService: $oneLoginService, metrics: $metrics)->handle(
            $this->buildRequest('code=c&state=valid-state-abc', ['onelogin_auth' => $sessionWithoutVerifier]),
        );

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(400, $response->getStatusCode());
    }

    // ─── State mismatch ───────────────────────────────────────────────────

    public function testStateMismatchLogsWarningAndRendersError(): void
    {
        $metrics = $this->createMock(MetricsLogger::class);
        $metrics->expects($this->once())->method('userFailedToLogin')->with('state_mismatch', ['expected_prefix' => 'valid-st']);

        $this->renderer->method('render')->willReturn('<html>error</html>');
        $this->session->method('unset');

        // State in URL differs from session
        $response = $this->createHandler(metrics: $metrics)->handle(
            $this->buildRequest(
                'code=authcode&state=WRONG-STATE',
                ['onelogin_auth' => self::VALID_SESSION],
            )
        );

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(400, $response->getStatusCode());
    }

    public function testStateMismatchDoesNotCallApi(): void
    {
        $oneLoginService = $this->createMock(OneLoginService::class);
        $oneLoginService->expects($this->never())->method('callback');
        $this->renderer->method('render')->willReturn('<html>error</html>');
        $this->session->method('unset');

        $this->createHandler(oneLoginService: $oneLoginService)->handle(
            $this->buildRequest(
                'code=authcode&state=WRONG-STATE',
                ['onelogin_auth' => self::VALID_SESSION],
            )
        );
    }

    // ─── Session always unset ─────────────────────────────────────────────

    public function testOneloginAuthSessionIsAlwaysUnsetOnError(): void
    {
        $this->session = $this->createMock(SessionInterface::class);
        $this->session
            ->expects($this->once())
            ->method('unset')
            ->with('onelogin_auth');

        $this->renderer->method('render')->willReturn('<html>error</html>');

        $this->handler->handle(
            $this->buildRequest(
                'code=authcode&state=WRONG-STATE',
                ['onelogin_auth' => self::VALID_SESSION],
            )
        );
    }

    public function testOneloginAuthSessionIsUnsetAfterCallbackException(): void
    {
        $this->session = $this->createMock(SessionInterface::class);
        $this->oneLoginService->method('callback')->willThrowException(new RuntimeException('API down'));
        $this->logger->method('error');
        $this->renderer->method('render')->willReturn('<html>error</html>');

        $this->session
            ->expects($this->once())
            ->method('unset')
            ->with('onelogin_auth');

        $this->handler->handle(
            $this->buildRequest(
                'code=authcode&state=valid-state-abc',
                ['onelogin_auth' => self::VALID_SESSION],
            )
        );
    }

    // ─── API exception ────────────────────────────────────────────────────

    public function testApiExceptionLogsAndRendersError(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $this->oneLoginService->method('callback')->willThrowException(new RuntimeException('bad response'));
        $logger
            ->expects($this->once())
            ->method('error')
            ->with('auth.onelogin.callback_failed');

        $this->renderer->method('render')->willReturn('<html>error</html>');
        $this->session->method('regenerate');
        $this->session->method('unset');

        $response = $this->createHandler(logger: $logger)->handle(
            $this->buildRequest(
                'code=authcode&state=valid-state-abc',
                ['onelogin_auth' => self::VALID_SESSION],
            )
        );

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(400, $response->getStatusCode());
    }

    // ─── Linked happy path ────────────────────────────────────────────────

    public function testLinkedAccountRegeneratesAndSetsIdentityAndIdTokenAndRedirectsToDashboard(): void
    {
        $this->session = $this->createMock(SessionInterface::class);
        $this->oneLoginService->method('callback')->willReturn(self::LINKED_RESULT);
        $this->session->method('unset');

        $this->session->expects($this->once())->method('regenerate');
        $this->session->expects($this->once())->method('clear');

        $written = [];
        $this->session
            ->expects($this->exactly(2))
            ->method('set')
            ->willReturnCallback(function (string $key, mixed $value) use (&$written): void {
                $written[$key] = $value;
            });

        $response = $this->handler->handle(
            $this->buildRequest(
                'code=authcode&state=valid-state-abc',
                ['onelogin_auth' => self::VALID_SESSION],
            )
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/user/dashboard', $response->getHeaderLine('Location'));
        $this->assertSame(
            ['identity' => self::LINKED_RESULT['identity'], 'onelogin_id_token' => self::LINKED_RESULT['idToken']],
            $written,
        );
    }

    public function testLinkedAccountHonoursPreAuthRequestUrl(): void
    {
        $this->oneLoginService->method('callback')->willReturn(self::LINKED_RESULT);
        $this->session->method('unset');
        $this->session->method('regenerate');
        $this->session->method('clear');
        $this->session->method('set');

        $preAuthUrl = '/user/lpa/123/complete';

        $this->session
            ->method('get')
            ->willReturnCallback(fn(string $key) => match ($key) {
                'onelogin_auth'        => self::VALID_SESSION,
                'pre_auth_request_url' => $preAuthUrl,
                default                => null,
            });

        $this->session
            ->method('has')
            ->willReturnCallback(fn(string $key): bool => in_array($key, ['onelogin_auth', 'pre_auth_request_url'], true));

        $request = (new ServerRequest())
            ->withUri(new Uri('https://service.example.com/auth/redirect?code=authcode&state=valid-state-abc'))
            ->withQueryParams(['code' => 'authcode', 'state' => 'valid-state-abc'])
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $this->session);

        $response = $this->handler->handle($request);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame($preAuthUrl, $response->getHeaderLine('Location'));
    }

    public function testLinkedAccountPassesCorrectFieldsToCallback(): void
    {
        $oneLoginService = $this->createMock(OneLoginService::class);
        $oneLoginService
            ->expects($this->once())
            ->method('callback')
            ->with(
                'authcode',
                'valid-state-abc',
                self::VALID_SESSION['nonce'],
                self::VALID_SESSION['code_verifier'],
                self::VALID_SESSION['redirect_uri'],
            )
            ->willReturn(self::LINKED_RESULT);

        $this->session->method('regenerate');
        $this->session->method('clear');
        $this->session->method('set');
        $this->session->method('unset');

        $this->createHandler(oneLoginService: $oneLoginService)->handle(
            $this->buildRequest(
                'code=authcode&state=valid-state-abc',
                ['onelogin_auth' => self::VALID_SESSION],
            )
        );
    }

    // ─── Unlinked path ────────────────────────────────────────────────────

    public function testUnlinkedAccountClearsSessionSetsPendingLinkAndRedirects(): void
    {
        $this->session = $this->createMock(SessionInterface::class);
        $this->oneLoginService->method('callback')->willReturn(self::UNLINKED_RESULT);
        $this->session->method('unset');

        $this->session->expects($this->once())->method('regenerate');
        $this->session->expects($this->once())->method('clear');

        $this->session
            ->expects($this->once())
            ->method('set')
            ->with('onelogin_pending_link', [
                'sub'        => self::UNLINKED_RESULT['sub'],
                'email'      => self::UNLINKED_RESULT['email'],
                'idToken'    => self::UNLINKED_RESULT['idToken'],
                'signedInAt' => self::UNLINKED_RESULT['signedInAt'],
            ]);

        $response = $this->handler->handle(
            $this->buildRequest(
                'code=authcode&state=valid-state-abc',
                ['onelogin_auth' => self::VALID_SESSION],
            )
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/which-best-describes-you', $response->getHeaderLine('Location'));
    }

    public function testUnlinkedAccountCarriesPreAuthUrlAcrossTheClear(): void
    {
        $this->oneLoginService->method('callback')->willReturn(self::UNLINKED_RESULT);
        $this->session->method('unset');
        $this->session->method('regenerate');
        $this->session->method('clear');

        $written = [];
        $this->session
            ->method('set')
            ->willReturnCallback(function (string $key, $value) use (&$written): void {
                $written[$key] = $value;
            });

        $this->handler->handle(
            $this->buildRequest(
                'code=authcode&state=valid-state-abc',
                [
                    'onelogin_auth'         => self::VALID_SESSION,
                    'pre_auth_request_url'  => '/lpa/12345/type',
                ],
            )
        );

        $this->assertSame('/lpa/12345/type', $written['pre_auth_request_url'] ?? null);
        $this->assertArrayHasKey('onelogin_pending_link', $written);
    }

    public function testLinkedAccountIgnoresAnOffSitePreAuthUrl(): void
    {
        $this->oneLoginService->method('callback')->willReturn(self::LINKED_RESULT);
        $this->session->method('unset');
        $this->session->method('regenerate');
        $this->session->method('clear');
        $this->session->method('set');

        $this->session
            ->method('get')
            ->willReturnCallback(fn(string $key) => match ($key) {
                'onelogin_auth'        => self::VALID_SESSION,
                'pre_auth_request_url' => '//evil.example/',
                default                => null,
            });

        $response = $this->handler->handle(
            $this->buildRequest('code=authcode&state=valid-state-abc')
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/user/dashboard', $response->getHeaderLine('Location'));
    }

    public function testUnlinkedAccountDoesNotCarryAnOffSitePreAuthUrl(): void
    {
        $this->oneLoginService->method('callback')->willReturn(self::UNLINKED_RESULT);
        $this->session->method('unset');
        $this->session->method('regenerate');
        $this->session->method('clear');

        $written = [];
        $this->session
            ->method('set')
            ->willReturnCallback(function (string $key, $value) use (&$written): void {
                $written[$key] = $value;
            });

        $this->handler->handle(
            $this->buildRequest(
                'code=authcode&state=valid-state-abc',
                [
                    'onelogin_auth'        => self::VALID_SESSION,
                    'pre_auth_request_url' => '//evil.example/',
                ],
            )
        );

        $this->assertArrayNotHasKey('pre_auth_request_url', $written);
        $this->assertArrayHasKey('onelogin_pending_link', $written);
    }

    public function testUnlinkedAccountWithNoPreAuthUrlDoesNotWriteAnEmptyOne(): void
    {
        $this->oneLoginService->method('callback')->willReturn(self::UNLINKED_RESULT);
        $this->session->method('unset');
        $this->session->method('regenerate');
        $this->session->method('clear');

        $written = [];
        $this->session
            ->method('set')
            ->willReturnCallback(function (string $key, $value) use (&$written): void {
                $written[$key] = $value;
            });

        $this->handler->handle(
            $this->buildRequest(
                'code=authcode&state=valid-state-abc',
                ['onelogin_auth' => self::VALID_SESSION],
            )
        );

        $this->assertArrayNotHasKey('pre_auth_request_url', $written);
        $this->assertArrayHasKey('onelogin_pending_link', $written);
    }
}
