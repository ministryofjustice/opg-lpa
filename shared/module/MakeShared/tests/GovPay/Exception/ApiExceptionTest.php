<?php

declare(strict_types=1);

namespace MakeSharedTest\GovPay\Exception;

use GuzzleHttp\Psr7\Response as GuzzleResponse;
use MakeShared\GovPay\Exception\ApiException;
use MakeShared\GovPay\Exception\PayException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ApiException::class)]
class ApiExceptionTest extends TestCase
{
    public function testExposesMessageCodeAndResponse(): void
    {
        $response  = new GuzzleResponse(404, [], 'not found');
        $exception = new ApiException('Payment not found', 404, $response);

        $this->assertInstanceOf(PayException::class, $exception);
        $this->assertSame('Payment not found', $exception->getMessage());
        $this->assertSame(404, $exception->getCode());
        $this->assertSame($response, $exception->getApiResponse());
    }
}
