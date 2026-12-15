<?php

declare(strict_types=1);

namespace MakeShared\GovPay\Response;

use MakeShared\GovPay\Exception\ApiException;
use Psr\Http\Message\ResponseInterface;

trait IncludeResponseTrait
{
    private ?ResponseInterface $response = null;

    public static function buildFromResponse(ResponseInterface $response): static
    {
        try {
            $decoded = json_decode((string) $response->getBody(), flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new ApiException(
                'Malformed JSON response from server',
                $response->getStatusCode(),
                $response
            );
        }

        $body     = (array) $decoded;
        $instance = new static($body);
        $instance->setResponse($response);

        return $instance;
    }

    public function setResponse(ResponseInterface $response): void
    {
        $this->response = $response;
    }

    public function getResponse(): ?ResponseInterface
    {
        return $this->response;
    }
}
