<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Form\User\ConfirmEmail;
use App\Handler\LinkAccountResetPasswordHandler;
use App\Middleware\CsrfValidationMiddleware;
use App\Service\OneLogin\OneLoginSessionManager;
use App\Service\OneLogin\SignedOutSubjects;
use App\Service\UserDetails as UserService;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Diactoros\Uri;
use Laminas\Form\FormElementManager;
use Laminas\Form\FormInterface;
use Mezzio\Session\SessionInterface;
use Mezzio\Session\SessionMiddleware;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class LinkAccountResetPasswordHandlerTest extends TestCase
{
    private TemplateRendererInterface&Stub $renderer;
    private UserService&Stub $userService;
    private LoggerInterface&Stub $logger;
    private SessionInterface&Stub $session;
    private FormInterface&Stub $form;
    private FormElementManager&Stub $formElementManager;
    private LinkAccountResetPasswordHandler $handler;

    protected function setUp(): void
    {
        $this->renderer    = $this->createStub(TemplateRendererInterface::class);
        $this->userService = $this->createStub(UserService::class);
        $this->logger      = $this->createStub(LoggerInterface::class);
        $this->session     = $this->createStub(SessionInterface::class);
        $this->form        = $this->createStub(FormInterface::class);

        $formElementManager = $this->createStub(FormElementManager::class);
        $formElementManager->method('get')->willReturnCallback(function (string $name) {
            $this->assertSame(ConfirmEmail::class, $name);
            return $this->form;
        });

        $this->formElementManager = $formElementManager;
        $this->handler = $this->buildHandler();
    }

    private function buildHandler(
        ?TemplateRendererInterface $renderer = null,
        ?UserService $userService = null,
        ?LoggerInterface $logger = null
    ): LinkAccountResetPasswordHandler {
        return new LinkAccountResetPasswordHandler(
            $renderer ?? $this->renderer,
            $this->formElementManager,
            $userService ?? $this->userService,
            new OneLoginSessionManager($this->createStub(SignedOutSubjects::class), new NullLogger()),
            $logger ?? $this->logger,
        );
    }

    private function createRequest(string $method = 'GET', array $postData = [], bool $onboarding = true): ServerRequest
    {
        $pendingLink = $onboarding
            ? ['sub' => 'urn:fdc:gov.uk:2022:newuser', 'email' => 'newuser@example.com', 'idToken' => 'pending.id.token', 'signedInAt' => time()]
            : null;

        $this->session
            ->method('get')
            ->willReturnCallback(fn(string $key) => $key === 'onelogin_pending_link' ? $pendingLink : null);

        $request = (new ServerRequest())
            ->withMethod($method)
            ->withUri(new Uri('/link-account/reset-password'))
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token')
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $this->session);

        return $method === 'POST' ? $request->withParsedBody($postData) : $request;
    }

    public function testUserNotOnboardingIsAskedToSignInAgain(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $logger->expects($this->once())
            ->method('warning')
            ->with('auth.onelogin.onboarding_missing_pending_link');
        $renderer->expects($this->never())->method('render');

        $response = $this->buildHandler($renderer, null, $logger)->handle($this->createRequest(onboarding: false));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/home', $response->getHeaderLine('Location'));
    }

    public function testGetRendersForm(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/onboarding/reset-password.twig',
                $this->callback(function (array $vars): bool {
                    $this->assertSame($this->form, $vars['form']);
                    $this->assertSame('test-token', $vars['csrfToken']);
                    return true;
                }),
            )
            ->willReturn('<html>form</html>');

        $this->assertInstanceOf(
            HtmlResponse::class,
            $this->buildHandler($renderer)->handle($this->createRequest()),
        );
    }

    public function testInvalidPostRendersFormAgain(): void
    {
        $this->form->method('isValid')->willReturn(false);
        $userService = $this->createMock(UserService::class);
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $userService->expects($this->never())->method('requestPasswordResetEmail');

        $renderer->expects($this->once())
            ->method('render')
            ->with('application/authenticated/onboarding/reset-password.twig', $this->anything())
            ->willReturn('<html>form</html>');

        $this->assertInstanceOf(
            HtmlResponse::class,
            $this->buildHandler($renderer, $userService)->handle($this->createRequest('POST', ['email' => ''])),
        );
    }

    public function testValidPostEmailsTheLink(): void
    {
        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn(['email' => 'test@example.com']);

        $userService = $this->createMock(UserService::class);
        $renderer = $this->createMock(TemplateRendererInterface::class);

        $userService->expects($this->once())
            ->method('requestPasswordResetEmail')
            ->with('test@example.com')
            ->willReturn(true);

        $renderer->expects($this->once())
            ->method('render')
            ->with(
                'application/general/forgot-password/email-sent.twig',
                ['email' => 'test@example.com', 'accountNotActivated' => false],
            )
            ->willReturn('<html>email sent</html>');

        $response = $this->buildHandler($renderer, $userService)->handle($this->createRequest(
            'POST',
            ['email' => 'test@example.com', 'email_confirm' => 'test@example.com'],
        ));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }
}
