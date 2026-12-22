<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Authentication\AuthenticationService;
use App\Handler\DeleteAccountHandler;
use App\Middleware\CsrfValidationMiddleware;
use App\Middleware\RequestAttribute;
use App\Model\Service\Authentication\Identity\User;
use App\Service\SharedSpace\SharedSpaceService;
use App\Service\UserDetails;
use Fig\Http\Message\RequestMethodInterface;
use Fig\Http\Message\StatusCodeInterface;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use DateTime;
use Laminas\Diactoros\ServerRequest;
use MakeShared\DataModel\SharedSpace\SharedSpaceMember;
use Mezzio\Router\RouteResult;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class DeleteAccountHandlerTest extends TestCase
{
    private TemplateRendererInterface&Stub $renderer;
    private AuthenticationService&\PHPUnit\Framework\MockObject\Stub $authenticationService;
    private SharedSpaceService&Stub $sharedSpaceService;
    private UserDetails&Stub $userService;

    protected function setUp(): void
    {
        $this->buildFixtures();
    }

    /** @param list<string> $mocks properties that need expectations in the calling test */
    private function buildFixtures(array $mocks = []): void
    {
        $this->renderer = in_array('renderer', $mocks, true)
            ? $this->createMock(TemplateRendererInterface::class)
            : $this->createStub(TemplateRendererInterface::class);
        $this->authenticationService = $this->createStub(AuthenticationService::class);
        $this->sharedSpaceService = in_array('sharedSpaceService', $mocks, true)
            ? $this->createMock(SharedSpaceService::class)
            : $this->createStub(SharedSpaceService::class);
        $this->userService = in_array('userService', $mocks, true)
            ? $this->createMock(UserDetails::class)
            : $this->createStub(UserDetails::class);
    }

    private function createRequest(): ServerRequest
    {
        return new ServerRequest()
            ->withAttribute(RouteResult::class, $this->createStub(RouteResult::class))
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token');
    }

    public static function featureEnabledProvider(): array
    {
        return [
            'shared spaces disabled' => [false, null, null],
            'shared space with other members' => [true, 5, 'My space'],
            'last member of a shared space' => [true, 1, null],
        ];
    }

    #[DataProvider('featureEnabledProvider')]
    public function testGetRendersDeleteAccountPageWithCommonTemplateVariables(
        bool $sharedSpacesEnabled,
        ?int $memberCount,
        ?string $sharedSpaceName,
    ): void {
        $this->buildFixtures(['renderer', 'sharedSpaceService']);
        if ($sharedSpacesEnabled) {
            $this->sharedSpaceService->expects($this->once())
                ->method('getMemberCount')
                ->willReturn($memberCount);
        }

        $this->sharedSpaceService->expects($sharedSpaceName === null ? $this->never() : $this->once())
            ->method('getMember')
            ->with('1')
            ->willReturn(new SharedSpaceMember(['sharedSpaceName' => $sharedSpaceName]));

        $handler = new DeleteAccountHandler(
            $this->renderer,
            $this->authenticationService,
            $this->sharedSpaceService,
            $this->userService,
            $sharedSpacesEnabled,
        );

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/delete/index.twig',
                [
                    'signedInUser' => null,
                    'secondsUntilSessionExpires' => null,
                    'lpa' => null,
                    'currentRouteName' => null,
                    'csrfToken' => 'test-token',
                    'memberCount' => $memberCount,
                    'sharedSpaceName' => $sharedSpaceName,
                ]
            )
            ->willReturn('<html>delete account</html>');

        $identity = new User('1', '', 1, new DateTime(), sharedSpaceId: '1');
        $response = $handler->handle($this->createRequest()->withAttribute(RequestAttribute::IDENTITY, $identity));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(StatusCodeInterface::STATUS_OK, $response->getStatusCode());
    }

    public function testPostDeletesAccountAndRedirectsToDeletedPage(): void
    {
        $this->buildFixtures(['userService']);
        $this->userService->expects($this->once())
            ->method('delete')
            ->willReturn(true);

        $handler = new DeleteAccountHandler(
            $this->renderer,
            $this->authenticationService,
            $this->sharedSpaceService,
            $this->userService,
        );

        $response = $handler->handle($this->createRequest()->withMethod(RequestMethodInterface::METHOD_POST));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(StatusCodeInterface::STATUS_FOUND, $response->getStatusCode());
        $this->assertSame("/deleted", $response->getHeaderLine('Location'));
    }

    public function testPostRendersCannotDeletePageWhenApiSaysThereIsNoOtherAdmin(): void
    {
        $this->buildFixtures(['renderer', 'sharedSpaceService', 'userService']);
        $this->userService->expects($this->once())
            ->method('delete')
            ->willReturn('no-other-admin');

        $this->sharedSpaceService->expects($this->once())
            ->method('getMember')
            ->with('1')
            ->willReturn(new SharedSpaceMember(['sharedSpaceName' => 'My space']));

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/delete/cannot-delete.twig',
                [
                    'sharedSpaceName' => 'My space',
                    'signedInUser' => null,
                    'secondsUntilSessionExpires' => null,
                    'lpa' => null,
                    'currentRouteName' => null,
                    'csrfToken' => 'test-token',
                ]
            )
            ->willReturn('<html>cannot delete</html>');

        $handler = new DeleteAccountHandler(
            $this->renderer,
            $this->authenticationService,
            $this->sharedSpaceService,
            $this->userService,
            true,
        );

        $response = $handler->handle($this->createSharedSpacePostRequest());

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(StatusCodeInterface::STATUS_OK, $response->getStatusCode());
    }

    private function createSharedSpacePostRequest(): ServerRequest
    {
        $identity = new User('1', '', 1, new DateTime(), sharedSpaceId: '1');

        return $this->createRequest()
            ->withMethod(RequestMethodInterface::METHOD_POST)
            ->withAttribute(RequestAttribute::IDENTITY, $identity);
    }

    public function testPostRendersErrorOnDeleteFailure(): void
    {
        $this->buildFixtures(['renderer', 'userService']);
        $this->userService->expects($this->once())
            ->method('delete')
            ->willReturn(false);

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'error/500.twig',
                [
                    'signedInUser' => null,
                    'secondsUntilSessionExpires' => null,
                    'lpa' => null,
                    'currentRouteName' => null,
                    'csrfToken' => 'test-token',
                ]
            )
            ->willReturn('<html>delete account</html>');

        $handler = new DeleteAccountHandler(
            $this->renderer,
            $this->authenticationService,
            $this->sharedSpaceService,
            $this->userService,
        );

        $response = $handler->handle($this->createRequest()->withMethod(RequestMethodInterface::METHOD_POST));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(StatusCodeInterface::STATUS_INTERNAL_SERVER_ERROR, $response->getStatusCode());
    }
}
