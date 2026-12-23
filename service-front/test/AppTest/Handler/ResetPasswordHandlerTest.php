<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Form\User\SetPassword;
use App\Handler\ResetPasswordHandler;
use App\Service\UserDetails as UserService;
use App\View\Twig\FlashMessenger;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\FormElementManager;
use Laminas\Form\FormInterface;
use LogicException;
use Mezzio\Flash\FlashMessageMiddleware;
use Mezzio\Flash\FlashMessagesInterface;
use Mezzio\Session\SessionInterface;
use Mezzio\Session\SessionMiddleware;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class ResetPasswordHandlerTest extends TestCase
{
    private TemplateRendererInterface&Stub $renderer;
    private UserService&Stub $userService;
    private SessionInterface&Stub $session;
    private FlashMessagesInterface&Stub $flash;
    private FormInterface&Stub $form;

    protected function setUp(): void
    {
        $this->renderer    = $this->createStub(TemplateRendererInterface::class);
        $this->userService = $this->createStub(UserService::class);
        $this->session     = $this->createStub(SessionInterface::class);
        $this->flash       = $this->createStub(FlashMessagesInterface::class);
        $this->form        = $this->createStub(FormInterface::class);
    }

    private function createHandler(
        ?TemplateRendererInterface $renderer = null,
        ?UserService $userService = null,
    ): ResetPasswordHandler {
        $formElementManager = $this->createStub(FormElementManager::class);
        $formElementManager
            ->method('get')
            ->willReturnCallback(
                fn(string $name) => $name === SetPassword::class ? $this->form : throw new LogicException($name)
            );

        return new ResetPasswordHandler(
            $renderer ?? $this->renderer,
            $formElementManager,
            $userService ?? $this->userService,
        );
    }

    private function createRequest(
        string $method = 'GET',
        ?string $token = 'abc123',
        ?array $parsedBody = null,
        ?SessionInterface $session = null,
        ?FlashMessagesInterface $flash = null,
    ): ServerRequest {
        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $session ?? $this->session)
            ->withAttribute(FlashMessageMiddleware::FLASH_ATTRIBUTE, $flash ?? $this->flash)
            ->withAttribute('token', $token);

        if ($parsedBody !== null) {
            $request = $request->withParsedBody($parsedBody);
        }

        return $request;
    }

    #[DataProvider('invalidTokens')]
    public function testInvalidTokenShowsInvalidTokenPage(string $token): void
    {
        $this->session->method('has')->willReturn(false);

        $userService = $this->createMock(UserService::class);
        $userService->expects($this->never())->method('setNewPassword');

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer
            ->expects($this->once())
            ->method('render')
            ->with('application/general/forgot-password/invalid-reset-token.twig')
            ->willReturn('<html>invalid</html>');

        $response = $this->createHandler(renderer: $renderer, userService: $userService)->handle($this->createRequest(token: $token));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame([], $response->getHeader('Location'));
    }

    /** @return array<string, array{string}> */
    public static function invalidTokens(): array
    {
        return [
            'empty'               => [''],
            'invalid characters'  => ['invalid!@#'],
            'trailing full stop'  => ['aaaaaaaaaaaaaaaaaaaa.'],
            'trailing bracket'    => ['aaaaaaaaaaaaaaaaaaaa>'],
            'trailing comma'      => ['aaaaaaaaaaaaaaaaaaaa,'],
            'wrapped in brackets' => ['<aaaaaaaaaaaaaaaaaaaa>'],
            'trailing whitespace' => ['aaaaaaaaaaaaaaaaaaaa '],
            'trailing slash'      => ['aaaaaaaaaaaaaaaaaaaa/'],
            'extra path segment'  => ['aaaaaaaaaaaaaaaaaaaa/extra'],
            'crlf injection'      => ["aaaaaaaaaaaaaaaaaaaa\r\nSet-Cookie: evil=1"],
        ];
    }

    public function testLoggedInUserSessionIsClearedAndRedirected(): void
    {
        $session = $this->createMock(SessionInterface::class);
        $session->method('has')->willReturn(true);
        $session->expects($this->once())->method('clear');
        $session->expects($this->once())->method('regenerate');

        $response = $this->createHandler()->handle($this->createRequest(token: 'validtoken', session: $session));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/forgot-password/reset/validtoken', $response->getHeaderLine('Location'));
    }

    public function testGetRequestDisplaysForm(): void
    {
        $this->session->method('has')->willReturn(false);

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer
            ->expects($this->once())
            ->method('render')
            ->with('application/general/forgot-password/reset-password.twig', $this->callback(
                function ($data): bool {
                    $this->assertArrayHasKey('form', $data);
                    $this->assertNotNull($data['form']);
                    $this->assertNull($data['error']);
                    $this->assertSame('Enter a new password for your existing Make a lasting power of attorney account', $data['title']);
                    return true;
                }
            ))
            ->willReturn('<html>form</html>');

        $response = $this->createHandler(renderer: $renderer)->handle($this->createRequest());

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testSuccessfulResetRedirectsWithFlash(): void
    {
        $this->session->method('has')->willReturn(false);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn(['password' => 'NewPass123!']); // pragma: allowlist secret

        $userService = $this->createMock(UserService::class);
        $userService
            ->expects($this->once())
            ->method('setNewPassword')
            ->with('abc123', 'NewPass123!')
            ->willReturn(true);

        $flash = $this->createMock(FlashMessagesInterface::class);
        $flash
            ->expects($this->once())
            ->method('flash')
            ->with(FlashMessenger::SUCCESS, ['You’ve reset the password for your existing account. ']);

        $request  = $this->createRequest('POST', 'abc123', ['password' => 'NewPass123!', 'password_confirm' => 'NewPass123!'], flash: $flash); // pragma: allowlist secret
        $response = $this->createHandler(userService: $userService)->handle($request);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/home', $response->getHeaderLine('Location'));
    }

    public function testInvalidTokenResultShowsInvalidTokenPage(): void
    {
        $this->session->method('has')->willReturn(false);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn(['password' => 'NewPass123!']); // pragma: allowlist secret

        $this->userService->method('setNewPassword')->willReturn('invalid-token');

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer
            ->expects($this->once())
            ->method('render')
            ->with('application/general/forgot-password/invalid-reset-token.twig')
            ->willReturn('<html>invalid</html>');

        $request  = $this->createRequest('POST', 'abc123', ['password' => 'NewPass123!']); // pragma: allowlist secret
        $response = $this->createHandler(renderer: $renderer)->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testOtherErrorDisplaysFormWithError(): void
    {
        $this->session->method('has')->willReturn(false);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn(['password' => 'NewPass123!']); // pragma: allowlist secret

        $this->userService->method('setNewPassword')->willReturn('some-error');

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer
            ->expects($this->once())
            ->method('render')
            ->with('application/general/forgot-password/reset-password.twig', $this->callback(
                function ($data): bool {
                    $this->assertSame('some-error', $data['error']);
                    return true;
                }
            ))
            ->willReturn('<html>error</html>');

        $request  = $this->createRequest('POST', 'abc123', ['password' => 'NewPass123!']); // pragma: allowlist secret
        $response = $this->createHandler(renderer: $renderer)->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testInvalidFormRedisplaysForm(): void
    {
        $this->session->method('has')->willReturn(false);
        $this->form->method('isValid')->willReturn(false);

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer
            ->expects($this->once())
            ->method('render')
            ->with('application/general/forgot-password/reset-password.twig', $this->callback(
                function ($data): bool {
                    $this->assertArrayHasKey('form', $data);
                    $this->assertNotNull($data['form']);
                    $this->assertNull($data['error']);
                    return true;
                }
            ))
            ->willReturn('<html>form</html>');

        $request  = $this->createRequest('POST', 'abc123', ['password' => 'short']); // pragma: allowlist secret
        $response = $this->createHandler(renderer: $renderer)->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }
}
