<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Handler\DeleteSharedSpaceMemberHandler;
use App\Middleware\CsrfValidationMiddleware;
use App\Service\SharedSpace\SharedSpaceService;
use App\View\Twig\FlashMessenger;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use MakeShared\DataModel\SharedSpace\SharedSpaceMember;
use Mezzio\Flash\FlashMessageMiddleware;
use Mezzio\Flash\FlashMessagesInterface;
use Mezzio\Router\RouteResult;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class DeleteSharedSpaceMemberHandlerTest extends TestCase
{
    private TemplateRendererInterface&Stub $renderer;
    private SharedSpaceService&Stub $sharedSpaceService;
    private FlashMessagesInterface&Stub $flash;
    private DeleteSharedSpaceMemberHandler $handler;
    private SharedSpaceMember $member;

    private const MEMBER_ID = 'member-1';

    protected function setUp(): void
    {
        $this->member = new SharedSpaceMember([
            'name'    => ['first' => 'Member', 'last' => 'One'],
            'email'   => 'member1@example.com',
            'isAdmin' => true,
            'isActive' => true,
            'createdAt' => new \DateTime('2024-01-01T00:00:00Z'),
            'sharedSpaceId' => 'shared-space-1',
            'userId' => 'user-1',
            'sharedSpaceName' => 'Test Shared Space',
        ]);

        $this->renderer = $this->createStub(TemplateRendererInterface::class);
        $this->sharedSpaceService = $this->createStub(SharedSpaceService::class);
        $this->flash = $this->createStub(FlashMessagesInterface::class);

        $this->handler = $this->buildHandler($this->renderer, $this->sharedSpaceService);
    }

    private function buildHandler(
        TemplateRendererInterface $renderer,
        SharedSpaceService $sharedSpaceService
    ): DeleteSharedSpaceMemberHandler {
        return new DeleteSharedSpaceMemberHandler($renderer, $sharedSpaceService);
    }

    private function createRequest(
        string $memberId = self::MEMBER_ID,
        ?FlashMessagesInterface $flash = null
    ): ServerRequest {
        $routeResult = $this->createStub(RouteResult::class);
        $routeResult->method('getMatchedParams')->willReturn(['member-id' => $memberId]);

        return (new ServerRequest())
            ->withAttribute(RouteResult::class, $routeResult)
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token')
            ->withAttribute(FlashMessageMiddleware::FLASH_ATTRIBUTE, $flash ?? $this->flash);
    }

    public function testGetRequestDisplaysPageForExistingMember(): void
    {
        $sharedSpaceService = $this->createMock(SharedSpaceService::class);
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $handler = $this->buildHandler($renderer, $sharedSpaceService);

        $sharedSpaceService->expects($this->atLeastOnce())
            ->method('getMember')
            ->with(self::MEMBER_ID)
            ->willReturn($this->member);

        $renderer->expects($this->once())
            ->method('render')
            ->with('application/authenticated/shared-space/delete-member.twig', [
                'member' => $this->member,
                'signedInUser' => null,
                'secondsUntilSessionExpires' => null,
                'lpa' => null,
                'currentRouteName' => null,
                'csrfToken' => 'test-token',
                'error' => null,
            ])
            ->willReturn('<html>member</html>');

        $response = $handler->handle($this->createRequest());

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testGetRequestRedirectsWhenMemberNotFound(): void
    {
        $this->sharedSpaceService->method('getMember')->willReturn(null);

        $response = $this->handler->handle($this->createRequest());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/shared-space', $response->getHeaderLine('Location'));
    }

    public function testPostRemovesMemberAndRedirectsWithSuccessMessage(): void
    {
        $sharedSpaceService = $this->createMock(SharedSpaceService::class);
        $flash = $this->createMock(FlashMessagesInterface::class);
        $handler = $this->buildHandler($this->renderer, $sharedSpaceService);

        $sharedSpaceService->method('getMember')->willReturn($this->member);

        $sharedSpaceService
            ->expects($this->once())
            ->method('deleteMember')
            ->with($this->member)
            ->willReturn(true);

        $flash->expects($this->once())
            ->method('flash')
            ->with(FlashMessenger::SUCCESS, ['Member One has been removed.']);

        $response = $handler->handle($this->createRequest(flash: $flash)->withMethod('POST'));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/shared-space', $response->getHeaderLine('Location'));
    }

    public function testPostDeletesMemberWhenError(): void
    {
        $sharedSpaceService = $this->createMock(SharedSpaceService::class);
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $flash = $this->createMock(FlashMessagesInterface::class);
        $handler = $this->buildHandler($renderer, $sharedSpaceService);

        $sharedSpaceService->method('getMember')->willReturn($this->member);

        $sharedSpaceService
            ->expects($this->once())
            ->method('deleteMember')
            ->with($this->member)
            ->willReturn(false);

        $flash->expects($this->never())->method('flash');

        $renderer->expects($this->once())
            ->method('render')
            ->with('application/authenticated/shared-space/delete-member.twig', [
                'member' => $this->member,
                'signedInUser' => null,
                'secondsUntilSessionExpires' => null,
                'lpa' => null,
                'currentRouteName' => null,
                'csrfToken' => 'test-token',
                'error' => 'Failed to delete member. Please try again.',
            ])
            ->willReturn('<html>member</html>');

        $response = $handler->handle($this->createRequest(flash: $flash)->withMethod('POST'));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }
}
