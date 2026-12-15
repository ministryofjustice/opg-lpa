<?php

declare(strict_types=1);

namespace Application\Command;

use Application\Model\DataAccess\Postgres\ApplicationData;
use Http\Adapter\Guzzle7\Client as GuzzleClient;
use MakeShared\GovPay\Client as GovPayClient;
use MakeShared\Logging\MetricsLogger;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

class MopUpPaymentsCommandFactory
{
    public function __invoke(ContainerInterface $container): MopUpPaymentsCommand
    {
        $payConfig = $container->get('config')['pay'];

        return new MopUpPaymentsCommand(
            $container->get(ApplicationData::class),
            new GovPayClient(new GuzzleClient(), $payConfig['key'], $payConfig['url']),
            $container->get(LoggerInterface::class),
            $container->get(MetricsLogger::class),
        );
    }
}
