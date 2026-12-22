<?php

declare(strict_types=1);

namespace AppTest\Authentication;

use App\Authentication\Adapter\LpaAuthAdapter;
use App\Authentication\AuthenticationService;
use App\Storage\MezzioSessionStorage;
use App\Model\Service\Authentication\Identity\User;
use Laminas\Authentication\Result;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class AuthenticationServiceTest extends TestCase
{
    private LpaAuthAdapter&Stub $adapter;
    private MezzioSessionStorage&Stub $storage;
    private AuthenticationService $service;

    protected function setUp(): void
    {
        $this->buildFixtures();
    }

    /** @param list<string> $mocks properties that need expectations in the calling test */
    private function buildFixtures(array $mocks = []): void
    {
        $this->adapter = in_array('adapter', $mocks, true)
            ? $this->createMock(LpaAuthAdapter::class)
            : $this->createStub(LpaAuthAdapter::class);
        $this->storage = in_array('storage', $mocks, true)
            ? $this->createMock(MezzioSessionStorage::class)
            : $this->createStub(MezzioSessionStorage::class);

        $this->service = new AuthenticationService($this->adapter);
        $this->service->setStorage($this->storage);
    }

    public function testSetEmailDelegatesToAdapter(): void
    {
        $this->buildFixtures(['adapter']);
        $this->adapter->expects($this->once())
            ->method('setEmail')
            ->with('test@example.com');

        $result = $this->service->setEmail('test@example.com');

        $this->assertSame($this->service, $result);
    }

    public function testSetPasswordDelegatesToAdapter(): void
    {
        $this->buildFixtures(['adapter']);
        $this->adapter->expects($this->once())
            ->method('setPassword')
            ->with('secret');

        $result = $this->service->setPassword('secret');

        $this->assertSame($this->service, $result);
    }

    public function testAuthenticateWritesIdentityToStorageOnSuccess(): void
    {
        $this->buildFixtures(['storage']);
        $identity = $this->createStub(User::class);
        $authResult = new Result(Result::SUCCESS, $identity);

        $this->adapter->method('authenticate')->willReturn($authResult);

        $this->storage->expects($this->once())
            ->method('write')
            ->with($identity);

        $result = $this->service->authenticate();

        $this->assertTrue($result->isValid());
        $this->assertSame($identity, $result->getIdentity());
    }

    public function testAuthenticateDoesNotWriteStorageOnFailure(): void
    {
        $this->buildFixtures(['storage']);
        $authResult = new Result(Result::FAILURE_CREDENTIAL_INVALID, null);

        $this->adapter->method('authenticate')->willReturn($authResult);

        $this->storage->expects($this->never())->method('write');

        $result = $this->service->authenticate();

        $this->assertFalse($result->isValid());
    }

    public function testVerifyReturnsTrueAndPersistsIdentityOnSuccess(): void
    {
        $this->buildFixtures(['adapter', 'storage']);
        $identity = $this->createStub(User::class);
        $authResult = new Result(Result::SUCCESS, $identity);

        $this->adapter->expects($this->once())
            ->method('authenticate')
            ->willReturn($authResult);

        $this->storage->expects($this->once())
            ->method('write')
            ->with($identity);

        $this->assertTrue($this->service->verify());
    }

    public function testVerifyReturnsFalseAndDoesNotWriteStorageOnFailure(): void
    {
        $this->buildFixtures(['adapter', 'storage']);
        $authResult = new Result(Result::FAILURE_CREDENTIAL_INVALID, null);

        $this->adapter->expects($this->once())
            ->method('authenticate')
            ->willReturn($authResult);

        $this->storage->expects($this->never())->method('write');

        $this->assertFalse($this->service->verify());
    }

    public function testGetIdentityReadsFromStorage(): void
    {
        $identity = $this->createStub(User::class);

        $this->storage->method('read')->willReturn($identity);

        $this->assertSame($identity, $this->service->getIdentity());
    }

    public function testGetIdentityReturnsNullWhenStorageEmpty(): void
    {
        $this->storage->method('read')->willReturn(null);

        $this->assertNull($this->service->getIdentity());
    }

    public function testGetIdentityReturnsNullWhenNoStorageSet(): void
    {
        $service = new AuthenticationService($this->adapter);
        // No setStorage() call

        $this->assertNull($service->getIdentity());
    }

    public function testHasIdentityReturnsTrueWhenIdentityPresent(): void
    {
        $identity = $this->createStub(User::class);
        $this->storage->method('read')->willReturn($identity);

        $this->assertTrue($this->service->hasIdentity());
    }

    public function testHasIdentityReturnsFalseWhenNoIdentity(): void
    {
        $this->storage->method('read')->willReturn(null);

        $this->assertFalse($this->service->hasIdentity());
    }

    public function testClearIdentityDelegatesToStorage(): void
    {
        $this->buildFixtures(['storage']);
        $this->storage->expects($this->once())->method('clear');

        $this->service->clearIdentity();
    }

    public function testGetSessionExpiryReturnsRemainingSeconds(): void
    {
        $this->buildFixtures(['adapter']);
        $identity = $this->createStub(User::class);
        $identity->method('token')->willReturn('abc123');

        $this->storage->method('read')->willReturn($identity);

        $this->adapter->expects($this->once())
            ->method('getSessionExpiry')
            ->with('abc123')
            ->willReturn(['valid' => true, 'remainingSeconds' => 1200]);

        $this->assertSame(1200, $this->service->getSessionExpiry());
    }

    public function testGetSessionExpiryReturnsNullWhenNoIdentity(): void
    {
        $this->storage->method('read')->willReturn(null);

        $this->assertNull($this->service->getSessionExpiry());
    }

    public function testGetSessionExpiryReturnsNullWhenTokenEmpty(): void
    {
        $identity = $this->createStub(User::class);
        $identity->method('token')->willReturn('');

        $this->storage->method('read')->willReturn($identity);

        $this->assertNull($this->service->getSessionExpiry());
    }

    public function testGetSessionExpiryReturnsNullWhenAdapterReturnsInvalid(): void
    {
        $identity = $this->createStub(User::class);
        $identity->method('token')->willReturn('abc123');

        $this->storage->method('read')->willReturn($identity);
        $this->adapter->method('getSessionExpiry')->willReturn(['valid' => false]);

        $this->assertNull($this->service->getSessionExpiry());
    }

    public function testGetSessionExpiryReturnsNullWhenAdapterReturnsUnexpected(): void
    {
        $identity = $this->createStub(User::class);
        $identity->method('token')->willReturn('abc123');

        $this->storage->method('read')->willReturn($identity);
        $this->adapter->method('getSessionExpiry')->willReturn(null);

        $this->assertNull($this->service->getSessionExpiry());
    }

    public function testSetSessionExpiryReturnsRemainingSeconds(): void
    {
        $this->buildFixtures(['adapter']);
        $identity = $this->createStub(User::class);
        $identity->method('token')->willReturn('abc123');

        $this->storage->method('read')->willReturn($identity);

        $this->adapter->expects($this->once())
            ->method('setSessionExpiry')
            ->with('abc123', 600)
            ->willReturn(['valid' => true, 'remainingSeconds' => 600]);

        $this->assertSame(600, $this->service->setSessionExpiry(600));
    }

    public function testSetSessionExpiryReturnsNullWhenNoToken(): void
    {
        $identity = $this->createStub(User::class);
        $identity->method('token')->willReturn('');

        $this->storage->method('read')->willReturn($identity);

        $this->assertNull($this->service->setSessionExpiry(600));
    }

    public function testSetSessionExpiryReturnsNullWhenAdapterFails(): void
    {
        $identity = $this->createStub(User::class);
        $identity->method('token')->willReturn('abc123');

        $this->storage->method('read')->willReturn($identity);
        $this->adapter->method('setSessionExpiry')->willReturn(null);

        $this->assertNull($this->service->setSessionExpiry(600));
    }

    public function testRefreshSharedSpaceIdUpdatesIdentityAndPersistsToStorage(): void
    {
        $this->buildFixtures(['storage']);
        $identity = $this->createMock(User::class);

        $this->storage->method('read')->willReturn($identity);

        $identity->expects($this->once())
            ->method('setSharedSpaceId')
            ->with('shared-space-1');

        $this->storage->expects($this->once())
            ->method('write')
            ->with($identity);

        $this->service->refreshSharedSpaceId('shared-space-1');
    }

    public function testRefreshSharedSpaceIdDoesNothingWhenNoIdentity(): void
    {
        $this->buildFixtures(['storage']);
        $this->storage->method('read')->willReturn(null);

        $this->storage->expects($this->never())->method('write');

        $this->service->refreshSharedSpaceId('shared-space-1');
    }

    public function testRefreshSharedSpaceIdDoesNothingWhenNoStorageSet(): void
    {
        $service = new AuthenticationService($this->adapter);
        // No setStorage() call

        // Should not throw, and there's no storage to assert against.
        $service->refreshSharedSpaceId('shared-space-1');

        $this->assertNull($service->getIdentity());
    }
}
