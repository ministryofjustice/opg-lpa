<?php

declare(strict_types=1);

namespace Application;

use function getenv;

enum Feature: string
{
    case CypressFixtures = 'CYPRESS_FIXTURES_ENABLED';

    public function isEnabled(): bool
    {
        return getenv($this->value) === 'true';
    }
}
