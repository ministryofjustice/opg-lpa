<?php

declare(strict_types=1);

namespace Application\Command;

use Application\Model\DataAccess\Postgres\SharedSpaceData;
use DateTime;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class SharedSpaceInviteCleanupCommand extends Command
{
    /** @psalm-suppress PossiblyUnusedMethod */
    public function __construct(
        private SharedSpaceData $sharedSpaceData,
        private LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    public function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->logger->info('Shared Space Invite cleanup started');

        $deleted = $this->sharedSpaceData->deleteInvitesBefore(new DateTime('-30 days'));

        $this->logger->info('Shared Space Invite cleanup completed', ['deleted' => $deleted]);

        return 0;
    }
}
