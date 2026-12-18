<?php

declare(strict_types=1);

namespace App\Service\Fixture;

use App\Service\ApiClient\Client as ApiClient;
use App\Service\ApiClient\Exception\ApiException;
use DateTime;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

use function array_map;
use function array_values;
use function is_array;
use function microtime;
use function random_int;

/**
 * Gated behind App\Feature::CypressFixtures - see routes.php.
 *
 * Constructor-only dependencies (no ApiClientAwareInterface/setter) so this
 * can be autowired via Laminas\ServiceManager\AbstractFactory\
 * ReflectionBasedAbstractFactory - see dependencies.global.php.
 */
class CypressFixtureService
{
    private const string FIXTURE_PASSWORD = 'Password1234!';

    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly ApiClient $apiClient,
    ) {
    }

    /**
     * @return array{email: string, password: string, userId: string, lpaIds: array<int, string>, userFullName: string}
     */
    public function createUserWithLpas(int $lpaCount, string $lpaType, string $name = ''): array
    {
        $email    = $this->generateUniqueEmail();
        $userId = $this->createAndActivateUser($email);

        $this->authenticate($email);

        $fullName = $this->setAboutYouDetails($userId, $email, $name);

        $lpaIds = [];
        for ($i = 0; $i < $lpaCount; $i++) {
            $lpaIds[] = $this->createLpaWithDonor($userId, $lpaType);
        }

        $this->logger->info('Created Cypress fixture user', [
            'user_id'   => $userId,
            'lpa_count' => $lpaCount,
        ]);

        return [
            'email'    => $email,
            'password' => self::FIXTURE_PASSWORD,
            'userId'   => $userId,
            'lpaIds'   => $lpaIds,
            'userFullName' => $fullName
        ];
    }

    /**
     * Creates, activates and then deletes a user with the given email, leaving a deletion log entry behind.
     */
    public function createDeletionLog(string $email): void
    {
        $userId = $this->createAndActivateUser($email);

        $this->authenticate($email);

        $this->apiClient->httpDelete('/v2/users/' . $userId);

        $this->logger->info('Created Cypress fixture deletion log', ['user_id' => $userId]);
    }

    public function deleteUser(string $email): void
    {
        $userId = $this->authenticate($email, allowFailure: true);

        try {
            $this->apiClient->httpDelete('/v2/user/' . $userId);
        } catch (ApiException $ex) {
            $this->logger->error('Cypress fixture cleanup: failed to delete user', [
                'email'      => $email,
                'status_code' => $ex->getStatusCode(),
                'title'      => $ex->getTitle(),
                'body'       => $ex->getBody(),
                'exception'  => $ex,
            ]);
        }
    }

    public function createSharedSpace(string $sharedSpaceName, string $userEmail): ?string
    {
        try {
            $this->authenticate($userEmail);

            $result = $this->apiClient->httpPost(
                '/v2/shared-space/create',
                ['name' => $sharedSpaceName],
            );

            return $result['sharedSpaceId'] ?? null;
        } catch (ApiException $ex) {
            $this->logger->error('Cypress fixtures: failed to create shared space', [
                'shared_space_name' => $sharedSpaceName,
                'user_email'       => $userEmail,
                'status_code'      => $ex->getStatusCode(),
                'title'           => $ex->getTitle(),
                'body'            => $ex->getBody(),
                'exception'       => $ex,
            ]);

            return null;
        }
    }

    public function addMember(string $sharedSpaceId, string $userToAddId, string $userEmail, bool $isAdmin): void
    {
        try {
            $this->authenticate($userEmail, true);

            $this->apiClient->httpPost(
                '/v2/shared-space/members',
                ['sharedSpaceId' => $sharedSpaceId, 'userIdToAdd' => $userToAddId, 'isAdmin' => $isAdmin],
            );
        } catch (ApiException $ex) {
            $this->logger->error('Cypress fixtures: failed to add member to shared space', [
                'shared_space_id' => $sharedSpaceId,
                'user_to_add_id'   => $userToAddId,
                'user_adding_email' => $userEmail,
                'is_admin'       => $isAdmin,
                'status_code'    => $ex->getStatusCode(),
                'title'         => $ex->getTitle(),
                'body'          => $ex->getBody(),
                'exception'     => $ex,
            ]);

            throw $ex;
        }
    }

    public function createInvite(string $sharedSpaceId, string $userEmail, string $inviteEmail, ?string $created, bool $isAdmin = false): mixed
    {
        try {
            $userId = $this->authenticate($userEmail);
            $firstName = 'John';
            $lastname = 'Smith';

            $response = $this->apiClient->httpPost(
                '/v2/shared-space/invite',
                [
                    'sharedSpaceId' => $sharedSpaceId,
                    'userId' => $userId,
                    'firstNames' => $firstName,
                    'lastName' => $lastname,
                    'email' => $inviteEmail,
                    'isAdmin' => $isAdmin,
                    'created' => $created,
                ],
            );
        } catch (ApiException $ex) {
            $this->logger->error('Cypress fixtures: failed to add member to shared space', [
                'shared_space_id' => $sharedSpaceId,
                'user_email'     => $userEmail,
                'invite_email'   => $inviteEmail,
                'status_code'    => $ex->getStatusCode(),
                'title'         => $ex->getTitle(),
                'body'          => $ex->getBody(),
                'exception'     => $ex,
            ]);

            throw $ex;
        }

        return [
            'accessCode' => $response['inviteCode'],
            'fullName' => $firstName . ' ' . $lastname,
            'inviteEmail' => $inviteEmail
        ];
    }

    /**
     * Creates a user with a single property-and-financial LPA completed up to payment.
     *
     * @return array{email: string, password: string, userId: string, lpaIds: array<int, string>, userFullName: string}
     */
    public function createUserAndReadyToPayLPA(): array
    {
        $userData = $this->createUserWithLpas(0, 'property-and-financial');

        $userData['lpaIds'] = [$this->createReadyToPayLpa($userData['userId'])];

        return $userData;
    }

    /**
     * Creates One Login linked users via the API's fixtures endpoint. Users without an email are given a
     * unique one; name, dob and address default API-side when omitted. A user's "lpa" (document, metadata, payment,
     * repeatCaseNumber, whoAreYou) is the data each of its "lpaCount" LPAs is created with.
     *
     * @param array<int, array<string, mixed>> $users
     * @return array{users: array<int, array{email: string, sub: string, userId: string, lpaIds: array<int, int>}>}
     * @throws ClientExceptionInterface
     */
    public function createUsers(array $users): array
    {
        $payload = array_map(
            fn (array $user): array => $user + ['email' => $this->generateUniqueEmail()],
            array_values($users),
        );

        return $this->assertArrayResult(
            $this->apiClient->httpPost('/fixtures/create-users', ['users' => $payload], anonymous: true),
        );
    }

    private function createAndActivateUser(string $email): string
    {
        $result = $this->assertArrayResult($this->apiClient->httpPost('/v2/users', [
            'username' => $email,
            'password' => self::FIXTURE_PASSWORD,
        ], anonymous: true));

        $userId          = (string) $result['userId'];
        $activationToken = (string) $result['activation_token'];

        $this->apiClient->httpPost('/v2/users', [
            'activationToken' => $activationToken,
        ], anonymous: true);

        return $userId;
    }

    /**
     * httpPost()/httpPut() are typed to return array|string|null depending on the response body, but
     * a 200/201 response from these endpoints is always a JSON object. Narrows the type for Psalm and
     * fails loudly if the API ever returns something unexpected, rather than silently returning null.
     *
     * @return array<string, mixed>
     */
    private function assertArrayResult(array|string|null $result): array
    {
        if (!is_array($result)) {
            throw new RuntimeException('Unexpected API response format: expected an array');
        }

        return $result;
    }

    /**
     * @return string|null
     */
    private function authenticate(string $email, bool $allowFailure = false): ?string
    {
        try {
            $credentials = $this->assertArrayResult($this->apiClient->httpPost('/v2/authenticate', [
                'username' => $email,
                'password' => self::FIXTURE_PASSWORD,
            ], anonymous: true));
        } catch (ApiException $ex) {
            if ($allowFailure) {
                return null;
            }

            throw $ex;
        }

        $this->apiClient->updateToken($credentials['token']);
        return $credentials['userId'];
    }

    private function setAboutYouDetails(string $userId, string $email, string $name = ''): string
    {
        $now = (new DateTime())->format('c');

        [$first, $last] = $this->splitName($name);

        $this->apiClient->httpPut('/v2/user/' . $userId, [
            'id'        => $userId,
            'createdAt' => $now,
            'updatedAt' => $now,
            'name'      => ['title' => 'Dr', 'first' => $first, 'last' => $last],
            'address'   => [
                'address1' => 'Bank End Farm House',
                'address2' => 'Undercliff Drive',
                'address3' => 'Ventnor, Isle of Wight',
                'postcode' => 'PO38 1UL',
            ],
            'dob'       => ['date' => '1988-10-22T00:00:00.000000+0000'],
            'email'     => ['address' => $email],
        ]);

        return $first . ' ' . $last;
    }

    /**
     * Splits a fixture "name" (e.g. "Member 1") into first/last parts for
     * the API's name field. Falls back to the default fixture name when
     * no name is given.
     *
     * @return array{0: string, 1: string}
     */
    private function splitName(string $name): array
    {
        $name = trim($name);

        if ($name === '') {
            return ['Fixture', 'User'];
        }

        $parts = explode(' ', $name, 2);

        return [$parts[0], $parts[1] ?? ''];
    }

    private function createLpaWithDonor(string $userId, string $lpaType): string
    {
        $applicationsPath = '/v2/user/' . $userId . '/applications';

        $createResult = $this->assertArrayResult($this->apiClient->httpPost($applicationsPath));
        $lpaId        = (string) $createResult['id'];
        $lpaPath      = $applicationsPath . '/' . $lpaId;

        $this->apiClient->httpPut($lpaPath . '/type', ['type' => $lpaType], ['If-Match' => '1']);

        $this->apiClient->httpPut($lpaPath . '/donor', [
            'name'       => ['title' => 'Mrs', 'first' => 'Nancy', 'last' => 'Garrison'],
            'otherNames' => '',
            'address'    => [
                'address1' => 'Bank End Farm House',
                'address2' => 'Undercliff Drive',
                'address3' => 'Ventnor, Isle of Wight',
                'postcode' => 'PO38 1UL',
            ],
            'dob'        => ['date' => '1988-10-22T00:00:00.000000+0000'],
            'email'      => ['address' => 'opglpademo+nancygarrison@example.org'],
            'canSign'    => false,
        ], ['If-Match' => '2']);

        return $lpaId;
    }

    private function generateUniqueEmail(): string
    {
        $identifier = (string) (int) (microtime(true) * 1000.0) . (string) random_int(100000000, 999999999);

        return $identifier . '@example.org';
    }

    private function createReadyToPayLpa(string $userId): string
    {
        $applicationsPath = '/v2/user/' . $userId . '/applications';

        $createResult = $this->assertArrayResult(
            $this->apiClient->httpPost($applicationsPath, $this->buildCompleteLpaData(92))
        );
        $lpaId        = (string) $createResult['id'];

        $this->apiClient->httpPut(
            $applicationsPath . '/' . $lpaId . '/who-are-you',
            ['who' => 'donor', 'qualifier' => null],
            ['If-Match' => '1']
        );

        return $lpaId;
    }

    /**
     * Supported statuses: Started, Created, Waiting, Received, Checking, Processed.
     *
     * @param string[] $statuses
     * @return array{email: string, password: string, userId: string, lpaIds: array<int, string>, userFullName: string}
     */
    public function createUserWithLpasInStatuses(array $statuses, string $lpaType = 'property-and-financial'): array
    {
        $userData = $this->createUserWithLpas(0, $lpaType);

        $lpaIds = [];
        foreach ($statuses as $status) {
            $lpaIds[] = $this->createLpaInStatus($userData['userId'], $status, $lpaType);
        }

        $userData['lpaIds'] = $lpaIds;

        return $userData;
    }

    private function createLpaInStatus(string $userId, string $status, string $lpaType): string
    {
        $applicationsPath = '/v2/user/' . $userId . '/applications';

        if ($status === 'Started') {
            $lpaData = $this->buildCompleteLpaData(92, $lpaType);
            unset($lpaData['document']['certificateProvider'], $lpaData['document']['primaryAttorneys']);
            $result = $this->assertArrayResult($this->apiClient->httpPost($applicationsPath, $lpaData));

            return (string) $result['id'];
        }

        $result = $this->assertArrayResult($this->apiClient->httpPost(
            $applicationsPath,
            $this->buildCompleteLpaData($status === 'Created' ? 92 : 0, $lpaType),
        ));
        $lpaId   = (string) $result['id'];
        $version = (int) $result['version'];

        $lpaPath = $applicationsPath . '/' . $lpaId;

        // Created date is only recorded on update
        if ($status === 'Created') {
            $this->apiClient->httpPut(
                $lpaPath . '/who-are-you',
                ['who' => 'donor', 'qualifier' => null],
                ['If-Match' => (string) $version]
            );

            return $lpaId;
        }

        $this->apiClient->httpPost($lpaPath . '/lock', [], ['If-Match' => (string) $version]);

        if ($status !== 'Waiting') {
            $this->apiClient->httpPatch(
                $lpaPath,
                ['metadata' => array_merge($result['metadata'], ['sirius-processing-status' => $status])],
                ['If-Match' => (string) ($version + 1)],
            );
        }

        return $lpaId;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildCompleteLpaData(int $paymentAmount, string $lpaType = 'property-and-financial'): array
    {
        $attorneyDecisions = ['when' => 'now'];
        if ($lpaType === 'health-and-welfare') {
            $attorneyDecisions['canSustainLife'] = false;
        }

        return [
            'document' => [
                'type' => $lpaType,
                'donor' => [
                    'name' => ['title' => 'Mrs', 'first' => 'Nancy', 'last' => 'Garrison'],
                    'otherNames' => '',
                    'address' => [
                        'address1' => 'Bank End Farm House',
                        'address2' => 'Undercliff Drive',
                        'postcode' => 'PO38 1UL',
                    ],
                    'dob' => ['date' => '1988-10-22T00:00:00.000000+0000'],
                    'canSign' => false,
                ],
                'primaryAttorneyDecisions' => $attorneyDecisions,
                'primaryAttorneys' => [[
                    'id' => 1,
                    'type' => 'human',
                    'name' => ['title' => 'Mrs', 'first' => 'Amy', 'last' => 'Wheeler'],
                    'dob' => ['date' => '1988-10-22T00:00:00.000000+0000'],
                    'address' => [
                        'address1' => 'Brickhill Cottage',
                        'address2' => 'Birch Cross',
                        'postcode' => 'ST14 8NX',
                    ],
                ]],
                'certificateProvider' => [
                    'name' => ['title' => 'Mr', 'first' => 'Reece', 'last' => 'Richards'],
                    'address' => [
                        'address1' => '11 Brookside',
                        'address2' => 'Cholsey',
                        'postcode' => 'OX10 9NN',
                    ],
                ],
                'instruction' => '',
                'preference' => '',
                'whoIsRegistering' => 'donor',
                'correspondent' => [
                    'who' => 'donor',
                    'name' => ['title' => 'Mrs', 'first' => 'Nancy', 'last' => 'Garrison'],
                    'address' => [
                        'address1' => 'Bank End Farm House',
                        'address2' => 'Undercliff Drive',
                        'postcode' => 'PO38 1UL',
                    ],
                    'contactByPost' => false,
                    'contactInWelsh' => false,
                ],
            ],
            'metadata' => [
                'replacement-attorneys-confirmed' => true,
                'people-to-notify-confirmed' => true,
                'repeat-application-confirmed' => true,
            ],
            'payment' => ['amount' => $paymentAmount],
        ];
    }
}
