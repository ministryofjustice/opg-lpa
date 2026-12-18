<?php

namespace Application\Model\Service\ProcessingStatus;

use Aws\Credentials\CredentialsInterface;
use Aws\Signature\SignatureV4;
use GuzzleHttp\Client;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryTestCase;
use Mockery\MockInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

class ServiceTest extends MockeryTestCase
{
    private MockInterface|Client $httpClient;
    private MockInterface|CredentialsInterface $credentials;
    private MockInterface|SignatureV4 $awsSignature;
    private MockInterface|LoggerInterface $logger;
    private Service $service;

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

    public function setUpRequest(mixed $returnBody, int $returnStatus = 200): void
    {
        $response = Mockery::mock(ResponseInterface::class);
        $response->shouldReceive('getStatusCode')->andReturn($returnStatus);

        $mockBody = Mockery::mock(StreamInterface::class);
        $mockBody->shouldReceive('getContents')->andReturn(json_encode($returnBody));
        $response->shouldReceive('getBody')->andReturn($mockBody);

        $request = Mockery::mock(RequestInterface::class);

        $this->awsSignature->shouldReceive('signRequest')
            ->once()
            ->andReturn($request);

        $this->httpClient->shouldReceive('send')
            ->once()
            ->with($request)
            ->andReturn($response);
    }

    public function testSetConfigBadConfig(): void
    {
        $this->expectException(RuntimeException::class);
        $this->service->setConfig([]);
    }

    public function testGetStatuses(): void
    {
        $this->setUpRequest([
            ['onlineLpaId' => 'A1000000000', 'status' => 'Pending'],
            ['onlineLpaId' => 'A1000000001', 'status' => 'Some new status', 'receiptDate' => '2026-11-01'],
            ['onlineLpaId' => 'A1000000002', 'status' => 'Reduced Fees Pending'],
            ['onlineLpaId' => 'A1000000003', 'status' => 'With COP'],
            ['onlineLpaId' => 'A1000000004', 'status' => 'Suspended'],
            // A1000000005 missing
            ['onlineLpaId' => 'A1000000006', 'deleted' => true],
            ['onlineLpaId' => 'A1000000007', 'status' => 'Rejected', 'rejectedDate' => '2019-02-11'],
            ['onlineLpaId' => 'A1000000008', 'status' => 'Withdrawn', 'withdrawnDate' => '2019-02-11'],
            ['onlineLpaId' => 'A1000000009', 'status' => 'Invalid', 'invalidDate' => '2019-02-11'],
            ['onlineLpaId' => 'A1000000010', 'status' => 'Return - unpaid', 'statusDate' => '2019-02-11'],
        ]);

        $statusResult = $this->service->getStatuses([
            1000000000,
            1000000001,
            1000000002,
            1000000003,
            1000000004,
            1000000005,
            1000000006,
            1000000007,
            1000000008,
            1000000009,
            1000000010,
        ]);

        $expectedResult = [
            1000000000 => [
                'deleted'   => false,
                'response'  => ['status' => 'Received'],
            ],
            1000000001 => [
                'deleted'   => false,
                'response'  => ['receiptDate' => '2026-11-01'],
            ],
            1000000002 => [
                'deleted'   => false,
                'response'  => ['status' => 'Checking'],
            ],
            1000000003 => [
                'deleted'   => false,
                'response'  => ['status' => 'Checking'],
            ],
            1000000004 => [
                'deleted'   => false,
                'response'  => ['status' => 'Checking'],
            ],
            1000000005 => [
                'deleted'   => false,
                'response'  => null,
            ],
            1000000006 => [
                'deleted'   => true,
                'response'  => null,
            ],
            1000000007 => [
                'deleted'   => false,
                'response'  => ['status' => 'Processed', 'rejectedDate' => '2019-02-11']
            ],
            1000000008 => [
                'deleted'   => false,
                'response'  => ['status' => 'Processed', 'withdrawnDate' => '2019-02-11']
            ],
            1000000009 => [
                'deleted'   => false,
                'response'  => ['status' => 'Processed', 'invalidDate' => '2019-02-11']
            ],
            1000000010 => [
                'deleted'   => false,
                'response'  => ['status' => 'Processed', 'dispatchDate' => '2019-02-11', 'returnUnpaid' => true]
            ],
        ];

        $this->assertEquals($expectedResult, $statusResult);
    }

    public function testGetStatuses500DegradesInsteadOfThrowing(): void
    {
        $this->setUpRequest('', 500);

        $expectedResult = [
            1000000000 => [
                'deleted'   => false,
                'response'  => null
            ]
        ];

        $this->assertEquals($expectedResult, $this->service->getStatuses([1000000000]));
    }

    public function testGetStatusesUnexpectedResponse(): void
    {
        $this->setUpRequest('hello');

        $statusResultArray  = $this->service->getStatuses([1000000000]);

        $expectedResult = [
            1000000000 => [
                'deleted'   => false,
                'response'  => null
            ]
        ];

        $this->assertEquals($expectedResult, $statusResultArray);
    }

    public function testGetStatusesReceivedRegisteredAndDispatched(): void
    {
        $this->setUpRequest([[
            'status' => 'Registered',
            'onlineLpaId' => 'A2200000000',
            'receiptDate' => '2021-05-01',
            'rejectedDate' => null,
            'dispatchDate' => '2021-05-03',
            'registrationDate' => '2021-05-02',
            'cancellationDate' => null,
            'invalidDate' => null,
            'withdrawnDate' => null,
            'statusDate' => '2021-05-03',
        ]]);

        $statusResult = $this->service->getStatuses(['2200000000']);

        $expectedResult = [
            '2200000000' => [
                'deleted' => false,
                'response' => [
                    'status' => 'Processed',
                    'receiptDate' => '2021-05-01',
                    'dispatchDate' => '2021-05-03',
                    'registrationDate' => '2021-05-02',
                ],
            ],
        ];

        $this->assertEquals($expectedResult, $statusResult);
    }

    public function testGetStatusesReceivedRegisteredButNotDispatched(): void
    {
        $this->setUpRequest([[
            'status' => 'Registered',
            'onlineLpaId' => 'A2200000000',
            'receiptDate' => '2021-05-01',
            'registrationDate' => '2021-05-02',
            'statusDate' => '2021-05-03'
        ]]);

        $statusResult = $this->service->getStatuses(['2200000000']);

        $expectedResult = [
            '2200000000' => [
                'deleted' => false,
                'response' => [
                    'status' => 'Checking',
                    'receiptDate' => '2021-05-01',
                    'registrationDate' => '2021-05-02',
                ],
            ],
        ];

        $this->assertEquals($expectedResult, $statusResult);
    }
}
