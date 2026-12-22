<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Handler\ConfirmRegistrationHandler;
use App\Service\UserDetails as UserService;
use Fig\Http\Message\StatusCodeInterface;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\ServerRequest;
use Mezzio\Router\Middleware\ImplicitHeadMiddleware;
use Mezzio\Session\SessionInterface;
use Mezzio\Session\SessionMiddleware;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class ConfirmRegistrationHandlerTest extends TestCase
{
    private TemplateRendererInterface&Stub $renderer;
    private UserService&Stub $userService;
    private ConfirmRegistrationHandler $handler;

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
        $this->userService = in_array('userService', $mocks, true)
            ? $this->createMock(UserService::class)
            : $this->createStub(UserService::class);

        $this->handler = new ConfirmRegistrationHandler(
            $this->renderer,
            $this->userService,
        );
    }

    private function createRequest(string $token = ''): ServerRequest
    {
        $session = $this->createStub(SessionInterface::class);
        $session->method('clear');
        $session->method('regenerate');

        return (new ServerRequest([], [], '/signup/confirm/' . $token, 'GET'))
            ->withAttribute('token', $token ?: null)
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $session);
    }


    public function testForwardedHeadRequestsDoNotActivateTheAccount(): void
    {
        $this->buildFixtures(['renderer', 'userService']);
        $request = $this->createRequest('valid-activation-token-123')
            ->withMethod('GET')
            ->withAttribute(ImplicitHeadMiddleware::FORWARDED_HTTP_METHOD_ATTRIBUTE, 'HEAD');

        $this->userService->expects($this->never())->method('activateAccount');
        $this->renderer->expects($this->never())->method('render');

        $response = $this->handler->handle($request);

        $this->assertSame(StatusCodeInterface::STATUS_OK, $response->getStatusCode());
        $this->assertEmpty($response->getBody()->getContents());
    }

    public function testOrdinaryGetRequestsStillActivateTheAccount(): void
    {
        $this->buildFixtures(['userService']);
        $token = 'valid-activation-token-123';

        $this->userService->expects($this->once())->method('activateAccount')->with($token)
            ->willReturn(true);
        $this->renderer->method('render')->willReturn('<html>Account Activated</html>');

        $this->handler->handle($this->createRequest($token));
    }

    public function testAlreadyActivatedAccountIsReportedAsItsOwnOutcome(): void
    {
        $this->buildFixtures(['renderer', 'userService']);
        $token = 'already-used-token';

        $this->userService->expects($this->atLeastOnce())
            ->method('activateAccount')
            ->with($token)
            ->willReturn('already-activated');

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with('application/general/register/confirm.twig', $this->callback(
                function ($data): bool {
                    $this->assertSame('already-activated', $data['error'] ?? null);
                    return true;
                }
            ))
            ->willReturn('<html>Already active</html>');

        $this->assertInstanceOf(HtmlResponse::class, $this->handler->handle($this->createRequest($token)));
    }

    public function testMissingTokenDisplaysError(): void
    {
        $this->buildFixtures(['renderer']);
        $request = (new ServerRequest([], [], '/signup/confirm/'))
            ->withAttribute('token', null);

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with('application/general/register/confirm.twig', $this->callback(
                function ($data): bool {
                    $this->assertArrayHasKey('error', $data);
                    $this->assertNotNull($data['error']);
                    $this->assertSame('invalid-token', $data['error']);
                    return true;
                }
            ))
            ->willReturn('<html>Invalid Token</html>');

        $response = $this->handler->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testEmptyTokenDisplaysError(): void
    {
        $this->buildFixtures(['renderer']);
        $request = $this->createRequest('');

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with('application/general/register/confirm.twig', $this->callback(
                function ($data): bool {
                    $this->assertArrayHasKey('error', $data);
                    $this->assertNotNull($data['error']);
                    $this->assertSame('invalid-token', $data['error']);
                    return true;
                }
            ))
            ->willReturn('<html>Invalid Token</html>');

        $response = $this->handler->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testSuccessfulAccountActivation(): void
    {
        $this->buildFixtures(['renderer', 'userService']);
        $token = 'valid-activation-token-123';
        $request = $this->createRequest($token);

        $this->userService
            ->expects($this->once())
            ->method('activateAccount')
            ->with($token)
            ->willReturn(true);

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with('application/general/register/confirm.twig', $this->callback(
                fn($data) => !isset($data['error'])
            ))
            ->willReturn('<html>Account Activated</html>');

        $response = $this->handler->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testFailedAccountActivation(): void
    {
        $this->buildFixtures(['renderer', 'userService']);
        $token = 'invalid-token-123';
        $request = $this->createRequest($token);

        $this->userService
            ->expects($this->once())
            ->method('activateAccount')
            ->with($token)
            ->willReturn(false);

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with('application/general/register/confirm.twig', $this->callback(
                function ($data): bool {
                    $this->assertArrayHasKey('error', $data);
                    $this->assertNotNull($data['error']);
                    $this->assertSame('account-missing', $data['error']);
                    return true;
                }
            ))
            ->willReturn('<html>Account Not Found</html>');

        $response = $this->handler->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testSessionIsClearedAndRegeneratedOnValidToken(): void
    {
        $token = 'valid-token-123';

        $session = $this->createMock(SessionInterface::class);
        $session->expects($this->once())->method('clear');
        $session->expects($this->once())->method('regenerate');

        $request = (new ServerRequest([], [], '/signup/confirm/' . $token, 'GET'))
            ->withAttribute('token', $token)
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $session);

        $this->userService->method('activateAccount')->willReturn(true);
        $this->renderer->method('render')->willReturn('<html></html>');

        $this->handler->handle($request);
    }
}
