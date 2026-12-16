<?php

declare(strict_types=1);

namespace App\Handler\Testing;

use App\Service\ApiClient\Exception\ApiException;
use App\Service\Fixture\CypressFixtureService;
use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\Response\JsonResponse;
use Mezzio\Router\RouteResult;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

use function array_map;
use function array_values;
use function is_array;
use function json_decode;

/**
 * Test-only endpoint used by Cypress to scaffold (POST) and tear down
 * (DELETE) a new user with N LPAs already attached. Only routed when
 * App\Feature::CypressFixtures is enabled - see routes.php.
 */
class CypressFixtureHandler implements RequestHandlerInterface
{
    public function __construct(
        private readonly CypressFixtureService $fixtureService,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $routeResult = $request->getAttribute(RouteResult::class);
        $entity = $routeResult?->getMatchedParams()['entity'] ?? '';

        if ($entity === null) {
            return new JsonResponse(
                ['error' => 'Missing entity parameter'],
                400
            );
        }

        $data = json_decode((string) $request->getBody(), true) ?? [];
        $method = $request->getMethod();

        try {
            return match ([$method, $entity]) {
                ['POST', 'users']                     => $this->createUsers($data),
                ['POST', 'user']                      => $this->createUser($data),
                ['DELETE', 'user']                    => $this->deleteUser($data),
                ['POST', 'deletion-log']              => $this->createDeletionLog($data),
                ['POST', 'shared-space']              => $this->createSpace($data),
                ['POST', 'shared-space-member']       => $this->addMember($data),
                ['POST', 'shared-space-invite']       => $this->createInvite($data),
                ['POST', 'user-and-ready-to-pay-lpa'] => $this->createUserAndReadyToPayLPA(),
                ['POST', 'user-with-lpa-statuses']    => $this->createUserWithLpaStatuses($data),
                default                               => new EmptyResponse(405),
            };
        } catch (ApiException $ex) {
            return new JsonResponse(
                ['error' => $ex->getMessage()],
                $ex->getCode() >= 400 ? $ex->getCode() : 500,
            );
        }
    }

    /**
     * Either {"users": [{"email", "name", "dob", "address"}, ...]} (only email is required per user), or
     * {"count": N, "lpaCount": M} to create N default users with generated emails and M LPAs each.
     * lpaCount (and lpaType) can also be set per user in "users", along with "lpa" - the data to create each LPA with.
     *
     * Returns {"users": [{"email", "sub", "userId", "lpaIds"}, ...]} on success, or 400 with {"error": "..."} on failure.
     */
    private function createUsers(array $data): ResponseInterface
    {
        if (isset($data['users'])) {
            if (!is_array($data['users']) || $data['users'] === []) {
                return new JsonResponse(['error' => 'users must be a non-empty list'], 400);
            }

            return new JsonResponse($this->fixtureService->createUsers($data['users']), 201);
        }

        $count = (int) ($data['count'] ?? 1);

        if ($count < 1) {
            return new JsonResponse(['error' => 'count must be at least 1'], 400);
        }

        // The service generates a unique email for each entry
        $users = [];
        for ($i = 0; $i < $count; $i++) {
            $users[] = ['lpaCount' => (int) ($data['lpaCount'] ?? 0)];
        }

        return new JsonResponse($this->fixtureService->createUsers($users), 201);
    }

    private function createUser(array $data): ResponseInterface
    {
        $lpaCount = (int) ($data['lpaCount'] ?? 0);
        $lpaType  = (string) ($data['lpaType'] ?? 'property-and-financial');
        $name     = (string) ($data['name'] ?? '');

        $result = $this->fixtureService->createUserWithLpas($lpaCount, $lpaType, $name);

        return new JsonResponse($result, 201);
    }

    private function deleteUser(array $data): ResponseInterface
    {
        $email    = (string) ($data['email'] ?? '');

        if ($email === '') {
            return new EmptyResponse(400);
        }

        $this->fixtureService->deleteUser($email);

        return new EmptyResponse(204);
    }

    private function createDeletionLog(array $data): ResponseInterface
    {
        $email = (string) ($data['email'] ?? '');

        if ($email === '') {
            return new EmptyResponse(400);
        }

        $this->fixtureService->createDeletionLog($email);

        return new EmptyResponse(201);
    }

    private function createSpace(array $data): ResponseInterface
    {
        $sharedSpaceName = (string) ($data['sharedSpaceName'] ?? '');
        $userEmail = (string) ($data['userEmail'] ?? '');

        if ($sharedSpaceName === '' || $userEmail === '') {
            return new EmptyResponse(400);
        }

        $sharedSpaceId = $this->fixtureService->createSharedSpace($sharedSpaceName, $userEmail);

        if ($sharedSpaceId === null) {
            return new EmptyResponse(400);
        }

        return new JsonResponse(['sharedSpaceId' => $sharedSpaceId], 201);
    }

    private function addMember(array $data): ResponseInterface
    {
        $sharedSpaceId = (string) ($data['sharedSpaceId'] ?? '');
        $userToAddId = (string) ($data['userToAddId'] ?? '');
        $userAddingEmail = (string) ($data['userAddingEmail'] ?? '');
        $isAdmin = ($data['isAdmin'] ?? '');

        if ($sharedSpaceId === '' || $userToAddId === '' || $userAddingEmail === '' || $isAdmin === '') {
            return new EmptyResponse(400);
        }

        $this->fixtureService->addMember($sharedSpaceId, $userToAddId, $userAddingEmail, (bool) $isAdmin);

        return new EmptyResponse(201);
    }

    private function createInvite(array $data): ResponseInterface
    {
        $sharedSpaceId = (string) ($data['sharedSpaceId'] ?? '');
        $userEmail = (string) ($data['userEmail'] ?? '');
        $inviteEmail = (string) ($data['inviteEmail'] ?? '');
        $created = isset($data['created']) ? (string) $data['created'] : null;
        $isAdmin = (bool) ($data['isAdmin'] ?? false);

        if ($sharedSpaceId === '' || $userEmail === '' || $inviteEmail === '') {
            return new EmptyResponse(400);
        }

        $result = $this->fixtureService->createInvite($sharedSpaceId, $userEmail, $inviteEmail, $created, $isAdmin);

        return new JsonResponse($result, 200);
    }

    private function createUserAndReadyToPayLPA(): ResponseInterface
    {
        $result = $this->fixtureService->createUserAndReadyToPayLPA();

        return new JsonResponse($result, 201);
    }

    private function createUserWithLpaStatuses(array $data): ResponseInterface
    {
        $statuses = array_values(array_map('strval', (array) ($data['statuses'] ?? [])));

        if ($statuses === []) {
            return new EmptyResponse(400);
        }

        $lpaType = (string) ($data['lpaType'] ?? 'property-and-financial');

        return new JsonResponse($this->fixtureService->createUserWithLpasInStatuses($statuses, $lpaType), 201);
    }
}
