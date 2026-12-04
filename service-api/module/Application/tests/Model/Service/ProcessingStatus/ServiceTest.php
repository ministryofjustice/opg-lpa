<?php

namespace Application\Model\Service\ProcessingStatus;

use Aws\Credentials\CredentialsInterface;
use Aws\Signature\SignatureV4;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Response;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryTestCase;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\RequestInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

class ServiceTest extends MockeryTestCase
{
    private MockInterface|Client $httpClient;
    private MockInterface|CredentialsInterface $credentials;
    private MockInterface|SignatureV4 $awsSignature;
    private Service $service;
    private MockInterface|LoggerInterface $logger;

    public function setUp(): void
    {
        $this->httpClient = Mockery::mock(Client::class);
        $this->credentials = Mockery::mock(CredentialsInterface::class);
        $this->awsSignature = Mockery::mock(SignatureV4::class);
        $this->logger = Mockery::spy(LoggerInterface::class);

        $this->service = new Service();
        $this->service->setAwsSignatureV4($this->awsSignature);
        $this->service->setClient($this->httpClient);
        $this->service->setCredentials($this->credentials);
        $this->service->setConfig(['processing-status' => ['endpoint' => 'http://thing/processing-status/']]);
        $this->service->setLogger($this->logger);
    }

    private function setUpSigning(int $timesCalled = 1): void
    {
        // Return the request unchanged, so the tests can inspect what was sent
        $this->awsSignature->shouldReceive('signRequest')->times($timesCalled)->andReturnUsing(function ($request) {
            return $request;
        });
    }

    private function setUpResponse(string $body, int $httpStatus = 200): void
    {
        $this->setUpSigning();
        $this->httpClient->shouldReceive('send')
            ->once()
            ->andReturn(new Response($httpStatus, [], $body));
    }

    private function setUpLpa(array $lpa): void
    {
        $this->setUpResponse(json_encode(['A01000000000' => ['code' => 200, 'lpa' => $lpa]]));
    }

    public function testSetConfigBadConfig()
    {
        $this->expectException(RuntimeException::class);
        $this->service->setConfig([]);
    }

    public function testGetStatusesSendsOneSignedPostForAllIds()
    {
        $this->setUpSigning();
        $this->httpClient->shouldReceive('send')
            ->once()
            ->with(
                Mockery::on(function (RequestInterface $request) {
                    return $request->getMethod() === 'POST'
                        && (string) $request->getUri() === 'http://thing/processing-status/lpa-online-tool/lpas/statuses'
                        && $request->getHeaderLine('Content-Type') === 'application/json'
                        && (string) $request->getBody() === '{"ids":["A01000000000","A01000000001"]}';
                }),
                Mockery::on(fn (array $options) => $options['timeout'] === 10 && $options['http_errors'] === false),
            )
            ->andReturn(new Response(200, [], json_encode([
                'A01000000000' => ['code' => 200, 'lpa' => ['status' => 'Pending']],
                'A01000000001' => ['code' => 200, 'lpa' => ['status' => 'Perfect']],
            ])));

        $result = $this->service->getStatuses(['1000000000', '1000000001']);

        $this->assertEquals([
            1000000000 => ['deleted' => false, 'response' => ['status' => 'Received']],
            1000000001 => ['deleted' => false, 'response' => ['status' => 'Checking']],
        ], $result);
    }

    public function testGetStatusesSendsAtMostFiftyIdsPerRequest()
    {
        $ids = array_map('strval', range(3000000000, 3000000050));
        $batchSizes = [];

        $this->setUpSigning(2);
        $this->httpClient->shouldReceive('send')
            ->twice()
            ->andReturnUsing(function (RequestInterface $request) use (&$batchSizes) {
                $requestedIds = json_decode((string) $request->getBody(), true)['ids'];
                $batchSizes[] = count($requestedIds);

                return new Response(200, [], json_encode(array_fill_keys($requestedIds, ['code' => 404])));
            });

        $result = $this->service->getStatuses($ids);

        $this->assertSame([50, 1], $batchSizes);
        $this->assertCount(51, $result);
    }

    public function testGetStatusesNotFound()
    {
        $this->setUpResponse('{"A01000000000": {"code": 404}}');

        $this->assertEquals(
            [1000000000 => ['deleted' => false, 'response' => null]],
            $this->service->getStatuses(['1000000000']),
        );
    }

    public function testGetStatusesDeleted()
    {
        $this->setUpResponse('{"A01000000000": {"code": 410}}');

        $this->assertEquals(
            [1000000000 => ['deleted' => true, 'response' => null]],
            $this->service->getStatuses(['1000000000']),
        );
    }

    public function testGetStatusesKeepsHealthyIdsWhenOneFails()
    {
        $this->setUpResponse(json_encode([
            'A01000000000' => ['code' => 503],
            'A01000000001' => ['code' => 200, 'lpa' => ['status' => 'Pending']],
        ]));

        $this->assertEquals([
            1000000000 => ['deleted' => false, 'response' => null],
            1000000001 => ['deleted' => false, 'response' => ['status' => 'Received']],
        ], $this->service->getStatuses(['1000000000', '1000000001']));
    }

    public function testGetStatusesTreatsAMissingIdAsFailed()
    {
        $this->setUpResponse('{}');

        $this->assertEquals(
            [1000000000 => ['deleted' => false, 'response' => null]],
            $this->service->getStatuses(['1000000000']),
        );
    }

    public function testGetStatusesBadHttpStatusDegradesInsteadOfThrowing()
    {
        $this->setUpResponse('{}', 500);

        $this->assertEquals(
            [1000000000 => ['deleted' => false, 'response' => null]],
            $this->service->getStatuses(['1000000000']),
        );
    }

    public function testGetStatusesBadResponseJSONUnparseable()
    {
        $this->setUpResponse('{fooaooaoaoao');

        $this->assertEquals(
            [1000000000 => ['deleted' => false, 'response' => null]],
            $this->service->getStatuses(['1000000000']),
        );
    }

    public function testGetStatusesBadLpaNotArray()
    {
        $this->setUpResponse('{"A01000000000": {"code": 200, "lpa": "fooo"}}');

        $this->assertEquals(
            [1000000000 => ['deleted' => false, 'response' => null]],
            $this->service->getStatuses(['1000000000']),
        );
    }

    // e.g. the request times out or can't connect: nothing is known about any ID
    public function testGetStatusesRequestFailed()
    {
        $this->setUpSigning();
        $this->httpClient->shouldReceive('send')
            ->once()
            ->andThrow(new ConnectException('connection failed', Mockery::mock(RequestInterface::class)));

        $this->assertEquals([], $this->service->getStatuses(['2000000000']));
    }

    public function testGetProcessedStatusForRejected()
    {
        $this->setUpLpa(['status' => 'Rejected', 'rejectedDate' => '2019-02-11']);

        $this->assertEquals(
            [1000000000 => ['deleted' => false, 'response' => ['status' => 'Processed', 'rejectedDate' => '2019-02-11']]],
            $this->service->getStatuses(['1000000000']),
        );
    }

    public function testGetProcessedStatusForWithdrawn()
    {
        $this->setUpLpa(['status' => 'Withdrawn', 'withdrawnDate' => '2021-03-08']);

        $this->assertEquals(
            [1000000000 => ['deleted' => false, 'response' => ['status' => 'Processed', 'withdrawnDate' => '2021-03-08']]],
            $this->service->getStatuses(['1000000000']),
        );
    }

    public function testGetProcessedStatusForInvalid()
    {
        $this->setUpLpa(['status' => 'Invalid', 'invalidDate' => '2021-02-08']);

        $this->assertEquals(
            [1000000000 => ['deleted' => false, 'response' => ['status' => 'Processed', 'invalidDate' => '2021-02-08']]],
            $this->service->getStatuses(['1000000000']),
        );
    }

    public function testGetProcessedStatusForReturnUnpaid()
    {
        $this->setUpLpa(['status' => 'Return - unpaid', 'statusDate' => '2021-02-08']);

        $this->assertEquals(
            [1000000000 => [
                'deleted' => false,
                'response' => ['status' => 'Processed', 'dispatchDate' => '2021-02-08', 'returnUnpaid' => true],
            ]],
            $this->service->getStatuses(['1000000000']),
        );
    }

    public function testGetStatusesReceivedRegisteredAndDispatched()
    {
        $this->setUpLpa([
            'status' => 'Registered',
            'onlineLpaId' => 'A01000000000',
            'receiptDate' => '2021-05-01',
            'rejectedDate' => null,
            'dispatchDate' => '2021-05-03',
            'registrationDate' => '2021-05-02',
            'cancellationDate' => null,
            'invalidDate' => null,
            'withdrawnDate' => null,
            'statusDate' => '2021-05-03',
        ]);

        $this->assertEquals(
            [1000000000 => [
                'deleted' => false,
                'response' => [
                    'status' => 'Processed',
                    'receiptDate' => '2021-05-01',
                    'dispatchDate' => '2021-05-03',
                    'registrationDate' => '2021-05-02',
                ],
            ]],
            $this->service->getStatuses(['1000000000']),
        );
    }

    public function testGetStatusesReceivedRegisteredButNotDispatched()
    {
        $this->setUpLpa([
            'status' => 'Registered',
            'onlineLpaId' => 'A01000000000',
            'receiptDate' => '2021-05-01',
            'rejectedDate' => null,
            'dispatchDate' => null,
            'registrationDate' => '2021-05-02',
            'cancellationDate' => null,
            'invalidDate' => null,
            'withdrawnDate' => null,
            'statusDate' => '2021-05-03',
        ]);

        $this->assertEquals(
            [1000000000 => [
                'deleted' => false,
                'response' => [
                    'status' => 'Checking',
                    'receiptDate' => '2021-05-01',
                    'registrationDate' => '2021-05-02',
                ],
            ]],
            $this->service->getStatuses(['1000000000']),
        );
    }

    public static function newSiriusStatusProvider(): array
    {
        return [
            'Reduced Fees Pending' => ['Reduced Fees Pending'],
            'With COP'             => ['With COP'],
            'Suspended'            => ['Suspended'],
        ];
    }

    #[DataProvider('newSiriusStatusProvider')]
    public function testGetStatusesMapsNewSiriusStatusesToChecking(string $siriusStatus): void
    {
        $this->setUpSigning();
        $this->setUpRequest(200, json_encode(['status' => $siriusStatus]));

        $statusResult = $this->service->getStatuses(['1000000000']);

        $this->assertEquals(
            ['deleted' => false, 'response' => ['status' => 'Checking']],
            $statusResult[1000000000],
        );
    }

    public function testGetStatusesLeavesOutUnknownSiriusStatusAndLogsIt(): void
    {
        $this->setUpSigning();
        $this->setUpRequest(200, '{"status": "Some New Status", "receiptDate": "2026-11-01"}');

        $statusResult = $this->service->getStatuses(['1000000000']);

        $this->assertEquals(
            ['deleted' => false, 'response' => ['receiptDate' => '2026-11-01']],
            $statusResult[1000000000],
        );
        $this->logger->shouldHaveReceived('warning')
            ->with('Unknown processing status from Sirius', ['sirius_status' => 'Some New Status'])
            ->once();
    }
}
