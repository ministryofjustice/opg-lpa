<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Handler\ForgotPasswordHandler;
use App\Form\User\ConfirmEmail;
use App\Middleware\RequestAttribute;
use App\Service\UserDetails as UserService;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\FormElementManager;
use Laminas\Form\FormInterface;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class ForgotPasswordHandlerTest extends TestCase
{
    private TemplateRendererInterface&Stub $renderer;
    private UserService&Stub $userService;
    private FormInterface&Stub $form;
    private ForgotPasswordHandler $handler;

    protected function setUp(): void
    {
        $this->renderer = $this->createStub(TemplateRendererInterface::class);
        $this->userService = $this->createStub(UserService::class);
        $this->form = $this->createStub(FormInterface::class);

        $this->handler = $this->createHandler($this->renderer, $this->form, $this->userService);
    }

    private function createHandler(
        TemplateRendererInterface $renderer,
        FormInterface $form,
        UserService $userService,
    ): ForgotPasswordHandler {
        $formElementManager = $this->createStub(FormElementManager::class);
        $formElementManager
            ->method('get')
            ->willReturnCallback(function (string $name) use ($form): FormInterface {
                $this->assertSame(ConfirmEmail::class, $name);
                return $form;
            });

        return new ForgotPasswordHandler($renderer, $formElementManager, $userService);
    }

    public function testAuthenticatedUserIsRedirectedToDashboard(): void
    {
        $request = (new ServerRequest([], [], '/forgot-password', 'GET'))
            ->withAttribute(RequestAttribute::IDENTITY, new \stdClass());

        $response = $this->handler->handle($request);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/user/dashboard', $response->getHeaderLine('Location'));
    }

    public function testGetRequestDisplaysForm(): void
    {
        $form = $this->createMock(FormInterface::class);
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $handler = $this->createHandler($renderer, $form, $this->userService);
        $request = (new ServerRequest([], [], '/forgot-password', 'GET'))
            ->withAttribute(RequestAttribute::IDENTITY, null);

        $form->expects($this->once())
            ->method('setAttribute')
            ->with('action', '/forgot-password');

        $renderer
            ->expects($this->once())
            ->method('render')
            ->with('application/general/forgot-password/index.twig', $this->callback(
                function ($data): bool {
                    $this->assertArrayHasKey('form', $data);
                    $this->assertNotNull($data['form']);
                    $this->assertNull($data['error']);
                    return true;
                }
            ))
            ->willReturn('<html>form</html>');

        $response = $handler->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testValidPostSendsResetEmailAndDisplaysConfirmation(): void
    {
        $userService = $this->createMock(UserService::class);
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $handler = $this->createHandler($renderer, $this->form, $userService);
        $request = (new ServerRequest([], [], '/forgot-password', 'POST'))
            ->withAttribute(RequestAttribute::IDENTITY, null)
            ->withParsedBody(['email' => 'test@example.com', 'email_confirm' => 'test@example.com']);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn(['email' => 'test@example.com']);

        $userService
            ->expects($this->once())
            ->method('requestPasswordResetEmail')
            ->with('test@example.com')
            ->willReturn(true);

        $renderer
            ->expects($this->once())
            ->method('render')
            ->with('application/general/forgot-password/email-sent.twig', $this->callback(
                function ($data): bool {
                    $this->assertSame('test@example.com', $data['email']);
                    $this->assertFalse($data['accountNotActivated']);
                    return true;
                }
            ))
            ->willReturn('<html>email sent</html>');

        $response = $handler->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testAccountNotActivatedFlagIsPassedToTemplate(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $handler = $this->createHandler($renderer, $this->form, $this->userService);
        $request = (new ServerRequest([], [], '/forgot-password', 'POST'))
            ->withAttribute(RequestAttribute::IDENTITY, null)
            ->withParsedBody(['email' => 'test@example.com', 'email_confirm' => 'test@example.com']);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn(['email' => 'test@example.com']);

        $this->userService->method('requestPasswordResetEmail')->willReturn('account-not-activated');

        $renderer
            ->expects($this->once())
            ->method('render')
            ->with('application/general/forgot-password/email-sent.twig', $this->callback(
                function ($data): bool {
                    $this->assertTrue($data['accountNotActivated']);
                    return true;
                }
            ))
            ->willReturn('<html>email sent</html>');

        $response = $handler->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testInvalidFormRedisplaysForm(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $handler = $this->createHandler($renderer, $this->form, $this->userService);
        $request = (new ServerRequest([], [], '/forgot-password', 'POST'))
            ->withAttribute(RequestAttribute::IDENTITY, null)
            ->withParsedBody(['email' => '']);

        $this->form->method('isValid')->willReturn(false);

        $renderer
            ->expects($this->once())
            ->method('render')
            ->with('application/general/forgot-password/index.twig', $this->callback(
                function ($data): bool {
                    $this->assertArrayHasKey('form', $data);
                    $this->assertNotNull($data['form']);
                    return true;
                }
            ))
            ->willReturn('<html>form with errors</html>');

        $response = $handler->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostNonExistentEmailStillShowsEmailSentPage(): void
    {
        $userService = $this->createMock(UserService::class);
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $handler = $this->createHandler($renderer, $this->form, $userService);
        $request = (new ServerRequest([], [], '/forgot-password', 'POST'))
            ->withAttribute(RequestAttribute::IDENTITY, null)
            ->withParsedBody(['email' => 'nonexistent@example.com', 'email_confirm' => 'nonexistent@example.com']);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn(['email' => 'nonexistent@example.com']);

        $userService
            ->expects($this->once())
            ->method('requestPasswordResetEmail')
            ->with('nonexistent@example.com')
            ->willReturn(false);

        $renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/general/forgot-password/email-sent.twig',
                $this->callback(function ($data): bool {
                    $this->assertSame('nonexistent@example.com', $data['email']);
                    $this->assertFalse($data['accountNotActivated']);
                    return true;
                })
            )
            ->willReturn('<html>email sent</html>');

        $response = $handler->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostWithEmptyBodyHandledSafely(): void
    {
        $form = $this->createMock(FormInterface::class);
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $handler = $this->createHandler($renderer, $form, $this->userService);
        $request = (new ServerRequest([], [], '/forgot-password', 'POST'))
            ->withAttribute(RequestAttribute::IDENTITY, null)
            ->withParsedBody(null);

        $form->expects($this->once())
            ->method('setData')
            ->with([]);

        $form->method('isValid')->willReturn(false);

        $renderer->expects($this->once())
            ->method('render')
            ->willReturn('<html>form</html>');

        $response = $handler->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }
}
