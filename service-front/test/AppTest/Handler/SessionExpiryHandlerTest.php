<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Handler\SessionExpiryHandler;
use App\Storage\MezzioSessionStorage;
use App\Authentication\Adapter\LpaAuthAdapter;
use App\Model\Service\Authentication\Identity\User;
use DateTime;
use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\Response\JsonResponse;
use Laminas\Diactoros\ServerRequest;
use Mezzio\Session\SessionInterface;
use Mezzio\Session\SessionMiddleware;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class SessionExpiryHandlerTest extends TestCase
{
    private LpaAuthAdapter&Stub $authAdapter;
    private MezzioSessionStorage&Stub $sessionStorage;
    private SessionInterface&Stub $session;
    private SessionExpiryHandler $handler;

    protected function setUp(): void
    {
        $this->buildFixtures();
    }

    /** @param list<string> $mocks properties that need expectations in the calling test */
    private function buildFixtures(array $mocks = []): void
    {
        $this->authAdapter = in_array('authAdapter', $mocks, true)
            ? $this->createMock(LpaAuthAdapter::class)
            : $this->createStub(LpaAuthAdapter::class);
        $this->sessionStorage = in_array('sessionStorage', $mocks, true)
            ? $this->createMock(MezzioSessionStorage::class)
            : $this->createStub(MezzioSessionStorage::class);
        $this->session = in_array('session', $mocks, true)
            ? $this->createMock(SessionInterface::class)
            : $this->createStub(SessionInterface::class);

        $this->handler = new SessionExpiryHandler(
            $this->authAdapter,
            $this->sessionStorage,
        );
    }

    private function createRequest(): ServerRequest
    {
        return (new ServerRequest())
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $this->session);
    }

    public function testReturnsRemainingSecondsWhenSessionActive(): void
    {
        $this->buildFixtures(['authAdapter']);
        $identity = new User('user-123', 'test-token', 3600, new DateTime());
        $this->sessionStorage->method('read')->willReturn($identity);

        $this->authAdapter
            ->expects($this->once())
            ->method('getSessionExpiry')
            ->with('test-token')
            ->willReturn(['valid' => true, 'remainingSeconds' => 300]);

        $response = $this->handler->handle($this->createRequest());

        $this->assertInstanceOf(JsonResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());

        $body = json_decode((string)$response->getBody(), true);
        $this->assertEquals(['remainingSeconds' => 300], $body);
    }

    public function testReturns204WhenSessionExpired(): void
    {
        $this->buildFixtures(['authAdapter', 'sessionStorage', 'session']);
        $identity = new User('user-123', 'test-token', 3600, new DateTime());
        $this->sessionStorage->method('read')->willReturn($identity);

        $this->authAdapter
            ->expects($this->once())
            ->method('getSessionExpiry')
            ->willReturn(['valid' => false]);

        $this->sessionStorage->expects($this->once())->method('clear');
        $this->session->expects($this->once())->method('clear');
        $this->session->expects($this->once())->method('regenerate');

        $response = $this->handler->handle($this->createRequest());

        $this->assertInstanceOf(EmptyResponse::class, $response);
        $this->assertSame(204, $response->getStatusCode());
    }

    public function testReturns204WhenSessionExpiryReturnsNull(): void
    {
        $this->buildFixtures(['authAdapter']);
        $identity = new User('user-123', 'test-token', 3600, new DateTime());
        $this->sessionStorage->method('read')->willReturn($identity);

        $this->authAdapter
            ->expects($this->once())
            ->method('getSessionExpiry')
            ->willReturn(null);

        $response = $this->handler->handle($this->createRequest());

        $this->assertInstanceOf(EmptyResponse::class, $response);
        $this->assertSame(204, $response->getStatusCode());
    }

    public function testReturns204WhenNoIdentityInSession(): void
    {
        $this->buildFixtures(['authAdapter']);
        $this->sessionStorage->method('read')->willReturn(null);
        $this->authAdapter->expects($this->never())->method('getSessionExpiry');

        $response = $this->handler->handle($this->createRequest());

        $this->assertInstanceOf(EmptyResponse::class, $response);
        $this->assertSame(204, $response->getStatusCode());
    }
}
