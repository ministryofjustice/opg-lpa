<?php

declare(strict_types=1);

namespace ApplicationTest\Command;

use Application\Command\SharedSpaceInviteCleanupCommand;
use Application\Model\DataAccess\Postgres\SharedSpaceData;
use DateTime;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class SharedSpaceInviteCleanupCommandTest extends TestCase
{
    private MockObject&SharedSpaceData $sharedSpaceData;
    private MockObject&LoggerInterface $logger;
    private SharedSpaceInviteCleanupCommand $command;

    protected function setUp(): void
    {
        $this->sharedSpaceData = $this->createMock(SharedSpaceData::class);
        $this->logger = $this->createMock(LoggerInterface::class);

        $this->command = new SharedSpaceInviteCleanupCommand(
            $this->sharedSpaceData,
            $this->logger,
        );
    }

    public function testRun(): void
    {
        $this->sharedSpaceData->expects($this->once())
            ->method('deleteInvitesBefore')
            ->with($this->callback(function (DateTime $d): bool {
                $this->assertEqualsWithDelta(new DateTime('-30 days'), $d, 0.1);
                return true;
            }))
            ->willReturn(5);

        $matcher = $this->exactly(2);
        $this->logger->expects($matcher)
            ->method('info')
            ->willReturnCallback(function (...$args) use ($matcher) {
                /** @psalm-suppress InternalMethod */
                match ($matcher->numberOfInvocations()) {
                    1 => $this->assertEquals(['Shared Space Invite cleanup started', []], $args),
                    2 => $this->assertEquals(['Shared Space Invite cleanup completed', ['deleted' => 5]], $args),
                };
            });

        $exitCode = $this->command->execute($this->createMock(InputInterface::class), $this->createMock(OutputInterface::class));

        $this->assertEquals(0, $exitCode);
    }
}
