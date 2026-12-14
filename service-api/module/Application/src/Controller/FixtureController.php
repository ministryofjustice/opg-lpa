<?php

declare(strict_types=1);

namespace Application\Controller;

use Application\Library\ApiProblem\ApiProblem;
use Application\Library\Http\Response\Json;
use Application\Model\Service\Applications\Service as ApplicationsService;
use Application\Model\Service\OneLogin\Service as OneLoginService;
use InvalidArgumentException;
use Laminas\Mvc\Controller\AbstractRestfulController;
use MakeShared\OneLogin\UserType;

/**
 * Test-only scaffolding endpoints, only routed when CYPRESS_FIXTURES_ENABLED is set.
 *
 * @psalm-suppress PropertyNotSetInConstructor
 * @psalm-suppress DeprecatedClass
 */
class FixtureController extends AbstractRestfulController
{
    private const array DEFAULT_NAME = ['title' => 'Mr', 'first' => 'Joe', 'last' => 'Bloggs'];
    private const array DEFAULT_DOB = ['date' => '1980-04-14T00:00:00.000Z'];
    private const array DEFAULT_ADDRESS = [
        'address1' => '1 High Street',
        'address2' => 'Town',
        'postcode' => 'AB1 2CD',
    ];

    private const int MAX_LPAS_PER_USER = 10000;

    private const array DONOR = [
        'name' => ['title' => 'Mrs', 'first' => 'Nancy', 'last' => 'Garrison'],
        'otherNames' => '',
        'address' => [
            'address1' => 'Bank End Farm House',
            'address2' => 'Undercliff Drive',
            'address3' => 'Ventnor, Isle of Wight',
            'postcode' => 'PO38 1UL',
        ],
        'dob' => ['date' => '1988-10-22T00:00:00.000000+0000'],
        'email' => ['address' => 'opglpademo+nancygarrison@example.org'],
        'canSign' => false,
    ];

    public function __construct(
        private readonly OneLoginService $oneLoginService,
        private readonly ApplicationsService $applicationsService,
    ) {
    }

    /**
     * Creates One Login linked lay users. The sub is derived from the email.
     *
     * Body: {"users": [{"email": "a@example.com", "name": {...}, "dob": {...}, "address": {...}}, ...]}
     *
     * Only email is required; name, dob and address fall back to defaults.
     *
     * Optional per user:
     * lpaCount (default 0, max MAX_LPAS_PER_USER) and lpaType (default property-and-financial)
     *
     * @return Json|ApiProblem
     */
    public function createUsersAction(): Json|ApiProblem
    {
        $body = $this->processBodyContent($this->getRequest());
        $usersData = is_array($body) ? ($body['users'] ?? null) : null;

        if (!is_array($usersData) || $usersData === []) {
            return new ApiProblem(400, 'users must be a non-empty list');
        }

        foreach ($usersData as $index => $userData) {
            $email = is_array($userData) ? ($userData['email'] ?? null) : null;

            if (!is_string($email) || $email === '') {
                return new ApiProblem(400, 'users[' . $index . '] requires an email');
            }

            $lpaCount = $userData['lpaCount'] ?? 0;

            if (!is_int($lpaCount) || $lpaCount < 0 || $lpaCount > self::MAX_LPAS_PER_USER) {
                return new ApiProblem(
                    400,
                    'users[' . $index . '] lpaCount must be an integer between 0 and ' . self::MAX_LPAS_PER_USER,
                );
            }
        }

        $createdUsers = [];

        foreach ($usersData as $index => $userData) {
            $email = (string) $userData['email'];
            $sub = 'urn:fdc:mock-one-login:2023:' . base64_encode(hash('sha256', $email, true));

            try {
                $result = $this->oneLoginService->createAndLinkAccount(
                    $sub,
                    $email,
                    UserType::Lay,
                    [
                        'name' => $userData['name'] ?? self::DEFAULT_NAME,
                        'dob' => $userData['dob'] ?? self::DEFAULT_DOB,
                        'address' => $userData['address'] ?? self::DEFAULT_ADDRESS,
                    ],
                );
            } catch (InvalidArgumentException $e) {
                return new ApiProblem(400, 'users[' . $index . '] is not valid: ' . $e->getMessage());
            }

            $lpaCount = (int) ($userData['lpaCount'] ?? 0);
            $lpaType = (string) ($userData['lpaType'] ?? 'property-and-financial');

            for ($i = 0; $i < $lpaCount; $i++) {
                $this->applicationsService->create(
                    ['document' => ['type' => $lpaType, 'donor' => self::DONOR]],
                    $result['userId'],
                );
            }

            $createdUsers[] = [
                'email' => $email,
                'sub' => $sub,
                'userId' => $result['userId'],
                'lpaCount' => $lpaCount,
            ];
        }

        return new Json(['users' => $createdUsers]);
    }
}
