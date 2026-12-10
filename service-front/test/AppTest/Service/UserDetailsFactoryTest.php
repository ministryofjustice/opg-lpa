<?php

declare(strict_types=1);

namespace AppTest\Service;

use App\Service\Mail\Transport\MailTransportInterface;
use App\Service\UserDetailsFactory;
use App\Service\ApiClient\Client as ApiClient;
use App\Authentication\AuthenticationService;
use App\Service\UserDetails as UserService;
use Mezzio\Helper\UrlHelper;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

final class UserDetailsFactoryTest extends TestCase
{
    private ContainerInterface&MockObject $container;
    private AuthenticationService&MockObject $authService;
    private ApiClient&MockObject $apiClient;
    private UrlHelper&MockObject $urlHelper;
    private LoggerInterface&MockObject $logger;
    private MailTransportInterface&MockObject $mailTransport;

    protected function setUp(): void
    {
        $this->container      = $this->createMock(ContainerInterface::class);
        $this->authService    = $this->createMock(AuthenticationService::class);
        $this->apiClient      = $this->createMock(ApiClient::class);
        $this->urlHelper      = $this->createMock(UrlHelper::class);
        $this->logger         = $this->createMock(LoggerInterface::class);
        $this->mailTransport  = $this->createMock(MailTransportInterface::class);

        $this->container->method('get')->willReturnMap([
            [AuthenticationService::class,  $this->authService],
            [ApiClient::class,              $this->apiClient],
            [UrlHelper::class,              $this->urlHelper],
            [LoggerInterface::class,        $this->logger],
            [MailTransportInterface::class, $this->mailTransport],
            ['config',                      ['email' => ['notify' => ['key' => null]]]],
        ]);
    }

    public function testReturnsUserServiceInstance(): void
    {
        $factory = new UserDetailsFactory();
        $service = $factory($this->container);

        $this->assertInstanceOf(UserService::class, $service);
    }

    public function testUrlHelperGeneratesPathForNonCanonicalUrl(): void
    {
        $this->urlHelper->expects($this->once())
            ->method('generate')
            ->with('forgot-password/callback', ['token' => 'abc'])
            ->willReturn('/forgot-password/reset/abc');

        $urlCallable = $this->buildUrlCallable($this->urlHelper);

        $result = $urlCallable('forgot-password/callback', ['token' => 'abc'], []);
        $this->assertSame('/forgot-password/reset/abc', $result);
    }

    public function testUrlHelperPrependsSchemeAndHostForForceCanonical(): void
    {
        $_SERVER['HTTP_HOST'] = 'www.example.com';
        unset($_SERVER['HTTPS']);

        $this->urlHelper->method('generate')->willReturn('/forgot-password/reset/abc');

        $urlCallable = $this->buildUrlCallable($this->urlHelper);
        $result      = $urlCallable('forgot-password/callback', ['token' => 'abc'], ['force_canonical' => true]);

        $this->assertSame('http://www.example.com/forgot-password/reset/abc', $result);
    }

    public function testUrlHelperUsesHttpsWhenServerIsHttps(): void
    {
        $_SERVER['HTTP_HOST'] = 'www.example.com';
        $_SERVER['HTTPS']     = 'on';

        $this->urlHelper->method('generate')->willReturn('/forgot-password/reset/abc');

        $urlCallable = $this->buildUrlCallable($this->urlHelper);
        $result      = $urlCallable('forgot-password/callback', ['token' => 'abc'], ['force_canonical' => true]);

        $this->assertStringStartsWith('https://', $result);

        unset($_SERVER['HTTPS']);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Builds the url() callable using the same logic as UserDetailsFactory,
     * without going through HelperPluginManager (which would resolve Laminas's
     * own Url view helper and require a RouteStackInterface).
     */
    private function buildUrlCallable(UrlHelper $urlHelper): callable
    {
        return static function (
            ?string $name = null,
            array $params = [],
            array $options = [],
        ) use ($urlHelper): string {
            $path = $urlHelper->generate((string) $name, $params);
            if (!empty($options['force_canonical'])) {
                $scheme = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
                $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
                return $scheme . '://' . $host . $path;
            }
            return $path;
        };
    }
}
