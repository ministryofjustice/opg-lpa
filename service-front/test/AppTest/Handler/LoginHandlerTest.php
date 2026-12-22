<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Handler\LoginHandler;
use App\Authentication\AuthenticationService;
use App\Model\Service\Authentication\Identity\User as UserIdentity;
use DateTime;
use Laminas\Authentication\Result;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\FormElementManager;
use Laminas\Form\FormInterface;
use App\View\Twig\FlashMessenger;
use Mezzio\Flash\FlashMessageMiddleware;
use Mezzio\Flash\FlashMessagesInterface;
use Mezzio\Session\SessionInterface;
use Mezzio\Session\SessionMiddleware;
use Mezzio\Template\TemplateRendererInterface;
use App\Middleware\CsrfValidationMiddleware;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class LoginHandlerTest extends TestCase
{
    private TemplateRendererInterface&Stub $renderer;
    private AuthenticationService&Stub $authenticationService;
    private SessionInterface&Stub $session;
    private FormInterface&Stub $form;
    private FlashMessagesInterface&Stub $flash;

    protected function setUp(): void
    {
        $this->renderer = $this->createStub(TemplateRendererInterface::class);
        $this->authenticationService = $this->createStub(AuthenticationService::class);
        $this->session = $this->createStub(SessionInterface::class);
        $this->form = $this->createStub(FormInterface::class);
        $this->flash = $this->createStub(FlashMessagesInterface::class);
    }

    private function createHandler(): LoginHandler
    {
        $formElementManager = $this->createStub(FormElementManager::class);
        $formElementManager
            ->method('get')
            ->willReturnMap([[\App\Form\User\Login::class, $this->form]]);

        return new LoginHandler(
            $this->renderer,
            $formElementManager,
            $this->authenticationService,
        );
    }

    private function createRequestWithSession(string $method = 'GET', ?array $parsedBody = null, ?string $state = null): ServerRequest
    {
        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $this->session)
            ->withAttribute(FlashMessageMiddleware::FLASH_ATTRIBUTE, $this->flash);

        if ($parsedBody !== null) {
            $request = $request->withParsedBody($parsedBody);
        }

        if ($state !== null) {
            $request = $request->withAttribute('state', $state);
        }

        return $request;
    }

    public function testLoginFormReceivesACsrfToken(): void
    {
        $this->renderer = $this->createMock(TemplateRendererInterface::class);
        $this->session->method('has')->willReturnMap([['identity', false]]);

        $request = $this->createRequestWithSession()
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'a-real-token');

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/general/auth/index.twig',
                $this->callback(
                    function (array $vars): bool {
                        $this->assertSame('a-real-token', $vars['csrfToken'] ?? null);
                        return true;
                    }
                ),
            )
            ->willReturn('html');

        $this->createHandler()->handle($request);
    }

    public function testGetRequestDisplaysLoginForm(): void
    {
        $this->form = $this->createMock(FormInterface::class);
        $this->renderer = $this->createMock(TemplateRendererInterface::class);
        $this->session->method('has')->willReturnMap([['identity', false]]);

        $this->form->expects($this->once())
            ->method('setAttribute')
            ->with('action', '/login');

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/general/auth/index.twig',
                $this->callback(function ($params): bool {
                    $this->assertArrayHasKey('form', $params);
                    $this->assertNotNull($params['form']);
                    $this->assertNull($params['authError']);
                    $this->assertFalse($params['isTimeout']);
                    $this->assertFalse($params['isInternalSystemError']);
                    return true;
                })
            )
            ->willReturn('<html>login form</html>');

        $response = $this->createHandler()->handle($this->createRequestWithSession());

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());
    }

    public function testAuthenticatedUserIsRedirectedToDashboard(): void
    {
        $this->session->method('has')->willReturnMap([['identity', true]]);

        $response = $this->createHandler()->handle($this->createRequestWithSession());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/user/dashboard', $response->getHeaderLine('Location'));
    }

    public static function stateDataProvider(): array
    {
        return [
            'timeout' => [
                'state' => 'timeout',
                'authError' => null,
                'isTimeout' => true,
                'isInternalSystemError' => false,
            ],
            'internal-system-error' => [
                'state' => 'internal-system-error',
                'authError' => null,
                'isTimeout' => false,
                'isInternalSystemError' => true,
            ],
        ];
    }

    #[DataProvider('stateDataProvider')]
    public function testStateIsPassedToTemplate(
        string $state,
        ?string $authError,
        bool $isTimeout,
        bool $isInternalSystemError
    ): void {
        $this->renderer = $this->createMock(TemplateRendererInterface::class);
        $this->session->method('has')->willReturnMap([['identity', false]]);

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/general/auth/index.twig',
                $this->callback(function ($params) use ($authError, $isTimeout, $isInternalSystemError): bool {
                    $this->assertSame($isTimeout, $params['isTimeout']);
                    $this->assertSame($isInternalSystemError, $params['isInternalSystemError']);
                    $this->assertSame($authError, $params['authError']);
                    return true;
                })
            )
            ->willReturn('<html>login form</html>');

        $response = $this->createHandler()->handle($this->createRequestWithSession(state: $state));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testNoStateAttributeHandledSafely(): void
    {
        $this->renderer = $this->createMock(TemplateRendererInterface::class);
        $this->session->method('has')->willReturnMap([['identity', false]]);

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/general/auth/index.twig',
                $this->callback(function ($params): bool {
                    $this->assertFalse($params['isTimeout']);
                    $this->assertFalse($params['isInternalSystemError']);
                    return true;
                })
            )
            ->willReturn('<html>login form</html>');

        $response = $this->createHandler()->handle($this->createRequestWithSession());

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testSuccessfulLoginRegeneratesSessionAndStoresIdentity(): void
    {
        $this->session = $this->createMock(SessionInterface::class);
        $this->session->method('has')->willReturnMap([['identity', false]]);
        $this->session->method('get')->willReturnMap([['pre_auth_request_url', null]]);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'email' => 'test@example.com',
            'password' => 'password123', // pragma: allowlist secret
        ]);

        $identity = $this->createStub(UserIdentity::class);
        $identity->method('id')->willReturn('user-123');
        $identity->method('token')->willReturn('test-token');
        $identity->method('tokenExpiresAt')->willReturn(new DateTime('2026-06-01T00:00:00+00:00'));
        $identity->method('lastLogin')->willReturn(new DateTime('2026-05-20T10:00:00+00:00'));
        $identity->method('getSharedSpaceId')->willReturn(null);

        $result = new Result(Result::SUCCESS, $identity, []);

        $this->authenticationService->method('setEmail')->willReturnSelf();
        $this->authenticationService->method('setPassword')->willReturnSelf();
        $this->authenticationService->method('authenticate')->willReturn($result);

        $this->session->expects($this->once())->method('regenerate');
        $this->session->expects($this->once())->method('clear');
        $this->session->expects($this->once())
            ->method('set')
            ->with('identity', $this->callback(function ($data): bool {
                $this->assertSame('user-123', $data['userId']);
                $this->assertSame('test-token', $data['token']);
                $this->assertArrayHasKey('tokenExpiresAt', $data);
                $this->assertNotNull($data['tokenExpiresAt']);
                $this->assertArrayHasKey('lastLogin', $data);
                $this->assertNotNull($data['lastLogin']);
                $this->assertNull($data['sharedSpaceId']);
                return true;
            }));

        $request = $this->createRequestWithSession('POST', [
            'email' => 'test@example.com',
            'password' => 'password123', // pragma: allowlist secret
        ]);

        $response = $this->createHandler()->handle($request);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/user/dashboard', $response->getHeaderLine('Location'));
    }

    public function testSuccessfulLoginForSharedSpaceMemberRedirectsToSharedSpaceDashboard(): void
    {
        $this->session = $this->createMock(SessionInterface::class);
        $this->session->method('has')->willReturnMap([['identity', false]]);
        $this->session->method('get')->willReturnMap([['pre_auth_request_url', null]]);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'email' => 'test@example.com',
            'password' => 'password123', // pragma: allowlist secret
        ]);

        $identity = $this->createStub(UserIdentity::class);
        $identity->method('id')->willReturn('user-123');
        $identity->method('token')->willReturn('test-token');
        $identity->method('tokenExpiresAt')->willReturn(new DateTime('2026-06-01T00:00:00+00:00'));
        $identity->method('lastLogin')->willReturn(new DateTime('2026-05-20T10:00:00+00:00'));
        $identity->method('getSharedSpaceId')->willReturn('shared-space-1');

        $result = new Result(Result::SUCCESS, $identity, []);

        $this->authenticationService->method('setEmail')->willReturnSelf();
        $this->authenticationService->method('setPassword')->willReturnSelf();
        $this->authenticationService->method('authenticate')->willReturn($result);

        $this->session->expects($this->once())->method('regenerate');
        $this->session->expects($this->once())->method('clear');
        $this->session->expects($this->once())
            ->method('set')
            ->with('identity', $this->callback(function ($data): bool {
                $this->assertSame('user-123', $data['userId']);
                $this->assertSame('test-token', $data['token']);
                $this->assertArrayHasKey('tokenExpiresAt', $data);
                $this->assertNotNull($data['tokenExpiresAt']);
                $this->assertArrayHasKey('lastLogin', $data);
                $this->assertNotNull($data['lastLogin']);
                $this->assertSame('shared-space-1', $data['sharedSpaceId']);
                return true;
            }));

        $request = $this->createRequestWithSession('POST', [
            'email' => 'test@example.com',
            'password' => 'password123', // pragma: allowlist secret
        ]);

        $response = $this->createHandler()->handle($request);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/shared-space/dashboard', $response->getHeaderLine('Location'));
    }


    public function testSuccessfulLoginRedirectsToPreAuthUrl(): void
    {
        $this->session->method('has')->willReturnMap([['identity', false]]);
        $this->session->method('get')->willReturnMap([['pre_auth_request_url', '/some/stored/url']]);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'email' => 'test@example.com',
            'password' => 'password123', // pragma: allowlist secret
        ]);

        $identity = $this->createStub(UserIdentity::class);
        $identity->method('id')->willReturn('user-123');
        $identity->method('token')->willReturn('test-token');
        $identity->method('tokenExpiresAt')->willReturn(new DateTime());
        $identity->method('lastLogin')->willReturn(new DateTime());

        $result = new Result(Result::SUCCESS, $identity, []);

        $this->authenticationService->method('setEmail')->willReturnSelf();
        $this->authenticationService->method('setPassword')->willReturnSelf();
        $this->authenticationService->method('authenticate')->willReturn($result);

        $this->session->method('regenerate')->willReturn($this->session);

        $request = $this->createRequestWithSession('POST', [
            'email' => 'test@example.com',
            'password' => 'password123', // pragma: allowlist secret
        ]);

        $response = $this->createHandler()->handle($request);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/some/stored/url', $response->getHeaderLine('Location'));
    }

    public function testSuccessfulLoginIgnoresAnOffSitePreAuthUrl(): void
    {
        $this->session->method('has')->willReturnMap([['identity', false]]);
        $this->session->method('get')->willReturnMap([['pre_auth_request_url', '//evil.example/']]);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'email' => 'test@example.com',
            'password' => 'password123', // pragma: allowlist secret
        ]);

        $identity = $this->createStub(UserIdentity::class);
        $identity->method('id')->willReturn('user-123');
        $identity->method('token')->willReturn('test-token');
        $identity->method('tokenExpiresAt')->willReturn(new DateTime());
        $identity->method('lastLogin')->willReturn(new DateTime());
        $identity->method('getSharedSpaceId')->willReturn(null);

        $this->authenticationService->method('setEmail')->willReturnSelf();
        $this->authenticationService->method('setPassword')->willReturnSelf();
        $this->authenticationService->method('authenticate')
            ->willReturn(new Result(Result::SUCCESS, $identity, []));

        $this->session->method('regenerate')->willReturn($this->session);

        $response = $this->createHandler()->handle($this->createRequestWithSession('POST', [
            'email' => 'test@example.com',
            'password' => 'password123', // pragma: allowlist secret
        ]));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/user/dashboard', $response->getHeaderLine('Location'));
    }

    public function testSuccessfulLoginWithInactivityFlagsStoresFlashWarning(): void
    {
        $this->session->method('has')->willReturnMap([['identity', false]]);
        $this->session->method('get')->willReturnMap([['pre_auth_request_url', null]]);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'email' => 'test@example.com',
            'password' => 'password123', // pragma: allowlist secret
        ]);

        $identity = $this->createStub(UserIdentity::class);
        $identity->method('id')->willReturn('user-123');
        $identity->method('token')->willReturn('test-token');
        $identity->method('tokenExpiresAt')->willReturn(new DateTime());
        $identity->method('lastLogin')->willReturn(new DateTime());

        $result = new Result(Result::SUCCESS, $identity, ['inactivity-flags-cleared']);

        $this->authenticationService->method('setEmail')->willReturnSelf();
        $this->authenticationService->method('setPassword')->willReturnSelf();
        $this->authenticationService->method('authenticate')->willReturn($result);

        $setCalls = [];
        $this->session->method('regenerate')->willReturn($this->session);
        $this->session->method('set')->willReturnCallback(function (string $key, $value) use (&$setCalls): void {
            $setCalls[$key] = $value;
        });

        $flashCalls = [];
        $this->flash->method('flash')->willReturnCallback(function (string $key, $value) use (&$flashCalls): void {
            $flashCalls[$key] = $value;
        });

        $request = $this->createRequestWithSession('POST', [
            'email' => 'test@example.com',
            'password' => 'password123', // pragma: allowlist secret
        ]);

        $response = $this->createHandler()->handle($request);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertArrayHasKey(FlashMessenger::WARNING, $flashCalls);
        $this->assertContains(
            'Thanks for logging in. Your LPA account will stay open for another 9 months.',
            $flashCalls[FlashMessenger::WARNING]
        );
    }

    public function testWarningNotShownWhenRedirectingToPreAuthUrl(): void
    {
        $this->session->method('has')->willReturnMap([['identity', false]]);
        $this->session->method('get')->willReturnMap([['pre_auth_request_url', '/stored/url']]);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'email' => 'test@example.com',
            'password' => 'password123', // pragma: allowlist secret
        ]);

        $identity = $this->createStub(UserIdentity::class);
        $identity->method('id')->willReturn('user-123');
        $identity->method('token')->willReturn('test-token');
        $identity->method('tokenExpiresAt')->willReturn(new DateTime());
        $identity->method('lastLogin')->willReturn(new DateTime());

        $result = new Result(Result::SUCCESS, $identity, ['inactivity-flags-cleared']);

        $this->authenticationService->method('setEmail')->willReturnSelf();
        $this->authenticationService->method('setPassword')->willReturnSelf();
        $this->authenticationService->method('authenticate')->willReturn($result);

        $setCalls = [];
        $this->session->method('regenerate')->willReturn($this->session);
        $this->session->method('set')->willReturnCallback(function (string $key, $value) use (&$setCalls): void {
            $setCalls[$key] = $value;
        });

        $flashCalls = [];
        $this->flash->method('flash')->willReturnCallback(function (string $key, $value) use (&$flashCalls): void {
            $flashCalls[$key] = $value;
        });

        $request = $this->createRequestWithSession('POST', [
            'email' => 'test@example.com',
            'password' => 'password123', // pragma: allowlist secret
        ]);

        $response = $this->createHandler()->handle($request);

        $this->assertSame('/stored/url', $response->getHeaderLine('Location'));
        $this->assertArrayNotHasKey(FlashMessenger::WARNING, $flashCalls);
    }

    public function testSessionNotRegeneratedOnFailedLogin(): void
    {
        $this->session = $this->createMock(SessionInterface::class);
        $this->session->method('has')->willReturnMap([['identity', false]]);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'email' => 'test@example.com',
            'password' => 'wrongpassword', // pragma: allowlist secret
        ]);

        $result = new Result(Result::FAILURE_CREDENTIAL_INVALID, null, ['Invalid credentials']);

        $this->authenticationService->method('setEmail')->willReturnSelf();
        $this->authenticationService->method('setPassword')->willReturnSelf();
        $this->authenticationService->method('authenticate')->willReturn($result);

        $this->session->expects($this->never())->method('regenerate');

        $this->renderer->method('render')->willReturn('<html></html>');

        $request = $this->createRequestWithSession('POST', [
            'email' => 'test@example.com',
            'password' => 'wrongpassword', // pragma: allowlist secret
        ]);

        $this->createHandler()->handle($request);
    }

    public function testFailedLoginDisplaysError(): void
    {
        $this->renderer = $this->createMock(TemplateRendererInterface::class);
        $this->session->method('has')->willReturnMap([['identity', false]]);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'email' => 'test@example.com',
            'password' => 'wrongpassword', // pragma: allowlist secret
        ]);

        $result = new Result(Result::FAILURE_CREDENTIAL_INVALID, null, ['Invalid credentials']);

        $this->authenticationService->method('setEmail')->willReturnSelf();
        $this->authenticationService->method('setPassword')->willReturnSelf();
        $this->authenticationService->method('authenticate')->willReturn($result);

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/general/auth/index.twig',
                $this->callback(function ($params): bool {
                    $this->assertSame('Invalid credentials', $params['authError']);
                    return true;
                })
            )
            ->willReturn('<html>login form with error</html>');

        $request = $this->createRequestWithSession('POST', [
            'email' => 'test@example.com',
            'password' => 'wrongpassword', // pragma: allowlist secret
        ]);

        $response = $this->createHandler()->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testFailedLoginPreservesEmailAddress(): void
    {
        $this->form = $this->createMock(FormInterface::class);
        $this->session->method('has')->willReturnMap([['identity', false]]);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'email' => 'user@example.com',
            'password' => 'wrongpassword', // pragma: allowlist secret
        ]);

        $result = new Result(Result::FAILURE_CREDENTIAL_INVALID, null, ['Invalid']);

        $this->authenticationService->method('setEmail')->willReturnSelf();
        $this->authenticationService->method('setPassword')->willReturnSelf();
        $this->authenticationService->method('authenticate')->willReturn($result);

        $this->form
            ->expects($this->exactly(2))
            ->method('setData')
            ->willReturnCallback(function (iterable $data) {
                static $callCount = 0;
                $callCount++;
                if ($callCount === 2) {
                    $this->assertEquals(['email' => 'user@example.com'], $data);
                }
            });

        $this->renderer->method('render')->willReturn('<html></html>');

        $request = $this->createRequestWithSession('POST', [
            'email' => 'user@example.com',
            'password' => 'wrongpassword', // pragma: allowlist secret
        ]);

        $this->createHandler()->handle($request);
    }

    public function testInvalidFormDoesNotCallAuthService(): void
    {
        $this->authenticationService = $this->createMock(AuthenticationService::class);
        $this->session->method('has')->willReturnMap([['identity', false]]);

        $this->form->method('isValid')->willReturn(false);

        $this->authenticationService
            ->expects($this->never())
            ->method('authenticate');

        $this->renderer->method('render')->willReturn('<html>login form</html>');

        $request = $this->createRequestWithSession('POST', ['email' => 'invalid']);

        $response = $this->createHandler()->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostWithNullParsedBodyHandledSafely(): void
    {
        $this->form = $this->createMock(FormInterface::class);
        $this->session->method('has')->willReturnMap([['identity', false]]);

        $this->form->expects($this->once())
            ->method('setData')
            ->with([]);

        $this->form->method('isValid')->willReturn(false);

        $this->renderer->method('render')->willReturn('<html></html>');

        $request = (new ServerRequest())
            ->withMethod('POST')
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $this->session)
            ->withParsedBody(null);

        $response = $this->createHandler()->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testMultipleErrorMessagesReturnsLastOne(): void
    {
        $this->renderer = $this->createMock(TemplateRendererInterface::class);
        $this->session->method('has')->willReturnMap([['identity', false]]);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn([
            'email' => 'test@example.com',
            'password' => 'wrongpassword', // pragma: allowlist secret
        ]);

        $result = new Result(Result::FAILURE, null, ['First error', 'Second error', 'Last error']);

        $this->authenticationService->method('setEmail')->willReturnSelf();
        $this->authenticationService->method('setPassword')->willReturnSelf();
        $this->authenticationService->method('authenticate')->willReturn($result);

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/general/auth/index.twig',
                $this->callback(function ($params): bool {
                    $this->assertSame('Last error', $params['authError']);
                    return true;
                })
            )
            ->willReturn('<html></html>');

        $request = $this->createRequestWithSession('POST', [
            'email' => 'test@example.com',
            'password' => 'wrongpassword', // pragma: allowlist secret
        ]);

        $this->createHandler()->handle($request);
    }
}
