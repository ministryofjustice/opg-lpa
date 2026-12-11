<?php

declare(strict_types=1);

namespace App\Authentication\Adapter;

use App\Service\ApiClient\Client;
use App\Service\ApiClient\Exception\ApiException;

class LpaAuthAdapter
{
    public function __construct(private readonly Client $client)
    {
    }

    public function getSessionExpiry(#[\SensitiveParameter] string $token): array|null|string
    {
        try {
            return $this->client->httpGet('/v2/session-expiry', [], true, true, ['CheckedToken' => $token]);
        } catch (ApiException) {
            return null;
        }
    }

    public function setSessionExpiry(#[\SensitiveParameter] string $token, int $expireInSeconds): array|null|string
    {
        try {
            return $this->client->httpPost(
                '/v2/session-set-expiry',
                ['expireInSeconds' => $expireInSeconds],
                ['CheckedToken' => $token],
            );
        } catch (ApiException $ex) {
            return $ex->getMessage();
        }
    }
}
