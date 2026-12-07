<?php

declare(strict_types=1);

namespace MakeSharedTest\GovPay\Response;

use MakeShared\GovPay\Response\PaymentState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PaymentState::class)]
class PaymentStateTest extends TestCase
{
    public function testHydratesAllFieldsFromArray(): void
    {
        $state = new PaymentState([
            'status'   => 'failed',
            'finished' => true,
            'code'     => 'P0010',
            'message'  => 'Payment method rejected',
        ]);

        $this->assertSame('failed', $state->status);
        $this->assertTrue($state->finished);
        $this->assertSame('P0010', $state->code);
        $this->assertSame('Payment method rejected', $state->message);
    }

    public function testHydratesFromObjectAsProducedByJsonDecode(): void
    {
        $state = new PaymentState((object) ['status' => 'success', 'finished' => true]);

        $this->assertSame('success', $state->status);
        $this->assertTrue($state->finished);
        $this->assertNull($state->code);
        $this->assertNull($state->message);
    }

    public function testDefaultsWhenNoDetailsGiven(): void
    {
        $state = new PaymentState();

        $this->assertSame('', $state->status);
        $this->assertFalse($state->finished);
        $this->assertNull($state->code);
        $this->assertNull($state->message);
    }

    public function testValuesAreCastToExpectedTypes(): void
    {
        $state = new PaymentState(['status' => 123, 'finished' => 1, 'code' => 456, 'message' => 789]);

        $this->assertSame('123', $state->status);
        $this->assertTrue($state->finished);
        $this->assertSame('456', $state->code);
        $this->assertSame('789', $state->message);
    }
}
