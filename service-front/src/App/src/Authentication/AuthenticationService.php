<?php

declare(strict_types=1);

namespace App\Authentication;

use App\Authentication\Adapter\LpaAuthAdapter;
use App\Storage\MezzioSessionStorage;
use App\Model\Service\Authentication\Identity\User;

class AuthenticationService
{
    private ?MezzioSessionStorage $storage = null;

    public function __construct(private readonly LpaAuthAdapter $adapter)
    {
    }

    public function setStorage(MezzioSessionStorage $storage): void
    {
        $this->storage = $storage;
    }

    public function getStorage(): ?MezzioSessionStorage
    {
        return $this->storage;
    }

    public function getIdentity(): ?User
    {
        if ($this->storage === null) {
            return null;
        }

        return $this->storage->read();
    }

    /**
     * Update the sharedSpaceId on the current identity and persist it to the
     * session immediately, so the user doesn't need to log in again to pick
     * up shared space membership (e.g. right after creating/joining one).
     */
    public function refreshSharedSpaceId(?string $sharedSpaceId): void
    {
        $identity = $this->getIdentity();

        if ($identity === null || $this->storage === null) {
            return;
        }

        $identity->setSharedSpaceId($sharedSpaceId);
        $this->storage->write($identity);
    }

    public function hasIdentity(): bool
    {
        return $this->getIdentity() !== null;
    }

    public function clearIdentity(): void
    {
        $this->storage?->clear();
    }

    private function getToken(): ?string
    {
        $identity = $this->getIdentity();
        if ($identity === null) {
            return null;
        }

        $token = $identity->token();
        return $token ?: null;
    }

    /**
     * Set the seconds until the session expires.
     *
     * @return int|null null if the session is not active/timed out
     */
    public function setSessionExpiry(int $expiresInSeconds): ?int
    {
        $token = $this->getToken();
        if ($token === null) {
            return null;
        }

        $result = $this->adapter->setSessionExpiry($token, $expiresInSeconds);

        if ($result === null || !isset($result['valid']) || !$result['valid']) {
            return null;
        }

        return $result['remainingSeconds'];
    }
}
