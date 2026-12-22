<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa;

use App\Handler\CannotLinkAccountHandler;
use App\Middleware\CsrfValidationMiddleware;
use App\Middleware\RequestAttribute;
use App\Service\OneLogin\OneLoginSessionManager;
use App\Service\OneLogin\SignedOutSubjects;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Diactoros\Uri;
use Mezzio\Helper\UrlHelper;
use Mezzio\Session\SessionInterface;
use Mezzio\Session\SessionMiddleware;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

use function time;

final class CannotLinkAccountHandlerTest extends TestCase
{
    private const string PENDING_SUB = 'urn:fdc:gov.uk:2022:newuser';

    private TemplateRendererInterface&Stub $renderer;
    private LoggerInterface&Stub $logger;
    private SessionInterface&Stub $session;
    private UrlHelper&Stub $urlHelper;

    protected function setUp(): void
    {
        $this->renderer  = $this->createStub(TemplateRendererInterface::class);
        $this->logger    = $this->createStub(LoggerInterface::class);
        $this->session   = $this->createStub(SessionInterface::class);
        $this->urlHelper = $this->createStub(UrlHelper::class);
    }

    private function createHandler(
        ?TemplateRendererInterface $renderer = null,
        ?LoggerInterface $logger = null,
        ?UrlHelper $urlHelper = null,
    ): CannotLinkAccountHandler {
        return new CannotLinkAccountHandler(
            $renderer ?? $this->renderer,
            new OneLoginSessionManager($this->createStub(SignedOutSubjects::class), new NullLogger()),
            $logger ?? $this->logger,
            $urlHelper ?? $this->urlHelper,
        );
    }

    private function createRequest(
        ?string $pendingSub = self::PENDING_SUB,
        ?SessionInterface $session = null,
    ): ServerRequest {
        $session   ??= $this->session;
        $pendingLink = $pendingSub === null
            ? null
            : ['sub' => $pendingSub, 'email' => 'newuser@example.com', 'idToken' => 'pending.id.token', 'signedInAt' => time()];

        $session
            ->method('get')
            ->willReturnCallback(fn(string $key) => $key === 'onelogin_pending_link' ? $pendingLink : null);

        return (new ServerRequest())
            ->withMethod('GET')
            ->withUri(new Uri('/cannot-link-account'))
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $session);
    }

    public function testRendersPageWhenPendingLinkPresent(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/linking/cannot-link-account.twig',
                $this->callback(function (array $vars): bool {
                    $this->assertSame('csrf-token', $vars['csrfToken']);
                    $this->assertSame('cannot-link-account', $vars['currentRouteName']);
                    $this->assertArrayHasKey('signedInUser', $vars);
                    return true;
                })
            )
            ->willReturn('<html>cannot link</html>');

        $request = $this->createRequest()
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'csrf-token')
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'cannot-link-account');

        $response = $this->createHandler($renderer)->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame('<html>cannot link</html>', (string) $response->getBody());
    }

    public function testThrowsWhenSessionMissingOnGet(): void
    {
        $request = (new ServerRequest())->withMethod('GET');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Session middleware is not configured');

        $this->createHandler()->handle($request);
    }

    public function testPostClearsExistingAccountAndRedirectsToYourDetails(): void
    {
        $session = $this->createMock(SessionInterface::class);
        $session->method('get')->willReturnCallback(
            fn(string $key) => $key === 'onelogin_onboarding' ? ['hasExistingAccount' => true] : null
        );
        $session->expects($this->once())
            ->method('set')
            ->with(
                'onelogin_onboarding',
                $this->callback(function (array $data): bool {
                    $this->assertFalse($data['hasExistingAccount']);
                    return true;
                })
            );
        $urlHelper = $this->createMock(UrlHelper::class);
        $urlHelper->expects($this->once())
            ->method('generate')
            ->with('your-details')
            ->willReturn('/your-details');
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->never())->method('render');

        $request = (new ServerRequest())
            ->withMethod('POST')
            ->withUri(new Uri('/cannot-link-account'))
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $session);

        $response = $this->createHandler($renderer, null, $urlHelper)->handle($request);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/your-details', $response->getHeaderLine('Location'));
    }

    public function testThrowsWhenSessionMissingOnPost(): void
    {
        $request = (new ServerRequest())->withMethod('POST');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Session middleware is not configured');

        $this->createHandler()->handle($request);
    }

    public function testRedirectsToLoginWhenNoPendingLink(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())
            ->method('warning')
            ->with('auth.onelogin.cannot_link_missing_pending_link');

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->never())->method('render');

        $response = $this->createHandler($renderer, $logger)->handle($this->createRequest(null));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/home', $response->getHeaderLine('Location'));
    }
}
