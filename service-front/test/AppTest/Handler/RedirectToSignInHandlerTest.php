<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Handler\RedirectToSignInHandler;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use PHPUnit\Framework\TestCase;

final class RedirectToSignInHandlerTest extends TestCase
{
    public function testRedirectsToTheOneLoginSignInPage(): void
    {
        $response = (new RedirectToSignInHandler())->handle(new ServerRequest());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/home', $response->getHeaderLine('Location'));
    }
}
