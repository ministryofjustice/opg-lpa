<?php

declare(strict_types=1);

namespace AppTest\Service\Lpa;

use App\Authentication\AuthenticationService;
use App\Model\Service\Authentication\Identity\User;
use App\Service\ApiClient\Client;
use App\Service\ApiClient\Exception\ApiException;
use App\Service\Lpa\Application;
use ArrayObject;
use DateTime;
use GuzzleHttp\Psr7\Utils;
use Http\Client\Exception;
use MakeShared\DataModel\Lpa\Document\Attorneys\Human;
use MakeShared\DataModel\Lpa\Document\Attorneys\TrustCorporation;
use MakeShared\DataModel\Lpa\Document\CertificateProvider;
use MakeShared\DataModel\Lpa\Document\Correspondence;
use MakeShared\DataModel\Lpa\Document\Document;
use MakeShared\DataModel\Lpa\Document\Donor;
use MakeShared\DataModel\Lpa\Document\NotifiedPerson;
use MakeShared\DataModel\Lpa\Lpa;
use MakeShared\DataModel\Lpa\Payment\Payment;
use MakeShared\DataModel\WhoAreYou\WhoAreYou;
use MakeSharedTest\DataModel\FixturesData;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;

use function array_key_last;
use function array_map;
use function array_values;
use function iterator_to_array;
use function json_decode;

final class ApplicationTest extends TestCase
{
    private const int IF_MATCH_VERSION = 5;

    private Stub&AuthenticationService $authenticationService;
    private Stub&Client $apiClient;
    private Stub&LoggerInterface $logger;
    private Application $service;

    private function modifiedLPA(int $id = 5531003157, $completedAt = null, $processingStatus = null, $rejectedDate = null)
    {
        $decodeJsonAsArray = true;
        $arr               = json_decode(FixturesData::getHwLpaJson(), $decodeJsonAsArray);

        $arr['id'] = $id;

        if ($completedAt != null) {
            $arr['completedAt'] = $completedAt;
        }

        if ($processingStatus) {
            $arr['metadata'][Lpa::SIRIUS_PROCESSING_STATUS] = $processingStatus;
        }

        if ($rejectedDate != null) {
            $arr['metadata'][Lpa::APPLICATION_REJECTED_DATE] = $rejectedDate;
        }

        return $arr;
    }

    public function setUp(): void
    {
        $this->logger = $this->createStub(LoggerInterface::class);
        $identity     = $this->createStub(User::class);
        $identity->method('id')->willReturn('4321');
        $identity->method('getSharedSpaceId')->willReturn(null);

        $this->authenticationService = $this->createStub(AuthenticationService::class);
        $this->authenticationService->method('getIdentity')->willReturn($identity);

        $this->apiClient = $this->createStub(Client::class);

        $this->service = $this->buildService($this->logger);
    }

    private function buildService(LoggerInterface $logger): Application
    {
        $service = new Application($this->authenticationService, [
            'processing-status' => ['track-from-date' => '2019-01-01'],
        ], $logger);
        $service->setApiClient($this->apiClient);

        return $service;
    }

    private function mockApiClient(): MockObject&Client
    {
        $apiClient = $this->createMock(Client::class);
        $this->service->setApiClient($apiClient);

        return $apiClient;
    }

    private function mockLogger(): MockObject&LoggerInterface
    {
        $logger        = $this->createMock(LoggerInterface::class);
        $this->service = $this->buildService($logger);

        return $logger;
    }

    public function testGetApplication(): void
    {
        $apiClient = $this->mockApiClient();
        $apiClient->expects($this->once())->method('httpGet')->willReturn([]);

        $result = $this->service->getApplication(1234);

        $expectedResult = new Lpa();

        $this->assertEquals($expectedResult, $result);
    }

    public function testGetApplicationWithNewToken(): void
    {
        $apiClient = $this->mockApiClient();
        $apiClient->expects($this->once())->method('httpGet')->willReturn([]);
        $apiClient->expects($this->once())->method('updateToken')->with('new token');

        $result = $this->service->getApplication(1234, 'new token');

        $expectedResult = new Lpa();

        $this->assertEquals($expectedResult, $result);
    }

    public function testGetApplicationReturnsFalseAndLogsNoErrorWhenNotFound(): void
    {
        $logger = $this->mockLogger();
        $this->apiClient->method('httpGet')->willThrowException($this->apiException(404));

        $logger->expects($this->never())->method('error');
        $logger->expects($this->once())
            ->method('info')
            ->with('LPA not found for user', $this->anything());

        $this->assertFalse($this->service->getApplication(1234));
    }

    public function testGetApplicationRethrowsFailuresThatAreNotANotFound(): void
    {
        $this->apiClient->method('httpGet')->willThrowException($this->apiException(500));

        $this->expectException(ApiException::class);

        $this->service->getApplication(1234);
    }

    public function testGetStatuses(): void
    {
        $apiClient = $this->mockApiClient();
        $apiClient->expects($this->once())
            ->method('httpGet')
            ->willReturn(['4321' => ['found' => true, 'status' => 'Concluded']]);

        $result = $this->service->getStatuses('4321');

        $this->assertEquals(['4321' => ['found' => true, 'status' => 'Concluded']], $result);
    }

    public function testGetStatusesNull(): void
    {
        $apiClient = $this->mockApiClient();
        $apiClient->expects($this->once())
            ->method('httpGet')
            ->willReturn(null);

        $result = $this->service->getStatuses('4321');

        $this->assertEquals(['4321' => ['found' => false]], $result);
    }

    public function testGetStatusesLogsFailuresAtWarningAndStillDegrades(): void
    {
        $logger    = $this->mockLogger();
        $apiClient = $this->mockApiClient();
        $apiClient->expects($this->once())
            ->method('httpGet')
            ->willThrowException($this->apiException(500));

        $logger->expects($this->never())->method('error');
        $logger->expects($this->once())
            ->method('warning')
            ->with('Failed to fetch LPA statuses', $this->anything());

        $this->assertEquals(['4321' => ['found' => false]], $this->service->getStatuses('4321'));
    }

    private function apiException(int $statusCode): ApiException
    {
        $response = $this->createStub(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn($statusCode);
        $response->method('getBody')->willReturn(Utils::streamFor('{}'));

        return new ApiException($response);
    }

    public function testGetStatusesException(): void
    {
        $apiClient    = $this->mockApiClient();
        $mockResponse = $this->createMock(ResponseInterface::class);
        $mockResponse->method('getStatusCode')->willReturn(400);
        $mockResponse->expects($this->once())->method('getBody')->willReturn(Utils::streamFor('{}'));
        $apiClient->expects($this->once())->method('httpGet')
            ->willThrowException(new ApiException($mockResponse));

        $result = $this->service->getStatuses('4321');

        $this->assertEquals(['4321' => ['found' => false]], $result);
    }

    /**
     * @throws Exception
     */
    public function testGetPersonalLpaSummariesNoApplications(): void
    {
        $apiClient = $this->mockApiClient();
        $apiClient->expects($this->once())
            ->method('httpGet')
            ->with('/v2/user/4321/applications', ['search' => null])
            ->willReturn(['applications' => []]);

        $result = $this->service->getPersonalLpaSummaries();

        $this->assertEquals(['applications' => [], 'trackingEnabled' => true], $result);
    }

    /**
     * @throws Exception
     */
    public function testGetPersonalLpaSummariesMultipleApplications(): void
    {
        $apiClient = $this->mockApiClient();
        $lpa1      = FixturesData::getHwLpaJson();
        $lpa2      = $this->modifiedLPA();

        $apiClient->expects($this->once())
            ->method('httpGet')
            ->with('/v2/user/4321/applications', ['search' => null])
            ->willReturn(['applications' => [$lpa1, $lpa2]]);

        $result = $this->service->getPersonalLpaSummaries();

        $this->assertEquals([
            'applications'    => [
                new ArrayObject([
                    'id'           => 5531003156,
                    'version'      => 2,
                    'donor'        => 'Hon Ayden Armstrong',
                    'type'         => 'health-and-welfare',
                    'updatedAt'    => new DateTime('2017-03-24T16:21:52.804000+0000'),
                    'progress'     => 'Completed',
                    'rejectedDate' => null,
                    'refreshId'    => null,
                    'isReusable'   => true,
                    'updatedBy'    => null,
                    'lpa'          => new Lpa($lpa1),
                ]),
                new ArrayObject([
                    'id'           => 5531003157,
                    'version'      => 2,
                    'donor'        => 'Hon Ayden Armstrong',
                    'type'         => 'health-and-welfare',
                    'updatedAt'    => new DateTime('2017-03-24T16:21:52.804000+0000'),
                    'progress'     => 'Completed',
                    'rejectedDate' => null,
                    'refreshId'    => null,
                    'isReusable'   => true,
                    'updatedBy'    => null,
                    'lpa'          => new Lpa($lpa2),
                ]),
            ],
            'trackingEnabled' => true,
        ], $result);
    }

    /**
     * @throws Exception
     */
    public function testGetSharedSpaceLpaSummaries(): void
    {
        $apiClient = $this->mockApiClient();
        $lpa1      = FixturesData::getHwLpaJson();
        $lpa2      = $this->modifiedLPA();

        $apiClient->expects($this->once())
            ->method('httpGet')
            ->with('/v2/shared-space/lpas', ['search' => null])
            ->willReturn(['applications' => [$lpa1, $lpa2]]);

        $result = $this->service->getSharedSpaceLpaSummaries();

        $this->assertEquals([
            'applications'    => [
                new ArrayObject([
                    'id'           => 5531003156,
                    'version'      => 2,
                    'donor'        => 'Hon Ayden Armstrong',
                    'type'         => 'health-and-welfare',
                    'updatedAt'    => new DateTime('2017-03-24T16:21:52.804000+0000'),
                    'progress'     => 'Completed',
                    'rejectedDate' => null,
                    'refreshId'    => null,
                    'isReusable'   => true,
                    'updatedBy'    => null,
                    'lpa'          => new Lpa($lpa1),
                ]),
                new ArrayObject([
                    'id'           => 5531003157,
                    'version'      => 2,
                    'donor'        => 'Hon Ayden Armstrong',
                    'type'         => 'health-and-welfare',
                    'updatedAt'    => new DateTime('2017-03-24T16:21:52.804000+0000'),
                    'progress'     => 'Completed',
                    'rejectedDate' => null,
                    'refreshId'    => null,
                    'isReusable'   => true,
                    'updatedBy'    => null,
                    'lpa'          => new Lpa($lpa2),
                ]),
            ],
            'trackingEnabled' => true,
        ], $result);
    }

    public function testAttorneyOverflowGetContinuationNoteKeys(): void
    {
        $mockLpa = new Lpa([
            'document' => [
                'primaryAttorneys' => [
                    ['type' => 'human'],
                    ['type' => 'human'],
                    ['type' => 'human'],
                    ['type' => 'human'],
                    ['type' => 'human'],
                ],
            ],
        ]);

        $this->assertEquals(
            ['PRIMARY_ATTORNEY_OVERFLOW', 'ANY_PEOPLE_OVERFLOW'],
            $this->service->getContinuationNoteKeys($mockLpa)
        );
    }

    public function testAnyOverflowGetContinuationNoteKeys(): void
    {
        $mockLpa = new Lpa([
            'document' => [
                'peopleToNotify' => [[], [], [], [], []],
            ],
        ]);

        $this->assertEquals(
            ['NOTIFY_OVERFLOW', 'ANY_PEOPLE_OVERFLOW'],
            $this->service->getContinuationNoteKeys($mockLpa)
        );
    }

    public function testLongInstructionGetContinuationNoteKeys(): void
    {
        $mockLpa = new Lpa([
            'document' => [
                'instruction' => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor
                                  incididunt ut labore et dolore magna aliqua. Ut enim ad minim veniam, quis nostrud
                                  exercitation ullamco laboris nisi ut aliquip ex ea commodo consequat. Duis aute irure
                                  dolor in reprehenderit in voluptate velit esse cillum dolore eu fugiat nulla pariatur.
                                  Excepteur sint occaecat cupidatat non proident, sunt in culpa qui officia deserunt
                                  mollit anim id est laborum.',
            ],
        ]);

        $this->assertEquals(['LONG_INSTRUCTIONS_OR_PREFERENCES'], $this->service->getContinuationNoteKeys($mockLpa));
    }

    public function testCantSignGetContinuationNoteKeys(): void
    {
        $mockLpa = new Lpa([
            'document' => [
                'donor' => ['canSign' => false],
            ],
        ]);

        $this->assertEquals(['CANT_SIGN'], $this->service->getContinuationNoteKeys($mockLpa));
    }

    public function testTrustAttorneyGetContinuationNoteKeys(): void
    {
        $mockLpa = new Lpa([
            'document' => [
                'primaryAttorneys' => [
                    ['type' => 'corporation', 'number' => '123'],
                ],
            ],
        ]);

        $this->assertEquals(['HAS_TRUST_CORP'], $this->service->getContinuationNoteKeys($mockLpa));
    }

    public function testCombinationsGetContinuationNoteKeys(): void
    {
        $mockLpa = new Lpa([
            'document' => [
                'preference'               => 'Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor
                                incididunt ut labore et dolore magna aliqua. Ut enim ad minim veniam, quis nostrud
                                exercitation ullamco laboris nisi ut aliquip ex ea commodo consequat. Duis aute irure
                                dolor in reprehenderit in voluptate velit esse cillum dolore eu fugiat nulla pariatur.
                                Excepteur sint occaecat cupidatat non proident, sunt in culpa qui officia deserunt
                                mollit anim id est laborum.',
                'replacementAttorneys'     => [
                    ['type' => 'human'],
                    ['type' => 'human'],
                    ['type' => 'human'],
                ],
                'primaryAttorneyDecisions' => [
                    'howDetails' => 'Decisions must be made at midnight',
                ],
            ],
        ]);

        $expectedResult = [
            'LONG_INSTRUCTIONS_OR_PREFERENCES',
            'REPLACEMENT_ATTORNEY_OVERFLOW',
            'ANY_PEOPLE_OVERFLOW',
            'HAS_ATTORNEY_DECISIONS',
        ];
        $this->assertEqualsCanonicalizing($expectedResult, $this->service->getContinuationNoteKeys($mockLpa));
    }

    public function testSetWhoIsRegisteringWithKeyPresent(): void
    {
        $apiClient = $this->mockApiClient();
        $lpa       = new Lpa(['id' => 123, 'document' => new Document()]);

        $apiClient->expects($this->once())
            ->method('httpPut')
            ->with('/v2/user/4321/applications/123/who-is-registering', ['whoIsRegistering' => [1, 2]], ['If-Match' => 11])
            ->willReturn(['whoIsRegistering' => [1, 2]]);

        $result = $this->service->setWhoIsRegistering($lpa, [1, 2], 11);

        $this->assertTrue($result);
        $this->assertEquals([1, 2], $lpa->document->whoIsRegistering);
    }

    public function testSetWhoIsRegisteringKeyAbsentInResponse(): void
    {
        $apiClient = $this->mockApiClient();
        $lpa       = new Lpa(['id' => 123, 'document' => new Document()]);

        $apiClient->expects($this->once())
            ->method('httpPut')
            ->with('/v2/user/4321/applications/123/who-is-registering', ['whoIsRegistering' => null], ['If-Match' => 10])
            ->willReturn([]); // API omits the key when value is null

        $result = $this->service->setWhoIsRegistering($lpa, null, 10);

        $this->assertTrue($result);
        $this->assertNull($lpa->document->whoIsRegistering);
    }

    public function testGetAuthenticationService(): void
    {
        $this->assertSame($this->authenticationService, $this->service->getAuthenticationService());
    }

    public function testGetConfig(): void
    {
        $this->assertSame(['processing-status' => ['track-from-date' => '2019-01-01']], $this->service->getConfig());
    }

    public function testCreateApplication(): void
    {
        $apiClient = $this->mockApiClient();
        $apiClient->expects($this->once())
            ->method('httpPost')
            ->with('/v2/user/4321/applications')
            ->willReturn(['id' => 1234, 'document' => []]);

        $result = $this->service->createApplication();

        $this->assertInstanceOf(Lpa::class, $result);
        $this->assertSame(1234, $result->id);
    }

    public function testCreateApplicationFailure(): void
    {
        $apiClient    = $this->mockApiClient();
        $mockResponse = $this->createStub(ResponseInterface::class);
        $mockResponse->method('getStatusCode')->willReturn(500);
        $mockResponse->method('getBody')->willReturn(Utils::streamFor('{}'));

        $apiClient->expects($this->once())
            ->method('httpPost')
            ->with('/v2/user/4321/applications')
            ->willThrowException(new ApiException($mockResponse));

        $this->assertFalse($this->service->createApplication());
    }

    public function testUpdateApplication(): void
    {
        $apiClient = $this->mockApiClient();
        $data      = ['status' => 'updated'];

        $apiClient->expects($this->once())
            ->method('httpPatch')
            ->with('/v2/user/4321/applications/1234', $data, ['If-Match' => self::IF_MATCH_VERSION])
            ->willReturn(['id' => 1234, 'document' => ['type' => 'health-and-welfare']]);

        $result = $this->service->updateApplication(1234, $data, self::IF_MATCH_VERSION);

        $this->assertInstanceOf(Lpa::class, $result);
        $this->assertSame(1234, $result->id);
        $this->assertSame('health-and-welfare', $result->document->type);
    }

    public function testUpdateApplicationFailure(): void
    {
        $apiClient    = $this->mockApiClient();
        $mockResponse = $this->createStub(ResponseInterface::class);
        $mockResponse->method('getStatusCode')->willReturn(422);
        $mockResponse->method('getBody')->willReturn(Utils::streamFor('{"validation":{"status":"invalid"}}'));

        $apiClient->expects($this->once())
            ->method('httpPatch')
            ->with('/v2/user/4321/applications/1234', ['status' => 'updated'], ['If-Match' => self::IF_MATCH_VERSION])
            ->willThrowException(new ApiException($mockResponse));

        $this->assertFalse($this->service->updateApplication(1234, ['status' => 'updated'], self::IF_MATCH_VERSION));
    }

    public function testDeleteApplication(): void
    {
        $apiClient = $this->mockApiClient();
        $apiClient->expects($this->once())
            ->method('httpDelete')
            ->with('/v2/user/4321/applications/1234', []);

        $this->assertTrue($this->service->deleteApplication(1234));
    }

    public function testDeleteApplicationFailure(): void
    {
        $apiClient    = $this->mockApiClient();
        $mockResponse = $this->createStub(ResponseInterface::class);
        $mockResponse->method('getStatusCode')->willReturn(500);
        $mockResponse->method('getBody')->willReturn(Utils::streamFor('{}'));

        $apiClient->expects($this->once())
            ->method('httpDelete')
            ->with('/v2/user/4321/applications/1234', [])
            ->willThrowException(new ApiException($mockResponse));

        $this->assertFalse($this->service->deleteApplication(1234));
    }

    public function testGetSeedDetails(): void
    {
        $apiClient = $this->mockApiClient();
        $apiClient->expects($this->once())
            ->method('httpGet')
            ->with('/v2/user/4321/applications/1234/seed')
            ->willReturn(['seed' => 4567]);

        $this->assertSame(['seed' => 4567], $this->service->getSeedDetails(1234));
    }

    public function testGetPdf(): void
    {
        $apiClient = $this->mockApiClient();
        $apiClient->expects($this->once())
            ->method('httpGet')
            ->with('/v2/user/4321/applications/1234/pdfs/lpa12')
            ->willReturn(['filename' => 'lpa12.pdf']);

        $this->assertSame(['filename' => 'lpa12.pdf'], $this->service->getPdf(1234, 'lpa12'));
    }

    public function testGetPdfContents(): void
    {
        $apiClient = $this->mockApiClient();
        $apiClient->expects($this->once())
            ->method('httpGet')
            ->with(
                '/v2/user/4321/applications/1234/pdfs/lpa12.pdf',
                [],
                false,
                false,
                ['Accept' => 'application/pdf'],
            )
            ->willReturn('%PDF');

        $this->assertSame('%PDF', $this->service->getPdfContents(1234, 'lpa12'));
    }

    public function testAddPrimaryAttorney(): void
    {
        $apiClient       = $this->mockApiClient();
        $lpa             = FixturesData::getPfLpa();
        $primaryAttorney = new Human([
            'id'      => 99,
            'type'    => 'human',
            'name'    => ['title' => 'Ms', 'first' => 'Ada', 'last' => 'Lovelace'],
            'address' => ['address1' => '1 Binary Way', 'postcode' => 'AB1 2CD'],
            'dob'     => ['date' => '1980-01-01'],
        ]);

        $apiClient->expects($this->once())
            ->method('httpPost')
            ->with('/v2/user/4321/applications/' . $lpa->id . '/primary-attorneys', $primaryAttorney->toArray(), ['If-Match' => 9])
            ->willReturn($primaryAttorney->toArray());

        $result = $this->service->addPrimaryAttorney($lpa, $primaryAttorney, 9);

        $this->assertTrue($result);
        $this->assertInstanceOf(Human::class, $lpa->document->primaryAttorneys[array_key_last($lpa->document->primaryAttorneys)]);
        $this->assertSame(99, $lpa->document->primaryAttorneys[array_key_last($lpa->document->primaryAttorneys)]->id);
    }

    public function testAddReplacementAttorney(): void
    {
        $apiClient           = $this->mockApiClient();
        $lpa                 = FixturesData::getPfLpa();
        $replacementAttorney = new TrustCorporation([
            'id'      => 77,
            'name'    => ['company' => 'Trust Co'],
            'address' => ['address1' => '2 Trust Street', 'postcode' => 'ZX9 9ZX'],
            'number'  => '12345',
            'type'    => 'trust',
        ]);

        $apiClient->expects($this->once())
            ->method('httpPost')
            ->with('/v2/user/4321/applications/' . $lpa->id . '/replacement-attorneys', $replacementAttorney->toArray(), ['If-Match' => self::IF_MATCH_VERSION])
            ->willReturn($replacementAttorney->toArray());

        $result = $this->service->addReplacementAttorney($lpa, $replacementAttorney, self::IF_MATCH_VERSION);

        $this->assertTrue($result);
        $this->assertInstanceOf(
            TrustCorporation::class,
            $lpa->document->replacementAttorneys[array_key_last($lpa->document->replacementAttorneys)]
        );
        $this->assertSame('12345', $lpa->document->replacementAttorneys[array_key_last($lpa->document->replacementAttorneys)]->number);
    }

    public function testAddNotifiedPerson(): void
    {
        $apiClient      = $this->mockApiClient();
        $lpa            = FixturesData::getPfLpa();
        $notifiedPerson = new NotifiedPerson([
            'id'      => 88,
            'name'    => ['title' => 'Mr', 'first' => 'John', 'last' => 'Smith'],
            'address' => ['address1' => '3 Notify Road', 'postcode' => 'AA1 1AA'],
        ]);

        $apiClient->expects($this->once())
            ->method('httpPost')
            ->with('/v2/user/4321/applications/' . $lpa->id . '/notified-people', $notifiedPerson->toArray(), ['If-Match' => self::IF_MATCH_VERSION])
            ->willReturn($notifiedPerson->toArray());

        $result = $this->service->addNotifiedPerson($lpa, $notifiedPerson, self::IF_MATCH_VERSION);

        $this->assertTrue($result);
        /** @var array<int, NotifiedPerson> $peopleToNotify */
        $peopleToNotify = iterator_to_array($lpa->document->peopleToNotify);
        $this->assertCount(1, $peopleToNotify);
        $this->assertInstanceOf(NotifiedPerson::class, $peopleToNotify[0]);
    }

    public function testSetPrimaryAttorney(): void
    {
        $apiClient       = $this->mockApiClient();
        $lpa             = FixturesData::getPfLpa();
        $primaryAttorney = new Human([
            'id'      => 1,
            'type'    => 'human',
            'name'    => ['title' => 'Dr', 'first' => 'Updated', 'last' => 'Attorney'],
            'address' => ['address1' => '4 Update Lane', 'postcode' => 'BB1 2BB'],
            'dob'     => ['date' => '1970-01-01'],
        ]);

        $apiClient->expects($this->once())
            ->method('httpPut')
            ->with('/v2/user/4321/applications/' . $lpa->id . '/primary-attorneys/1', $primaryAttorney->toArray(), ['If-Match' => self::IF_MATCH_VERSION])
            ->willReturn($primaryAttorney->toArray());

        $result = $this->service->setPrimaryAttorney($lpa, $primaryAttorney, 1, self::IF_MATCH_VERSION);

        $this->assertTrue($result);
        $this->assertSame('Updated', $lpa->document->primaryAttorneys[0]->name->first);
    }

    public function testSetReplacementAttorney(): void
    {
        $apiClient                           = $this->mockApiClient();
        $lpa                                 = FixturesData::getPfLpa();
        $lpa->document->replacementAttorneys = [
            new TrustCorporation([
                'id'      => 7,
                'name'    => ['company' => 'Old Trust'],
                'address' => ['address1' => '5 Old Street', 'postcode' => 'CC1 3CC'],
                'number'  => '11111',
                'type'    => 'trust',
            ]),
        ];
        $replacementAttorney                 = new TrustCorporation([
            'id'      => 7,
            'name'    => ['company' => 'New Trust'],
            'address' => ['address1' => '6 New Street', 'postcode' => 'DD1 4DD'],
            'number'  => '22222',
            'type'    => 'trust',
        ]);

        $apiClient->expects($this->once())
            ->method('httpPut')
            ->with('/v2/user/4321/applications/' . $lpa->id . '/replacement-attorneys/7', $replacementAttorney->toArray(), ['If-Match' => self::IF_MATCH_VERSION])
            ->willReturn($replacementAttorney->toArray());

        $result = $this->service->setReplacementAttorney($lpa, $replacementAttorney, 7, self::IF_MATCH_VERSION);

        $this->assertTrue($result);
        $this->assertInstanceOf(TrustCorporation::class, $lpa->document->replacementAttorneys[0]);
        $this->assertSame('22222', $lpa->document->replacementAttorneys[0]->number);
    }

    public function testDeletePrimaryAttorney(): void
    {
        $apiClient = $this->mockApiClient();
        $lpa       = FixturesData::getPfLpa();

        $apiClient->expects($this->once())
            ->method('httpDelete')
            ->with('/v2/user/4321/applications/' . $lpa->id . '/primary-attorneys/1', ['If-Match' => self::IF_MATCH_VERSION]);

        $result = $this->service->deletePrimaryAttorney($lpa, 1, self::IF_MATCH_VERSION);

        $this->assertTrue($result);
        $this->assertCount(2, $lpa->document->primaryAttorneys);
        $this->assertSame([2, 3], array_values(array_map(fn($attorney) => $attorney->id, (array) $lpa->document->primaryAttorneys)));
    }

    public function testDeleteReplacementAttorney(): void
    {
        $apiClient = $this->mockApiClient();
        $lpa       = FixturesData::getPfLpa();

        $apiClient->expects($this->once())
            ->method('httpDelete')
            ->with('/v2/user/4321/applications/' . $lpa->id . '/replacement-attorneys/1', ['If-Match' => self::IF_MATCH_VERSION]);

        $result = $this->service->deleteReplacementAttorney($lpa, 1, self::IF_MATCH_VERSION);

        $this->assertTrue($result);
        $this->assertCount(2, $lpa->document->replacementAttorneys);
        $this->assertSame([2, 3], array_values(array_map(fn($attorney) => $attorney->id, (array) $lpa->document->replacementAttorneys)));
    }

    public function testSetWhoAreYou(): void
    {
        $apiClient = $this->mockApiClient();
        $lpa       = new Lpa(['id' => 123, 'document' => new Document()]);
        $whoAreYou = new WhoAreYou(['who' => 'donor']);

        $apiClient->expects($this->once())
            ->method('httpPut')
            ->with('/v2/user/4321/applications/123/who-are-you', $whoAreYou->toArray(), ['If-Match' => self::IF_MATCH_VERSION])
            ->willReturn($whoAreYou->toArray());

        $result = $this->service->setWhoAreYou($lpa, $whoAreYou, self::IF_MATCH_VERSION);

        $this->assertTrue($result);
        $this->assertTrue($lpa->whoAreYouAnswered);
    }

    public function testSetType(): void
    {
        $apiClient = $this->mockApiClient();
        $lpa       = new Lpa(['id' => 123, 'document' => new Document()]);

        $apiClient->expects($this->once())
            ->method('httpPut')
            ->with('/v2/user/4321/applications/123/type', ['type' => 'health-and-welfare'], ['If-Match' => self::IF_MATCH_VERSION])
            ->willReturn(['type' => 'health-and-welfare']);

        $result = $this->service->setType($lpa, 'health-and-welfare', self::IF_MATCH_VERSION);

        $this->assertTrue($result);
        $this->assertSame('health-and-welfare', $lpa->document->type);
    }

    public function testSetDonor(): void
    {
        $apiClient = $this->mockApiClient();
        $lpa       = new Lpa(['id' => 123, 'document' => new Document()]);
        $donor     = new Donor(FixturesData::getPfLpa()->document->donor->toArray());

        $apiClient->expects($this->once())
            ->method('httpPut')
            ->with('/v2/user/4321/applications/123/donor', $donor->toArray(), ['If-Match' => self::IF_MATCH_VERSION])
            ->willReturn($donor->toArray());

        $result = $this->service->setDonor($lpa, $donor, self::IF_MATCH_VERSION);

        $this->assertTrue($result);
        $this->assertInstanceOf(Donor::class, $lpa->document->donor);
        $this->assertSame('Ayden', $lpa->document->donor->name->first);
    }

    public function testSetCertificateProvider(): void
    {
        $apiClient           = $this->mockApiClient();
        $lpa                 = new Lpa(['id' => 123, 'document' => new Document()]);
        $certificateProvider = new CertificateProvider(FixturesData::getPfLpa()->document->certificateProvider->toArray());

        $apiClient->expects($this->once())
            ->method('httpPut')
            ->with('/v2/user/4321/applications/123/certificate-provider', $certificateProvider->toArray(), ['If-Match' => self::IF_MATCH_VERSION])
            ->willReturn($certificateProvider->toArray());

        $result = $this->service->setCertificateProvider($lpa, $certificateProvider, self::IF_MATCH_VERSION);

        $this->assertTrue($result);
        $this->assertInstanceOf(CertificateProvider::class, $lpa->document->certificateProvider);
        $this->assertSame('Certy', $lpa->document->certificateProvider->name->first);
    }

    public function testSetInstructionsPreferences(): void
    {
        $apiClient = $this->mockApiClient();
        $lpa       = new Lpa(['id' => 123, 'document' => new Document()]);

        $apiClient->expects($this->once())
            ->method('httpPut')
            ->with('/v2/user/4321/applications/123/instruction-preference', [
                'instruction' => 'Instructions text',
                'preference'  => 'Preference text',
            ], ['If-Match' => self::IF_MATCH_VERSION])
            ->willReturn([['instruction' => 'Instructions text'], ['preference' => 'Preference text']]);

        $result = $this->service->setInstructionsPreferences($lpa, 'Instructions text', 'Preference text', self::IF_MATCH_VERSION);

        $this->assertTrue($result);
        $this->assertSame('Preference text', $lpa->document->preference);
        $this->assertSame('Instructions text', $lpa->document->instruction);
    }

    public function testSetWhoIsRegisteringFailure(): void
    {
        $apiClient    = $this->mockApiClient();
        $lpa          = new Lpa(['id' => 123, 'document' => new Document()]);
        $mockResponse = $this->createStub(ResponseInterface::class);
        $mockResponse->method('getStatusCode')->willReturn(500);
        $mockResponse->method('getBody')->willReturn(Utils::streamFor('{}'));

        $apiClient->expects($this->once())
            ->method('httpPut')
            ->with('/v2/user/4321/applications/123/who-is-registering', ['whoIsRegistering' => ['donor']], ['If-Match' => self::IF_MATCH_VERSION])
            ->willThrowException(new ApiException($mockResponse));

        $this->assertFalse($this->service->setWhoIsRegistering($lpa, ['donor'], self::IF_MATCH_VERSION));
        $this->assertNull($lpa->document->whoIsRegistering);
    }

    public function testSetCorrespondent(): void
    {
        $apiClient     = $this->mockApiClient();
        $lpa           = new Lpa(['id' => 123, 'document' => new Document()]);
        $correspondent = new Correspondence(FixturesData::getPfLpa()->document->correspondent->toArray());

        $apiClient->expects($this->once())
            ->method('httpPut')
            ->with('/v2/user/4321/applications/123/correspondent', $correspondent->toArray(), ['If-Match' => self::IF_MATCH_VERSION])
            ->willReturn($correspondent->toArray());

        $result = $this->service->setCorrespondent($lpa, $correspondent, self::IF_MATCH_VERSION);

        $this->assertTrue($result);
        $this->assertInstanceOf(Correspondence::class, $lpa->document->correspondent);
        $this->assertSame('donor', $lpa->document->correspondent->who);
    }

    public function testSetRepeatCaseNumber(): void
    {
        $apiClient = $this->mockApiClient();
        $lpa       = new Lpa(['id' => 123, 'document' => new Document()]);

        $apiClient->expects($this->once())
            ->method('httpPut')
            ->with('/v2/user/4321/applications/123/repeat-case-number', ['repeatCaseNumber' => 'A1234567B'], ['If-Match' => self::IF_MATCH_VERSION])  // pragma: allowlist secret
            ->willReturn(['repeatCaseNumber' => 'A1234567B']);  // pragma: allowlist secret

        $result = $this->service->setRepeatCaseNumber($lpa, 'A1234567B', self::IF_MATCH_VERSION);  // pragma: allowlist secret

        $this->assertTrue($result);
        $this->assertSame('A1234567B', $lpa->repeatCaseNumber);  // pragma: allowlist secret
    }

    public function testSetPayment(): void
    {
        $apiClient = $this->mockApiClient();
        $lpa       = new Lpa(['id' => 123, 'document' => new Document()]);
        $payment   = new Payment(FixturesData::getPfLpa()->payment->toArray());

        $apiClient->expects($this->once())
            ->method('httpPut')
            ->with('/v2/user/4321/applications/123/payment', $payment->toArray(), ['If-Match' => self::IF_MATCH_VERSION])
            ->willReturn($payment->toArray());

        $result = $this->service->setPayment($lpa, $payment, self::IF_MATCH_VERSION);

        $this->assertTrue($result);
        $this->assertInstanceOf(Payment::class, $lpa->payment);
        $this->assertSame('cheque', $lpa->payment->method);
    }
}
