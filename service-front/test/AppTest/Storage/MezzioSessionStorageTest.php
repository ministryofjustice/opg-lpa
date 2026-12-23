<?php

declare(strict_types=1);

namespace AppTest\Storage;

use App\Model\Service\Authentication\Identity\User;
use App\Storage\MezzioSessionStorage;
use DateTime;
use Mezzio\Session\SessionInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class MezzioSessionStorageTest extends TestCase
{
    private SessionInterface&Stub $session;
    private MezzioSessionStorage $storage;

    protected function setUp(): void
    {
        $this->session = $this->createStub(SessionInterface::class);
        $this->storage = new MezzioSessionStorage();
    }

    public function testIsEmptyWhenNoSessionSet(): void
    {
        $this->assertTrue($this->storage->isEmpty());
    }

    public function testIsEmptyWhenSessionHasNoIdentityKey(): void
    {
        $this->session->method('has')->willReturn(false);
        $this->storage->setSession($this->session);

        $this->assertTrue($this->storage->isEmpty());
    }

    public function testIsNotEmptyWhenSessionHasIdentity(): void
    {
        $this->session->method('has')->willReturn(true);
        $this->storage->setSession($this->session);

        $this->assertFalse($this->storage->isEmpty());
    }

    public function testReadReturnsNullWhenNoSession(): void
    {
        $this->assertNull($this->storage->read());
    }

    public function testReadReturnsNullWhenNoIdentityKey(): void
    {
        $this->session->method('has')->willReturn(false);
        $this->storage->setSession($this->session);

        $this->assertNull($this->storage->read());
    }

    public function testReadReturnsNullWhenIdentityDataInvalid(): void
    {
        $this->session->method('has')->willReturn(true);
        $this->session->method('get')->willReturn(['incomplete' => 'data']);
        $this->storage->setSession($this->session);

        $this->assertNull($this->storage->read());
    }

    public function testReadReturnsUserWithCorrectData(): void
    {
        $tokenExpiresAt = new DateTime('+1 hour');
        $lastLogin      = new DateTime('2026-01-01T10:00:00+00:00');

        $this->session->method('has')->willReturn(true);
        $this->session->method('get')->willReturn([
            'userId'         => 'user-123',
            'token'          => 'my-token',
            'tokenExpiresAt' => $tokenExpiresAt->format('c'),
            'lastLogin'      => $lastLogin->format('c'),
        ]);
        $this->storage->setSession($this->session);

        $user = $this->storage->read();

        $this->assertInstanceOf(User::class, $user);
        $this->assertSame('user-123', $user->id());
        $this->assertSame('my-token', $user->token());
        $this->assertNotNull($user->tokenExpiresAt());
    }

    public function testWriteDoesNothingWithNoSession(): void
    {
        $user = new User('user-1', 'token', 3600, new DateTime());
        // Should not throw
        $this->storage->write($user);
        $this->assertTrue(true);
    }

    public function testWriteDoesNothingWithNonUserContents(): void
    {
        $session = $this->createMock(SessionInterface::class);
        $session->expects($this->never())->method('set');
        $this->storage->setSession($session);

        $this->storage->write('not a user');
    }

    public function testWritePersistsUserDataToSession(): void
    {
        $lastLogin = new DateTime('2026-01-01T10:00:00+00:00');
        $user      = new User('user-123', 'my-token', 3600, $lastLogin);

        $session = $this->createMock(SessionInterface::class);
        $session->expects($this->once())
            ->method('set')
            ->with('identity', $this->callback(function ($data): bool {
                $this->assertSame('user-123', $data['userId']);
                $this->assertSame('my-token', $data['token']);
                $this->assertArrayHasKey('tokenExpiresAt', $data);
                $this->assertNotNull($data['tokenExpiresAt']);
                $this->assertArrayHasKey('lastLogin', $data);
                $this->assertNotNull($data['lastLogin']);
                return true;
            }));
        $this->storage->setSession($session);

        $this->storage->write($user);
    }

    public function testClearDoesNothingWithNoSession(): void
    {
        // Should not throw
        $this->storage->clear();
        $this->assertTrue(true);
    }

    public function testClearUnsetsIdentityKey(): void
    {
        $session = $this->createMock(SessionInterface::class);
        $session->expects($this->once())->method('unset')->with('identity');
        $this->storage->setSession($session);

        $this->storage->clear();
    }
}
