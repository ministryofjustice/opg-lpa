<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Handler\RevokeMemberInviteHandler;
use App\Middleware\CsrfValidationMiddleware;
use App\Service\SharedSpace\SharedSpaceService;
use App\View\Twig\FlashMessenger;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\FormElementManager;
use Mezzio\Flash\FlashMessageMiddleware;
use Mezzio\Flash\FlashMessagesInterface;
use Mezzio\Router\RouteResult;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class RevokeMemberInviteHandlerTest extends TestCase
{
    private TemplateRendererInterface&Stub $renderer;
    private SharedSpaceService&Stub $sharedSpaceService;
    private RevokeMemberInviteHandler $handler;
    private FlashMessagesInterface&Stub $flash;

    protected function setUp(): void
    {
        $this->renderer = $this->createStub(TemplateRendererInterface::class);
        $this->sharedSpaceService = $this->createStub(SharedSpaceService::class);
        $this->flash = $this->createStub(FlashMessagesInterface::class);

        $this->stubInvites($this->sharedSpaceService);

        $this->handler = $this->createHandler();
    }

    private function stubInvites(SharedSpaceService&Stub $sharedSpaceService): void
    {
        $sharedSpaceService->method('getInvite')->willReturnMap([
            ['5', ['id' => 5, 'fullName' => 'Alt Person', 'email' => 'alt@example.com', 'isExpired' => false]],
            ['99', null],
        ]);
    }

    private function createHandler(
        ?TemplateRendererInterface $renderer = null,
        ?SharedSpaceService $sharedSpaceService = null,
    ): RevokeMemberInviteHandler {
        return new RevokeMemberInviteHandler(
            $renderer ?? $this->renderer,
            $sharedSpaceService ?? $this->sharedSpaceService,
            $this->createStub(FormElementManager::class),
        );
    }

    private function createRequest(
        string $method,
        string $inviteId = '5',
        ?FlashMessagesInterface $flash = null,
    ): ServerRequest {
        $routeResult = $this->createStub(RouteResult::class);
        $routeResult->method('getMatchedParams')->willReturn(['invite-id' => $inviteId]);

        return (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(RouteResult::class, $routeResult)
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token')
            ->withAttribute(FlashMessageMiddleware::FLASH_ATTRIBUTE, $flash ?? $this->flash);
    }

    public function testGetShowsInviteeNameAndEmail(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->once())
            ->method('render')
            ->with('application/authenticated/shared-space/revoke-invite.twig', [
                'signedInUser' => null,
                'secondsUntilSessionExpires' => null,
                'lpa' => null,
                'currentRouteName' => null,
                'csrfToken' => 'test-token',
                'inviteeName' => 'Alt Person',
                'inviteeEmail' => 'alt@example.com',
            ])
            ->willReturn('<html>revoke</html>');

        $response = $this->createHandler($renderer)->handle($this->createRequest('GET'));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testRedirectsToMembersPageWhenInviteIsNotInSharedSpace(): void
    {
        $sharedSpaceService = $this->createMock(SharedSpaceService::class);
        $this->stubInvites($sharedSpaceService);
        $sharedSpaceService->expects($this->never())->method('revokeInvite');

        $response = $this->createHandler(null, $sharedSpaceService)->handle($this->createRequest('POST', '99'));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/shared-space', $response->getHeaderLine('Location'));
    }

    public function testPostRevokesInviteAndFlashesInviteeName(): void
    {
        $sharedSpaceService = $this->createMock(SharedSpaceService::class);
        $this->stubInvites($sharedSpaceService);
        $sharedSpaceService->expects($this->once())
            ->method('revokeInvite')
            ->with('5')
            ->willReturn(true);

        $flash = $this->createMock(FlashMessagesInterface::class);
        $flash->expects($this->once())
            ->method('flash')
            ->with(FlashMessenger::SUCCESS, ['Alt Person’s invite has been revoked.']);

        $response = $this->createHandler(null, $sharedSpaceService)
            ->handle($this->createRequest('POST', '5', $flash));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/shared-space', $response->getHeaderLine('Location'));
    }

    public function testPostShowsPageAgainWhenRevokeFails(): void
    {
        $this->sharedSpaceService->method('revokeInvite')->willReturn(false);
        $flash = $this->createMock(FlashMessagesInterface::class);
        $flash->expects($this->never())->method('flash');
        $this->renderer->method('render')->willReturn('<html>revoke</html>');

        $response = $this->handler->handle($this->createRequest('POST', '5', $flash));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }
}
