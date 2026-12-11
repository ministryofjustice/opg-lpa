<?php

declare(strict_types=1);

namespace AppTest\Route;

use Laminas\Diactoros\ServerRequest;
use Laminas\Diactoros\Uri;
use Laminas\HttpHandlerRunner\RequestHandlerRunnerInterface;
use Laminas\Stratigility\MiddlewarePipe;
use Mezzio\Application;
use Mezzio\MiddlewareContainer;
use Mezzio\MiddlewareFactory;
use Mezzio\Router\FastRouteRouter;
use Mezzio\Router\RouteCollector;
use Mezzio\Router\RouteResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Everyone signs in with GOV.UK One Login, so the password sign-in, registration and
 * account-change pages are gone, while linking an existing account still works.
 */
class RemovedPasswordRoutesTest extends TestCase
{
    private FastRouteRouter $router;

    protected function setUp(): void
    {
        $this->router = new FastRouteRouter();

        $container = $this->createMock(ContainerInterface::class);
        $factory   = new MiddlewareFactory(new MiddlewareContainer($container));

        $app = new Application(
            $factory,
            new MiddlewarePipe(),
            new RouteCollector($this->router),
            $this->createMock(RequestHandlerRunnerInterface::class),
        );

        (require __DIR__ . '/../../../config/routes.php')($app, $factory, $container);
    }

    private function match(string $method, string $path): RouteResult
    {
        return $this->router->match(
            (new ServerRequest())->withMethod($method)->withUri(new Uri('http://localhost' . $path))
        );
    }

    #[DataProvider('removedPaths')]
    public function testRemovedPageMatchesNoRoute(string $method, string $path): void
    {
        $result = $this->match($method, $path);

        $this->assertTrue($result->isFailure(), "Expected {$method} {$path} to match no route");
        $this->assertFalse($result->isMethodFailure(), "Expected {$method} {$path} to be a 404, not a 405");
    }

    /** @return array<string, array{string, string}> */
    public static function removedPaths(): array
    {
        $paths = [
            '/login',
            '/login/timeout',
            '/login/internal-system-error',
            '/signup',
            '/signup/confirm/abc123',
            '/signup/resend-email',
            '/forgot-password',
            '/user/change-password',
            '/user/change-email-address',
            '/user/change-email-address/verify/abc123',
        ];

        $cases = [];
        foreach ($paths as $path) {
            $cases["GET {$path}"]  = ['GET', $path];
            $cases["POST {$path}"] = ['POST', $path];
        }

        return $cases;
    }

    #[DataProvider('linkingPaths')]
    public function testLinkingPageStillMatches(string $path, string $routeName): void
    {
        foreach (['GET', 'POST'] as $method) {
            $result = $this->match($method, $path);

            $this->assertTrue($result->isSuccess(), "Expected {$method} {$path} to match");
            $this->assertSame($routeName, $result->getMatchedRouteName());
        }
    }

    /** @return array<string, array{string, string}> */
    public static function linkingPaths(): array
    {
        return [
            'link account'               => ['/link-account', 'link-account'],
            'link account reset request' => ['/link-account/reset-password', 'link-account.reset-password'],
            'emailed reset link'         => ['/forgot-password/reset/abc123', 'forgot-password/callback'],
        ];
    }
}
