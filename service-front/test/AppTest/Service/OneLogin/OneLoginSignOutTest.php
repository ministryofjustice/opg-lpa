<?php

declare(strict_types=1);

namespace AppTest\Service\OneLogin;

use App\Service\OneLogin\OneLoginService;
use App\Service\OneLogin\OneLoginSignOut;
use Exception;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

final class OneLoginSignOutTest extends TestCase
{
    private const string ID_TOKEN = 'header.payload.sig';
    private const string DONE_URL = 'https://www.gov.uk/done/lasting-power-of-attorney';
    private const string MOCK_REDIRECT_URI = 'https://front-ssl/auth/redirect';
    private const string ONE_LOGIN_LOGOUT_URL = 'https://oidc.example.com/logout?id_token_hint=header.payload.sig';

    private OneLoginService&Stub $oneLoginService;
    private LoggerInterface&Stub $logger;

    protected function setUp(): void
    {
        $this->oneLoginService = $this->createStub(OneLoginService::class);
        $this->logger          = $this->createStub(LoggerInterface::class);
    }

    private function signOut(
        ?OneLoginService $oneLoginService = null,
        ?LoggerInterface $logger = null,
    ): OneLoginSignOut {
        return new OneLoginSignOut($oneLoginService ?? $this->oneLoginService, $logger ?? $this->logger);
    }

    public function testReturnsOneLoginLogoutUrl(): void
    {
        $oneLoginService = $this->createMock(OneLoginService::class);
        $oneLoginService
            ->expects($this->once())
            ->method('logoutUrl')
            ->with(self::ID_TOKEN, self::DONE_URL, self::MOCK_REDIRECT_URI)
            ->willReturn(self::ONE_LOGIN_LOGOUT_URL);

        $this->assertSame(
            self::ONE_LOGIN_LOGOUT_URL,
            $this->signOut($oneLoginService)->url(self::ID_TOKEN, self::DONE_URL, self::MOCK_REDIRECT_URI),
        );
    }

    public function testReturnsNullWithoutCallingTheApiWhenThereIsNoIdToken(): void
    {
        $oneLoginService = $this->createMock(OneLoginService::class);
        $oneLoginService->expects($this->never())->method('logoutUrl');

        $this->assertNull($this->signOut($oneLoginService)->url(null, self::DONE_URL));
    }

    /**
     * @return array<string, array{Throwable}>
     */
    public static function failureProvider(): array
    {
        return [
            'API error'         => [new RuntimeException('API unavailable')],
            'transport failure' => [new class ('API unavailable') extends Exception implements ClientExceptionInterface {
            }],
        ];
    }

    #[DataProvider('failureProvider')]
    public function testReturnsNullAndLogsWhenTheUrlCannotBeBuilt(Throwable $failure): void
    {
        $this->oneLoginService->method('logoutUrl')->willThrowException($failure);

        $logger = $this->createMock(LoggerInterface::class);
        $logger
            ->expects($this->once())
            ->method('warning')
            ->with('auth.onelogin.logout_url_failed', ['message' => 'API unavailable']);

        $this->assertNull($this->signOut(null, $logger)->url(self::ID_TOKEN, self::DONE_URL));
    }
}
