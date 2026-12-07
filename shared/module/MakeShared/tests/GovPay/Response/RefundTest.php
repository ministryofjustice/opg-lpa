<?php

declare(strict_types=1);

namespace MakeSharedTest\GovPay\Response;

use GuzzleHttp\Psr7\Response as GuzzleResponse;
use MakeShared\GovPay\Response\IncludeResponseTrait;
use MakeShared\GovPay\Response\Refund;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Refund::class)]
#[CoversClass(IncludeResponseTrait::class)]
class RefundTest extends TestCase
{
    public function testHydratesFields(): void
    {
        $refund = new Refund(['refund_id' => 'ref-1', 'amount' => 500, 'status' => 'submitted']);

        $this->assertSame('ref-1', $refund->refund_id);
        $this->assertSame(500, $refund->amount);
        $this->assertSame('submitted', $refund->status);
    }

    public function testDefaultsWhenFieldsMissing(): void
    {
        $refund = new Refund([]);

        $this->assertSame('', $refund->refund_id);
        $this->assertSame(0, $refund->amount);
        $this->assertSame('', $refund->status);
    }

    public function testBuildFromResponseHydratesAndKeepsResponse(): void
    {
        $response = new GuzzleResponse(202, [], (string) json_encode([
            'refund_id' => 'ref-2',
            'amount'    => 250,
            'status'    => 'success',
        ]));

        $refund = Refund::buildFromResponse($response);

        $this->assertSame('ref-2', $refund->refund_id);
        $this->assertSame(250, $refund->amount);
        $this->assertSame('success', $refund->status);
        $this->assertSame($response, $refund->getResponse());
    }
}
