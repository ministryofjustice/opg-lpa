<?php

declare(strict_types=1);

namespace AppTest\Service\System;

use App\Service\AddressLookup\OrdnanceSurvey;
use App\Service\ApiClient\Client as ApiClient;
use App\Service\Mail\Transport\MailTransportInterface;
use App\Service\Redis\RedisClient;
use App\Service\System\StatusService;
use Aws\DynamoDb\DynamoDbClient;
use Aws\Result;
use Exception;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Redis;
use ReflectionMethod;
use SessionHandlerInterface;

use function json_encode;
use function time;

final class StatusServiceTest extends TestCase
{
    private Stub&ApiClient $apiClient;
    private Stub&ClientInterface $httpClient;
    private Stub&DynamoDbClient $dynamoDbClient;
    private Stub&SessionHandlerInterface $sessionSaveHandler;
    private Stub&MailTransportInterface $mailTransport;
    private Stub&OrdnanceSurvey $ordnanceSurveyClient;
    private Stub&RedisClient $redisClient;
    private array $config;

    protected function setUp(): void
    {
        $this->apiClient            = $this->createStub(ApiClient::class);
        $this->httpClient           = $this->createStub(ClientInterface::class);
        $this->dynamoDbClient       = $this->createStub(DynamoDbClient::class);
        $this->sessionSaveHandler   = $this->createStub(SessionHandlerInterface::class);
        $this->mailTransport        = $this->createStub(MailTransportInterface::class);
        $this->ordnanceSurveyClient = $this->createStub(OrdnanceSurvey::class);
        $this->redisClient          = $this->createStub(RedisClient::class);
        $this->config               = [
            'admin'    => [
                'dynamodb' => [
                    'settings' => [
                        'table_name' => 'status-table',
                    ],
                ],
            ],
            'redis'    => [
                'ordnance_survey' => [
                    'max_call_per_min' => 6,
                ],
            ],
            'alphagov' => [
                'pay' => ['url' => 'http://pay.example.com'],
            ],
        ];
    }

    public function testConstructInstantiatesService(): void
    {
        $service = $this->createService();

        $this->assertInstanceOf(StatusService::class, $service);
    }

    public function testCheckApiReturnsPassResultOnSuccessfulPing(): void
    {
        $this->apiClient = $this->createMock(ApiClient::class);

        $this->apiClient->expects($this->once())
            ->method('httpGet')
            ->with('/ping')
            ->willReturn([
                'ok'      => true,
                'service' => 'api',
            ]);

        $result = $this->invokePrivate($this->createService(), 'checkApi');

        $this->assertSame([
            'ok'      => true,
            'details' => [
                'response_code' => 200,
                'service'       => 'api',
            ],
        ], $result);
    }

    public function testCheckApiReturnsFailResultOnException(): void
    {
        $this->apiClient = $this->createMock(ApiClient::class);

        $this->apiClient->expects($this->once())
            ->method('httpGet')
            ->with('/ping')
            ->willThrowException(new Exception('API unavailable'));

        $result = $this->invokePrivate($this->createService(), 'checkApi');

        $this->assertFalse($result['ok']);
        $this->assertSame(500, $result['details']['response_code']);
    }

    public function testCheckSessionReturnsPassWithoutHandlerAndFailWhenOpenFails(): void
    {
        $this->sessionSaveHandler = $this->createMock(SessionHandlerInterface::class);

        $serviceWithoutHandler     = new StatusService($this->apiClient, $this->httpClient);
        $serviceWithFailingHandler = new StatusService(
            $this->apiClient,
            $this->httpClient,
            null,
            $this->sessionSaveHandler,
        );

        $this->sessionSaveHandler->expects($this->once())
            ->method('open')
            ->with('', '')
            ->willReturn(false);

        $this->assertSame(
            ['ok' => true],
            $this->invokePrivate($serviceWithoutHandler, 'checkSession')
        );
        $this->assertSame(
            ['ok' => false],
            $this->invokePrivate($serviceWithFailingHandler, 'checkSession')
        );
    }

    public function testCheckMailReturnsTransportHealthcheckOrPassWhenMissing(): void
    {
        $this->mailTransport = $this->createMock(MailTransportInterface::class);

        $this->mailTransport->expects($this->once())
            ->method('healthcheck')
            ->willReturn(['ok' => false]);

        $serviceWithMail    = new StatusService(
            $this->apiClient,
            $this->httpClient,
            null,
            null,
            $this->mailTransport,
        );
        $serviceWithoutMail = new StatusService($this->apiClient, $this->httpClient);

        $this->assertSame(
            ['ok' => false],
            $this->invokePrivate($serviceWithMail, 'checkMail')
        );
        $this->assertSame(
            ['ok' => true],
            $this->invokePrivate($serviceWithoutMail, 'checkMail')
        );
    }

    public function testCheckPayReturnsPassResultOnSuccessfulPing(): void
    {
        $this->httpClient = $this->createMock(ClientInterface::class);

        $response = $this->createStub(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn(200);

        $this->httpClient->expects($this->once())
            ->method('sendRequest')
            ->willReturnCallback(function (RequestInterface $r) use ($response): Stub&ResponseInterface {
                $this->assertSame('GET', $r->getMethod());
                $this->assertSame('http://pay.example.com/healthcheck', (string) $r->getUri());
                return $response;
            });

        $result = $this->createService()->checkPay();

        $this->assertSame([
            'ok'      => true,
            'details' => [
                'url'           => 'http://pay.example.com/healthcheck',
                'response_code' => 200,
            ],
        ], $result);
    }

    public function testCheckApiDependenciesReturnsPassResultOnSuccessfulPing(): void
    {
        $this->apiClient = $this->createMock(ApiClient::class);

        $this->apiClient->expects($this->once())
            ->method('httpGet')
            ->with('/health-check/dependencies')
            ->willReturn([
                'ok'    => true,
                'other' => 'data',
            ]);

        $result = $this->createService()->checkApiDependencies();

        $this->assertSame([
            'ok'      => true,
            'details' => [
                'other' => 'data',
            ],
        ], $result);
    }

    public function testCheckDynamoReturnsPassForActiveTable(): void
    {
        $this->dynamoDbClient = $this->createMock(DynamoDbClient::class);

        $result = $this->createStub(Result::class);
        $result->method('toArray')->willReturn([
            '@metadata' => ['statusCode' => 200],
            'Table'     => ['TableStatus' => 'UPDATING'],
        ]);

        $this->dynamoDbClient->expects($this->once())
            ->method('__call')
            ->with('describeTable', [['TableName' => 'status-table']])
            ->willReturn($result);

        $this->assertSame(
            ['ok' => true],
            $this->invokePrivate($this->createService(), 'checkDynamo')
        );
    }

    public function testCheckDynamoReturnsFailWhenDescribeTableThrows(): void
    {
        $this->dynamoDbClient = $this->createMock(DynamoDbClient::class);

        $this->dynamoDbClient->expects($this->once())
            ->method('__call')
            ->with('describeTable', [['TableName' => 'status-table']])
            ->willThrowException(new Exception('Dynamo unavailable'));

        $this->assertSame(
            ['ok' => false],
            $this->invokePrivate($this->createService(), 'checkDynamo')
        );
    }

    public function testCheckOrdnanceSurveyReturnsCachedResultWithinRateLimit(): void
    {
        $this->ordnanceSurveyClient = $this->createMock(OrdnanceSurvey::class);
        $this->redisClient          = $this->createMock(RedisClient::class);

        $this->redisClient->expects($this->once())->method('open');
        $this->redisClient->expects($this->exactly(3))
            ->method('read')
            ->willReturnCallback(fn (string $key): string|Redis => match ($key) {
                'os_last_call' => (string) time(),
                'os_last_status' => '1',
                'os_last_details' => json_encode(['postcode' => 'SW1A 1AA']),
            });
        $this->redisClient->expects($this->once())->method('close');
        $this->ordnanceSurveyClient->expects($this->never())->method('lookupPostcode');

        $result = $this->invokePrivate($this->createService(), 'checkOrdnanceSurvey');

        $this->assertTrue($result['ok']);
        $this->assertTrue($result['cached']);
        $this->assertSame(['postcode' => 'SW1A 1AA'], $result['details']);
    }

    public function testCallOrdnanceSurveyCachesSuccessfulLookup(): void
    {
        $this->ordnanceSurveyClient = $this->createMock(OrdnanceSurvey::class);
        $this->redisClient          = $this->createMock(RedisClient::class);

        $lookupResult = [
            [
                'line1'    => '10 Downing Street',
                'line2'    => 'Westminster',
                'line3'    => 'London',
                'postcode' => 'SW1A 1AA',
            ],
        ];

        $this->ordnanceSurveyClient->expects($this->once())
            ->method('lookupPostcode')
            ->with('SW1A 1AA')
            ->willReturn($lookupResult);
        $this->ordnanceSurveyClient->expects($this->once())
            ->method('verify')
            ->with($lookupResult)
            ->willReturn(true);
        $this->redisClient->expects($this->exactly(3))
            ->method('write')
            ->willReturnCallback(function (string $key, string $value): bool {
                return match ($key) {
                    'os_last_call' => $value === '123',
                    'os_last_status' => $value === '1',
                    'os_last_details' => $value === json_encode([
                        'line1'    => '10 Downing Street',
                        'line2'    => 'Westminster',
                        'line3'    => 'London',
                        'postcode' => 'SW1A 1AA',
                    ]),
                    default => false,
                };
            });
        $this->redisClient->expects($this->once())->method('close');

        $result = $this->invokePrivate($this->createService(), 'callOrdnanceSurvey', [123]);

        $this->assertSame([
            'ok'      => true,
            'cached'  => false,
            'details' => $lookupResult[0],
        ], $result);
    }

    public function testCallOrdnanceSurveyReturnsFailWhenLookupThrows(): void
    {
        $this->ordnanceSurveyClient = $this->createMock(OrdnanceSurvey::class);
        $this->redisClient          = $this->createMock(RedisClient::class);

        $this->ordnanceSurveyClient->expects($this->once())
            ->method('lookupPostcode')
            ->with('SW1A 1AA')
            ->willThrowException(new Exception('OS unavailable'));
        $this->redisClient->expects($this->exactly(3))
            ->method('write')
            ->willReturnCallback(function (string $key, string $value): bool {
                return match ($key) {
                    'os_last_call' => $value === '321',
                    'os_last_status' => $value === '',
                    'os_last_details' => $value === json_encode(''),
                    default => false,
                };
            });
        $this->redisClient->expects($this->once())->method('close');

        $result = $this->invokePrivate($this->createService(), 'callOrdnanceSurvey', [321]);

        $this->assertSame([
            'ok'      => false,
            'cached'  => false,
            'details' => '',
        ], $result);
    }

    private function createService(): StatusService
    {
        return new StatusService(
            $this->apiClient,
            $this->httpClient,
            $this->dynamoDbClient,
            $this->sessionSaveHandler,
            $this->mailTransport,
            $this->ordnanceSurveyClient,
            $this->redisClient,
            $this->config,
        );
    }

    private function invokePrivate(StatusService $service, string $methodName, array $arguments = []): mixed
    {
        $method = new ReflectionMethod($service, $methodName);

        return $method->invokeArgs($service, $arguments);
    }
}
