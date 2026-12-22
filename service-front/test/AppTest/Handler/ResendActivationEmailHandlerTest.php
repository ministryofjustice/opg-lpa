<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Handler\ResendActivationEmailHandler;
use App\Form\User\ConfirmEmail;
use App\Middleware\CsrfValidationMiddleware;
use App\Middleware\RequestAttribute;
use App\Service\UserDetails as UserService;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\FormElementManager;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\TestCase;

final class ResendActivationEmailHandlerTest extends TestCase
{
    private function createHandler(
        TemplateRendererInterface $renderer,
        FormElementManager $formElementManager,
        UserService $userService,
    ): ResendActivationEmailHandler {
        return new ResendActivationEmailHandler($renderer, $formElementManager, $userService);
    }

    public function testRedirectsAuthenticatedUserToDashboard(): void
    {
        $renderer = $this->createStub(TemplateRendererInterface::class);
        $formElementManager = $this->createStub(FormElementManager::class);
        $userService = $this->createStub(UserService::class);
        $identity = new \stdClass();
        $identity->id = 'user123';

        $request = (new ServerRequest([], [], '/signup/resend-email', 'GET'))
            ->withAttribute(RequestAttribute::IDENTITY, $identity);

        $response = $this->createHandler($renderer, $formElementManager, $userService)->handle($request);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/user/dashboard', $response->getHeaderLine('Location'));
    }

    public function testDisplaysResendEmailFormOnGetRequest(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $formElementManager = $this->createMock(FormElementManager::class);
        $userService = $this->createStub(UserService::class);
        $request = (new ServerRequest([], [], '/signup/resend-email', 'GET'))
            ->withAttribute(RequestAttribute::IDENTITY, null)
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'a-real-token');

        $form = $this->createMock(ConfirmEmail::class);
        $form->expects($this->once())->method('setAttribute')->with('action', '/signup/resend-email');

        $formElementManager->expects($this->once())
            ->method('get')
            ->with(ConfirmEmail::class)
            ->willReturn($form);

        $renderer
            ->expects($this->once())
            ->method('render')
            ->with('application/general/register/resend-email.twig', $this->callback(
                function ($data) use ($form): bool {
                    $this->assertArrayHasKey('form', $data);
                    $this->assertNotNull($data['form']);
                    $this->assertSame($form, $data['form']);
                    $this->assertSame('a-real-token', $data['csrfToken']);
                    return true;
                }
            ))
            ->willReturn('<html>Resend Form</html>');

        $response = $this->createHandler($renderer, $formElementManager, $userService)->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testSuccessfulResendDisplaysEmailSentPage(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $formElementManager = $this->createMock(FormElementManager::class);
        $userService = $this->createMock(UserService::class);
        $request = (new ServerRequest([], [], '/signup/resend-email', 'POST'))
            ->withAttribute(RequestAttribute::IDENTITY, null)
            ->withParsedBody(['email' => 'test@example.com', 'email_confirm' => 'test@example.com']);

        $confirmForm = $this->createMock(ConfirmEmail::class);
        $confirmForm->expects($this->atLeastOnce())->method('setAttribute')->with('action', '/signup/resend-email');
        $confirmForm->expects($this->atLeastOnce())->method('setData')->with($request->getParsedBody());
        $confirmForm->method('isValid')->willReturn(true);
        $confirmForm->method('getData')->willReturn(['email' => 'test@example.com']);

        $resendForm = $this->createMock(ConfirmEmail::class);
        $resendForm->expects($this->once())->method('setAttribute')->with('action', '/signup/resend-email');
        $resendForm->expects($this->once())->method('setData')->with([
            'email'         => 'test@example.com',
            'email_confirm' => 'test@example.com',
        ]);

        $formElementManager->expects($this->atLeastOnce())->method('get')
            ->with(ConfirmEmail::class)
            ->willReturnOnConsecutiveCalls($confirmForm, $resendForm);

        $userService->expects($this->once())->method('resendActivateEmail')->with('test@example.com')->willReturn(true);

        $renderer
            ->expects($this->once())
            ->method('render')
            ->with('application/general/register/email-sent.twig', $this->callback(
                function ($data) use ($resendForm): bool {
                    $this->assertArrayHasKey('form', $data);
                    $this->assertNotNull($data['form']);
                    $this->assertSame($resendForm, $data['form']);
                    $this->assertArrayHasKey('email', $data);
                    $this->assertNotNull($data['email']);
                    $this->assertSame('test@example.com', $data['email']);
                    return true;
                }
            ))
            ->willReturn('<html>Email Sent</html>');

        $response = $this->createHandler($renderer, $formElementManager, $userService)->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testFailedResendDisplaysError(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $formElementManager = $this->createMock(FormElementManager::class);
        $userService = $this->createMock(UserService::class);
        $request = (new ServerRequest([], [], '/signup/resend-email', 'POST'))
            ->withAttribute(RequestAttribute::IDENTITY, null)
            ->withParsedBody(['email' => 'test@example.com', 'email_confirm' => 'test@example.com']);

        $form = $this->createStub(ConfirmEmail::class);
        $form->method('isValid')->willReturn(true);
        $form->method('getData')->willReturn(['email' => 'test@example.com']);

        $formElementManager->expects($this->atLeastOnce())->method('get')->with(ConfirmEmail::class)->willReturn($form);
        $userService->expects($this->once())->method('resendActivateEmail')->with('test@example.com')->willReturn(false);

        $renderer
            ->expects($this->once())
            ->method('render')
            ->with('application/general/register/resend-email.twig', $this->callback(
                function ($data) use ($form): bool {
                    $this->assertArrayHasKey('form', $data);
                    $this->assertNotNull($data['form']);
                    $this->assertSame($form, $data['form']);
                    $this->assertArrayHasKey('error', $data);
                    $this->assertNotNull($data['error']);
                    $this->assertFalse($data['error']);
                    return true;
                }
            ))
            ->willReturn('<html>Error</html>');

        $response = $this->createHandler($renderer, $formElementManager, $userService)->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testInvalidFormDataDisplaysFormWithErrors(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $formElementManager = $this->createMock(FormElementManager::class);
        $userService = $this->createStub(UserService::class);
        $request = (new ServerRequest([], [], '/signup/resend-email', 'POST'))
            ->withAttribute(RequestAttribute::IDENTITY, null)
            ->withParsedBody(['email' => 'invalid-email', 'email_confirm' => 'different@example.com']);

        $form = $this->createStub(ConfirmEmail::class);
        $form->method('isValid')->willReturn(false);
        $formElementManager->expects($this->atLeastOnce())->method('get')->with(ConfirmEmail::class)->willReturn($form);

        $renderer->expects($this->once())->method('render')
            ->with('application/general/register/resend-email.twig', $this->callback(
                function ($data) use ($form): bool {
                    $this->assertArrayHasKey('form', $data);
                    $this->assertNotNull($data['form']);
                    $this->assertSame($form, $data['form']);
                    return true;
                }
            ))
            ->willReturn('<html>Form with Errors</html>');

        $response = $this->createHandler($renderer, $formElementManager, $userService)->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }
}
