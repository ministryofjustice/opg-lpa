<?php

declare(strict_types=1);

namespace AppTest\Service\ApiClient;

use App\Service\ApiClient\Client;
use App\Service\ApiClient\Exception\ApiException;
use Http\Client\HttpClient as HttpClientInterface;
use MakeShared\Telemetry\Tracer;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Log\LoggerInterface;

final class ClientTest extends TestCase
{
    private HttpClientInterface&MockObject $httpClient;
    private LoggerInterface&MockObject $logger;

    protected function setUp(): void
    {
        $this->httpClient = $this->createMock(HttpClientInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);
    }

    public function testConstructStoresDependenciesAndDefaults(): void
    {
        $client = $this->createClient(['Token' => 'initial-token']);

        $baseUri = new \ReflectionProperty($client, 'apiBaseUri');
        $headers = new \ReflectionProperty($client, 'defaultHeaders');

        $this->assertSame('https://api.example', $baseUri->getValue($client));
        $this->assertSame(['Token' => 'initial-token'], $headers->getValue($client));
    }

    public function testUpdateTokenUpdatesDefaultHeaders(): void
    {
        $client = $this->createClient(['Token' => 'old-token']);

        $client->updateToken('new-token');

        $headers = new \ReflectionProperty($client, 'defaultHeaders');

        $this->assertSame('new-token', $headers->getValue($client)['Token']);
    }

    public function testHttpGetSendsRequestAndReturnsDecodedJson(): void
    {
        $client = $this->createClient(['Token' => 'secret-token']);

        $this->httpClient->expects($this->once())
            ->method('sendRequest')
            ->willReturnCallback(static function (RequestInterface $request): \Psr\Http\Message\ResponseInterface {
                self::assertSame('GET', $request->getMethod());
                self::assertSame('https://api.example/users?active=1', (string) $request->getUri());
                self::assertSame('secret-token', $request->getHeaderLine('Token'));
                self::assertSame('yes', $request->getHeaderLine('X-Test'));
                return $this->makeResponse(200, '{"id":1}');
            });

        $this->assertSame(
            ['id' => 1],
            $client->httpGet('/users', ['active' => 1, 'ignored' => null], true, false, ['X-Test' => 'yes'])
        );
    }

    public function testHttpGetReturnsNullForNoContentResponse(): void
    {
        $client = $this->createClient();

        $this->httpClient->expects($this->once())
            ->method('sendRequest')
            ->willReturn($this->makeResponse(204, ''));

        $this->assertNull($client->httpGet('/users'));
    }

    public function testHttpPostSendsJsonPayloadAndReturnsDecodedJson(): void
    {
        $client = $this->createClient(['Token' => 'secret-token']);

        $this->httpClient->expects($this->once())
            ->method('sendRequest')
            ->willReturnCallback(static function (RequestInterface $request): \Psr\Http\Message\ResponseInterface {
                self::assertSame('POST', $request->getMethod());
                self::assertSame('https://api.example/users', (string) $request->getUri());
                self::assertSame('secret-token', $request->getHeaderLine('Token'));
                self::assertSame('yes', $request->getHeaderLine('X-Test'));
                self::assertSame('{"name":"Alice"}', (string) $request->getBody());
                return $this->makeResponse(201, '{"created":true}');
            });

        $this->assertSame(
            ['created' => true],
            $client->httpPost('/users', ['name' => 'Alice'], ['X-Test' => 'yes'])
        );
    }

    public function testHttpPutReturnsNullForNoContentResponse(): void
    {
        $client = $this->createClient();

        $this->httpClient->expects($this->once())
            ->method('sendRequest')
            ->willReturnCallback(static function (RequestInterface $request): \Psr\Http\Message\ResponseInterface {
                self::assertSame('PUT', $request->getMethod());
                self::assertSame('https://api.example/users/1', (string) $request->getUri());
                self::assertSame('{"name":"Bob"}', (string) $request->getBody());
                return $this->makeResponse(204, '');
            });

        $this->assertNull($client->httpPut('/users/1', ['name' => 'Bob']));
    }

    public function testHttpPatchSendsPatchRequestAndReturnsDecodedJson(): void
    {
        $client = $this->createClient();

        $this->httpClient->expects($this->once())
            ->method('sendRequest')
            ->willReturnCallback(static function (RequestInterface $request): \Psr\Http\Message\ResponseInterface {
                self::assertSame('PATCH', $request->getMethod());
                self::assertSame('https://api.example/users/1', (string) $request->getUri());
                self::assertSame('{"enabled":true}', (string) $request->getBody());
                return $this->makeResponse(200, '{"updated":true}');
            });

        $this->assertSame(['updated' => true], $client->httpPatch('/users/1', ['enabled' => true]));
    }

    public function testHttpDeleteSendsDeleteRequestAndReturnsNull(): void
    {
        $client = $this->createClient();

        $this->httpClient->expects($this->once())
            ->method('sendRequest')
            ->willReturnCallback(static function (RequestInterface $request): \Psr\Http\Message\ResponseInterface {
                self::assertSame('DELETE', $request->getMethod());
                self::assertSame('https://api.example/users/1', (string) $request->getUri());
                return $this->makeResponse(204, '');
            });

        $this->assertNull($client->httpDelete('/users/1'));
    }

    public function testBuildHeadersMergesDefaultsAnonymousModeAndTracerHeader(): void
    {
        $tracer = $this->createMock(Tracer::class);
        $tracer->expects($this->once())
            ->method('getTraceHeaderToForward')
            ->willReturn('Root=1;Parent=2;Sampled=1');

        $client = $this->createClient([
            'Token' => 'secret-token',
            'Accept-Language' => 'cy',
            'X-Null' => null,
        ], $tracer);

        $headers = $this->invokePrivateMethod($client, 'buildHeaders', [['X-Test' => 'yes'], true]);

        $this->assertSame('application/json, application/problem+json', $headers['Accept']);
        $this->assertSame('cy', $headers['Accept-Language']);
        $this->assertSame('application/json; charset=utf-8', $headers['Content-Type']);
        $this->assertSame('LPA-FRONT', $headers['User-Agent']);
        $this->assertSame('yes', $headers['X-Test']);
        $this->assertSame('Root=1;Parent=2;Sampled=1', $headers['X-Trace-Id']);
        $this->assertArrayNotHasKey('Token', $headers);
        $this->assertArrayNotHasKey('X-Null', $headers);
    }

    public function testHandleResponseReturnsDecodedArray(): void
    {
        $client = $this->createClient();

        $result = $this->invokePrivateMethod($client, 'handleResponse', [$this->makeResponse(200, '{"ok":true}')]);

        $this->assertSame(['ok' => true], $result);
    }

    public function testHandleResponseReturnsRawBodyWhenJsonDisabled(): void
    {
        $client = $this->createClient();

        $result = $this->invokePrivateMethod($client, 'handleResponse', [$this->makeResponse(200, 'plain-text'), false]);

        $this->assertSame('plain-text', $result);
    }

    public function testHandleResponseThrowsApiExceptionForMalformedJson(): void
    {
        $client = $this->createClient();

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('Malformed JSON response from server');

        $this->invokePrivateMethod($client, 'handleResponse', [$this->makeResponse(200, 'not-json')]);
    }

    public function testHandleResponseLogsDiagnosticsAtWarningForMalformedJson(): void
    {
        $client = $this->createClient();

        $this->logger->expects($this->once())
            ->method('warning')
            ->with(
                'Malformed JSON response from server',
                $this->callback(static function (array $context): bool {
                    return $context['error_code'] === 'API_CLIENT_MALFORMED_JSON'
                        && $context['status'] === 200
                        && $context['body_length'] === 8
                        && $context['json_error'] !== 'No error'
                        && $context['body_preview'] === 'not-json';
                })
            );

        $this->expectException(ApiException::class);

        $this->invokePrivateMethod($client, 'handleResponse', [$this->makeResponse(200, 'not-json')]);
    }

    public function testHandleResponseBoundsTheLoggedBody(): void
    {
        $client = $this->createClient();
        $body   = '{"donor":{"name":"' . str_repeat('a', 500) . '"';

        $this->logger->expects($this->once())
            ->method('warning')
            ->with(
                'Malformed JSON response from server',
                $this->callback(static function (array $context) use ($body): bool {
                    self::assertSame(200, strlen($context['body_preview']));
                    self::assertSame(strlen($body), $context['body_length']);
                    return true;
                })
            );

        $this->expectException(ApiException::class);

        $this->invokePrivateMethod($client, 'handleResponse', [$this->makeResponse(200, $body)]);
    }

    public function testHandleErrorResponseLogsWarningAndThrowsApiException(): void
    {
        $client = $this->createClient();
        $response = $this->makeResponse(400, '{"detail":"bad request"}');

        $this->logger->expects($this->once())
            ->method('warning')
            ->with(
                'API client error response',
                $this->callback(static function (array $context) use ($response): bool {
                    self::assertSame('API_CLIENT_ERROR_RESPONSE', $context['error_code']);
                    self::assertSame(400, $context['status']);
                    self::assertSame(['detail' => 'bad request'], $context['responseBody']);
                    self::assertInstanceOf(\App\Service\ApiClient\Exception\ApiException::class, $context['exception']);
                    self::assertSame(400, $context['exception']->getStatusCode());
                    return true;
                })
            );

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('bad request');

        $this->invokePrivateMethod($client, 'handleErrorResponse', [$response]);
    }

    public function testHandleErrorResponseLogsErrorAndThrowsApiExceptionForServerError(): void
    {
        $client = $this->createClient();
        $response = $this->makeResponse(503, '{"detail":"server error"}');

        $this->logger->expects($this->once())
            ->method('error')
            ->with(
                'API client error response',
                $this->callback(static function (array $context): bool {
                    self::assertSame(503, $context['status']);
                    self::assertSame(['detail' => 'server error'], $context['responseBody']);
                    self::assertInstanceOf(\App\Service\ApiClient\Exception\ApiException::class, $context['exception']);
                    return true;
                })
            );

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('server error');

        $this->invokePrivateMethod($client, 'handleErrorResponse', [$response]);
    }

    private function createClient(array $defaultHeaders = [], ?Tracer $tracer = null): Client
    {
        return new Client($this->httpClient, 'https://api.example', $defaultHeaders, $tracer, $this->logger);
    }

    private function makeResponse(int $statusCode, string $body): ResponseInterface
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('__toString')->willReturn($body);

        $response = $this->createMock(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn($statusCode);
        $response->method('getBody')->willReturn($stream);

        return $response;
    }

    private function invokePrivateMethod(Client $client, string $method, array $arguments = []): mixed
    {
        $reflection = new \ReflectionMethod($client, $method);
        $reflection->setAccessible(true);

        return $reflection->invokeArgs($client, $arguments);
    }
}
