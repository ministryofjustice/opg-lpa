<?php

declare(strict_types=1);

namespace AppTest\Authentication\Adapter;

use App\Authentication\Adapter\LpaAuthAdapter;
use App\Service\ApiClient\Client;
use App\Service\ApiClient\Exception\ApiException;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class LpaAuthAdapterTest extends TestCase
{
    private Client&MockObject $client;
    private LpaAuthAdapter $adapter;

    protected function setUp(): void
    {
        $this->client = $this->createMock(Client::class);
        $this->adapter = new LpaAuthAdapter($this->client);
    }

    public function testGetSessionExpiryReturnsApiResponse(): void
    {
        $this->client->expects($this->once())
            ->method('httpGet')
            ->with('/v2/session-expiry', [], true, true, ['CheckedToken' => 'token-abc'])
            ->willReturn(['valid' => true, 'remainingSeconds' => 120]);

        $this->assertSame(['valid' => true, 'remainingSeconds' => 120], $this->adapter->getSessionExpiry('token-abc'));
    }

    public function testGetSessionExpiryReturnsNullWhenApiThrows(): void
    {
        $this->client->method('httpGet')->willThrowException($this->makeApiException(401, 'expired'));

        $this->assertNull($this->adapter->getSessionExpiry('token-abc'));
    }

    public function testSetSessionExpiryReturnsApiResponse(): void
    {
        $this->client->expects($this->once())
            ->method('httpPost')
            ->with('/v2/session-set-expiry', ['expireInSeconds' => 600], ['CheckedToken' => 'token-abc'])
            ->willReturn(['valid' => true, 'remainingSeconds' => 600]);

        $this->assertSame(['valid' => true, 'remainingSeconds' => 600], $this->adapter->setSessionExpiry('token-abc', 600));
    }

    public function testSetSessionExpiryReturnsApiErrorMessageWhenApiThrows(): void
    {
        $this->client->method('httpPost')->willThrowException($this->makeApiException(400, 'bad-expiry'));

        $this->assertSame('bad-expiry', $this->adapter->setSessionExpiry('token-abc', 600));
    }

    private function makeApiException(int $statusCode, string $message): ApiException
    {
        return new ApiException(new Response($statusCode, [], json_encode(['detail' => $message], JSON_THROW_ON_ERROR)), $message);
    }
}
