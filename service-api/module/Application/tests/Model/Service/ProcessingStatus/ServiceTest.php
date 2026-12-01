<?php

namespace Application\Model\Service\ProcessingStatus;

use Application\Library\ApiProblem\ApiProblemException;
use GuzzleHttp\Client;
use GuzzleHttp\Promise\FulfilledPromise;
use GuzzleHttp\Promise\RejectedPromise;
use GuzzleHttp\Promise\Promise;
use Aws\Credentials\CredentialsInterface;
use Aws\Signature\SignatureV4;
use Http\Client\Exception;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryTestCase;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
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

    public function setUpSigning($timesCalled = 1)
    {
        // We want to return the GuzzleHttp\Psr7\Request which was passed in the first argument.
        $this->awsSignature->shouldReceive('signRequest')->times($timesCalled)->andReturnUsing(function ($request) {
            return $request;
        });
    }

    public function setUpRequest(
        $returnStatus = 200,
        $returnBody = '{"status": "Pending","rejectedDate": null}'
    ) {
        $response = Mockery::mock(ResponseInterface::class);
        $response->shouldReceive('getStatusCode')->once()->andReturn($returnStatus);

        if ($returnBody !== null) {
            $mockBody = Mockery::mock(StreamInterface::class);
            $mockBody->shouldReceive('getContents')->andReturn($returnBody);
            $response->shouldReceive('getBody')->andReturn($mockBody);
        }
        $promise = new Promise();
        $promise->resolve($response);

        $this->httpClient->shouldReceive('sendAsync')
            ->once()
            ->andReturn($promise);
    }

    public function testSetConfigBadConfig()
    {
        $this->expectException(RuntimeException::class);
        $this->service->setConfig([]);
    }

    /**
     * @throws ApiProblemException
     * @throws Exception
     */
    public function testGetStatuses()
    {
        $this->setUpSigning();
        $this->setUpRequest();

        $result = $this->service->getStatuses([1000000000]);

        $expectedResult = [
            1000000000 => [
                'deleted'   => false,
                'response'  => ['status' => 'Received']
            ]
        ];

        $this->assertEquals($expectedResult, $result);
    }

    /**
     * @throws ApiProblemException
     * @throws Exception
     */
    public function testGetStatusesForMultipleLpaIds()
    {
        $this->setUpSigning(2);
        $this->setUpRequest();
        $this->setUpRequest();

        $statusResult = $this->service->getStatuses([1000000000,1000000001]);

        $expectedResult = [
            1000000000 => [
                'deleted'   => false,
                'response'  => ['status' => 'Received']
            ],
            1000000001 => [
                'deleted'   => false,
                'response'  => ['status' => 'Received']
            ]
        ];

        $this->assertEquals($expectedResult, $statusResult);
    }

    /**
     * @throws ApiProblemException
     * @throws Exception
     */
    public function testGetStatuses500DegradesInsteadOfThrowing()
    {
        $this->setUpSigning();

        $this->setUpRequest(500, '{}');

        $expectedResult = [
            1000000000 => [
                'deleted'   => false,
                'response'  => null
            ]
        ];

        $this->assertEquals($expectedResult, $this->service->getStatuses([1000000000]));
    }

    public function testGetStatusesKeepsHealthyIdsWhenOneFails()
    {
        $this->setUpSigning(2);
        $this->setUpRequest(503, '{}');
        $this->setUpRequest();

        $statusResult = $this->service->getStatuses([1000000000, 1000000001]);

        $this->assertEquals(['deleted' => false, 'response' => null], $statusResult[1000000000]);
        $this->assertEquals(
            ['deleted' => false, 'response' => ['status' => 'Received']],
            $statusResult[1000000001],
        );
    }

    /**
     * @throws ApiProblemException
     * @throws Exception
     */
    public function testGetStatusesNotFound()
    {
        $this->setUpSigning();

        $this->setUpRequest(404, null);

        $statusResultArray  = $this->service->getStatuses([1000000000]);

        $expectedResult = [
            1000000000 => [
                'deleted'   => false,
                'response'  => null
            ]
        ];

        $this->assertEquals($expectedResult, $statusResultArray);
    }

    /**
     * @throws ApiProblemException
     * @throws Exception
     */
    public function testGetStatusesDeleted()
    {
        $this->setUpSigning();

        $this->setUpRequest(410, null);

        $statusResultArray  = $this->service->getStatuses([1000000000]);

        $expectedResult = [
            1000000000 => [
                'deleted'   => true,
                'response'  => null
            ]
        ];

        $this->assertEquals($expectedResult, $statusResultArray);
    }

    /**
     * @throws ApiProblemException
     * @throws Exception
     */
    public function testGetStatusesUnexpectedResponse()
    {
        $this->setUpSigning();

        $this->setUpRequest(418, '{}');

        $statusResultArray  = $this->service->getStatuses([1000000000]);

        $expectedResult = [
            1000000000 => [
                'deleted'   => false,
                'response'  => null
            ]
        ];

        $this->assertEquals($expectedResult, $statusResultArray);
    }

    /**
     * @throws ApiProblemException
     * @throws Exception
     */
    public function testGetProcessedStatusForRejected()
    {
        $this->setUpSigning();
        $returnStatus = 200;
        $returnBody = '{"status": "Rejected","rejectedDate": "2019-02-11"}';
        $this->setUpRequest($returnStatus, $returnBody);
        $statusResult = $this->service->getStatuses([1000000000]);

        $expectedResult = [
            1000000000 => [
                'deleted'   => false,
                'response'  => ['status' => 'Processed', 'rejectedDate' => '2019-02-11']
            ]
        ];

        $this->assertEquals($expectedResult, $statusResult);
    }

    public function testGetProcessedStatusForWithdrawn()
    {
        $this->setUpSigning();
        $returnStatus = 200;
        $returnBody = '{"status": "Withdrawn","withdrawnDate": "2021-03-08"}';
        $this->setUpRequest($returnStatus, $returnBody);
        $statusResult = $this->service->getStatuses([1000000000]);

        $expectedResult = [
            1000000000 => [
                'deleted'   => false,
                'response'  => ['status' => 'Processed', 'withdrawnDate' => '2021-03-08']
            ]
        ];

        $this->assertEquals($expectedResult, $statusResult);
    }

    public function testGetProcessedStatusForInvalid()
    {
        $this->setUpSigning();
        $returnStatus = 200;
        $returnBody = '{"status": "Invalid","invalidDate": "2021-02-08"}';
        $this->setUpRequest($returnStatus, $returnBody);
        $statusResult = $this->service->getStatuses([1000000000]);

        $expectedResult = [
            1000000000 => [
                'deleted'   => false,
                'response'  => ['status' => 'Processed', 'invalidDate' => '2021-02-08']
            ]
        ];

        $this->assertEquals($expectedResult, $statusResult);
    }

    public function testGetProcessedStatusForReturnUnpaid()
    {
        $this->setUpSigning();
        $returnStatus = 200;
        $returnBody = '{"status": "Return - unpaid", "statusDate": "2021-02-08"}';
        $this->setUpRequest($returnStatus, $returnBody);
        $statusResult = $this->service->getStatuses([1000000000]);

        $expectedResult = [
            1000000000 => [
                'deleted'   => false,
                'response'  => ['status' => 'Processed', 'dispatchDate' => '2021-02-08', 'returnUnpaid' => true]
            ]
        ];

        $this->assertEquals($expectedResult, $statusResult);
    }

    public function testGetStatusesReceivedRegisteredAndDispatched()
    {
        $this->setUpSigning();
        $this->setUpRequest(200, '
            {
                "status": "Registered",
                "onlineLpaId": "2200000000",
                "receiptDate": "2021-05-01",
                "rejectedDate": null,
                "dispatchDate": "2021-05-03",
                "registrationDate": "2021-05-02",
                "cancellationDate": null,
                "invalidDate": null,
                "withdrawnDate": null,
                "statusDate": "2021-05-03"
            }
        ');

        $statusResult = $this->service->getStatuses(["2200000000"]);

        $expectedResult = [
            "2200000000" => [
                "deleted" => false,
                "response" => [
                    "status" => "Processed",
                    "receiptDate" => "2021-05-01",
                    "dispatchDate" => "2021-05-03",
                    "registrationDate" => "2021-05-02",
                ],
            ],
        ];

        $this->assertEquals($expectedResult, $statusResult);
    }

    public function testGetStatusesReceivedRegisteredButNotDispatched()
    {
        $this->setUpSigning();
        $this->setUpRequest(200, '
            {
                "status": "Registered",
                "onlineLpaId": "2200000000",
                "receiptDate": "2021-05-01",
                "rejectedDate": null,
                "dispatchDate": null,
                "registrationDate": "2021-05-02",
                "cancellationDate": null,
                "invalidDate": null,
                "withdrawnDate": null,
                "statusDate": "2021-05-03"
            }
        ');

        $statusResult = $this->service->getStatuses(["2200000000"]);

        $expectedResult = [
            "2200000000" => [
                "deleted" => false,
                "response" => [
                    "status" => "Checking",
                    "receiptDate" => "2021-05-01",
                    "registrationDate" => "2021-05-02",
                ],
            ],
        ];

        $this->assertEquals($expectedResult, $statusResult);
    }

    // e.g. response times out, so the rejected callback handler is called on the Pool object;
    // httpClient->sendAsync() either returns a RejectedPromise (if an exception occurred
    // during the request) or a FulfilledPromise (if the request was OK)
    public function testGetStatusesRequestRejected()
    {
        $this->setUpSigning();

        $this->httpClient->shouldReceive('sendAsync')
            ->once()
            ->andReturn(new RejectedPromise('connection failed'));

        $statusResult = $this->service->getStatuses([2000000000]);

        $expectedResult = [];

        $this->assertEquals($expectedResult, $statusResult);
    }

    public function testGetStatusesGivesUpOnEachRequestAfterTenSeconds(): void
    {
        $this->setUpSigning();
        $response = Mockery::mock(ResponseInterface::class);
        $response->shouldReceive('getStatusCode')->andReturn(404);

        $this->httpClient->shouldReceive('sendAsync')
            ->once()
            ->with(Mockery::any(), Mockery::on(fn (array $options) => ($options['timeout'] ?? null) === 10))
            ->andReturn(new FulfilledPromise($response));

        $this->service->getStatuses([2000000000]);
    }

    public function testGetStatusesSendsNoMoreThanTenRequestsAtOnce(): void
    {
        $this->setUpSigning(25);
        $response = Mockery::mock(ResponseInterface::class);
        $response->shouldReceive('getStatusCode')->andReturn(404);

        $inFlight = 0;
        $peakInFlight = 0;

        // Each request stays open until the pool waits on it, so the peak shows how many it runs at once
        $this->httpClient->shouldReceive('sendAsync')
            ->times(25)
            ->andReturnUsing(function () use ($response, &$inFlight, &$peakInFlight) {
                $peakInFlight = max($peakInFlight, ++$inFlight);

                $promise = new Promise(function () use (&$promise, $response, &$inFlight) {
                    $inFlight--;
                    $promise->resolve($response);
                });

                return $promise;
            });

        $statusResult = $this->service->getStatuses(range(3000000000, 3000000024));

        $this->assertCount(25, $statusResult);
        $this->assertSame(10, $peakInFlight);
    }

    public function testGetStatusesBadResponseJSONUnparseable()
    {
        $this->setUpSigning();
        $this->setUpRequest(200, '{fooaooaoaoao');

        $statusResult = $this->service->getStatuses([2100000000]);

        $expectedResult = [
            2100000000 => [
                'deleted' => false,
                'response' => null,
            ]
        ];

        $this->assertEquals($expectedResult, $statusResult);
    }

    public function testGetStatusesBadResponseJSONNotArray()
    {
        $this->setUpSigning();
        $this->setUpRequest(200, '"fooo"');

        $statusResult = $this->service->getStatuses([2200000000]);

        $expectedResult = [
            2200000000 => [
                'deleted' => false,
                'response' => null,
            ]
        ];

        $this->assertEquals($expectedResult, $statusResult);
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
