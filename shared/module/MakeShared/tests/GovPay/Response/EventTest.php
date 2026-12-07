<?php

declare(strict_types=1);

namespace MakeSharedTest\GovPay\Response;

use MakeShared\GovPay\Response\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Event::class)]
class EventTest extends TestCase
{
    public function testHydratesFields(): void
    {
        $event = new Event([
            'payment_id' => 'pay-1',
            'state'      => (object) ['status' => 'success', 'finished' => true],
            'updated'    => '2024-01-01T00:00:00.000Z',
        ]);

        $this->assertSame('pay-1', $event->payment_id);
        $this->assertSame('success', $event->state->status);
        $this->assertTrue($event->state->finished);
        $this->assertSame('2024-01-01T00:00:00.000Z', $event->updated);
    }

    public function testDefaultsWhenFieldsMissing(): void
    {
        $event = new Event([]);

        $this->assertSame('', $event->payment_id);
        $this->assertSame('', $event->state->status);
        $this->assertFalse($event->state->finished);
        $this->assertSame('', $event->updated);
    }
}
