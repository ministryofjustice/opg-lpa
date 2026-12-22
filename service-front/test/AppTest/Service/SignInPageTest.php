<?php

declare(strict_types=1);

namespace AppTest\Service;

use App\Service\SignInPage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SignInPageTest extends TestCase
{
    /**
     * @return array<string, array{?string, string}>
     */
    public static function pathProvider(): array
    {
        return [
            'no state'     => [null, '/home'],
            'timed out'    => ['timeout', '/home/timeout'],
            'system error' => ['internal-system-error', '/home/internal-system-error'],
        ];
    }

    #[DataProvider('pathProvider')]
    public function testPath(?string $state, string $expected): void
    {
        $this->assertSame($expected, SignInPage::path($state));
    }
}
