<?php

declare(strict_types=1);

namespace AppTest\Service\Session;

use App\Service\Redis\RedisClient;
use App\Service\Session\FilteringSaveHandler;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class FilteringSaveHandlerTest extends TestCase
{
    private RedisClient&Stub $redisClient;
    private LoggerInterface&Stub $logger;
    private FilteringSaveHandler $handler;

    protected function setUp(): void
    {
        $this->redisClient = $this->createStub(RedisClient::class);
        $this->logger = $this->createStub(LoggerInterface::class);
        $this->handler = new FilteringSaveHandler($this->redisClient, [], $this->logger);
    }

    public function testOpenDelegatesToRedisClient(): void
    {
        $redisClient = $this->createMock(RedisClient::class);
        $handler = new FilteringSaveHandler($redisClient, [], $this->logger);
        $redisClient->expects($this->once())
            ->method('open')
            ->willReturn(true);

        $this->assertTrue($handler->open('', 'PHPSESSID'));
    }

    public function testCloseDelegatesToRedisClient(): void
    {
        $redisClient = $this->createMock(RedisClient::class);
        $handler = new FilteringSaveHandler($redisClient, [], $this->logger);
        $redisClient->expects($this->once())
            ->method('close')
            ->willReturn(true);

        $this->assertTrue($handler->close());
    }

    public function testReadReturnsValueFromRedisUsingPrefixedKey(): void
    {
        $redisClient = $this->createMock(RedisClient::class);
        $handler = new FilteringSaveHandler($redisClient, [], $this->logger);
        $redisClient->expects($this->once())
            ->method('read')
            ->with('PHPREDIS_SESSION:abc123')
            ->willReturn('stored-session-data');

        $this->assertSame('stored-session-data', $handler->read('abc123'));
    }

    public function testWriteWithoutFiltersWritesToRedis(): void
    {
        $redisClient = $this->createMock(RedisClient::class);
        $handler = new FilteringSaveHandler($redisClient, [], $this->logger);
        $redisClient->expects($this->once())
            ->method('write')
            ->with('PHPREDIS_SESSION:abc123', 'session-data')
            ->willReturn(true);

        $this->assertTrue($handler->write('abc123', 'session-data'));
    }

    public function testWriteWithFilterReturningFalseDoesNotWriteAndReturnsTrue(): void
    {
        $redisClient = $this->createMock(RedisClient::class);
        $handler = new FilteringSaveHandler($redisClient, [static fn (): bool => false], $this->logger);

        $redisClient->expects($this->never())->method('write');

        $this->assertTrue($handler->write('abc123', 'session-data'));
    }

    public function testWriteWithFilterReturningTrueWritesToRedis(): void
    {
        $redisClient = $this->createMock(RedisClient::class);
        $handler = new FilteringSaveHandler($redisClient, [static fn (): bool => true], $this->logger);

        $redisClient->expects($this->once())
            ->method('write')
            ->with('PHPREDIS_SESSION:abc123', 'session-data')
            ->willReturn(true);

        $this->assertTrue($handler->write('abc123', 'session-data'));
    }

    public function testDestroyDelegatesToRedisClient(): void
    {
        $redisClient = $this->createMock(RedisClient::class);
        $handler = new FilteringSaveHandler($redisClient, [], $this->logger);
        $redisClient->expects($this->once())
            ->method('destroy')
            ->with('PHPREDIS_SESSION:abc123')
            ->willReturn(true);

        $this->assertTrue($handler->destroy('abc123'));
    }

    public function testGcReturnsOne(): void
    {
        $this->assertSame(1, $this->handler->gc(3600));
    }

    public function testAddFilterReturnsSelf(): void
    {
        $this->assertSame($this->handler, $this->handler->addFilter(static fn (): bool => true));
    }
}
