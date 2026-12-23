<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Handler\PrivacyHandler;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\ServerRequest;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\TestCase;

final class PrivacyHandlerTest extends TestCase
{
    public function testRendersPrivacyPage(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer
            ->expects($this->once())
            ->method('render')
            ->with('application/general/home/privacy.twig')
            ->willReturn('<html>privacy</html>');

        $response = (new PrivacyHandler($renderer))->handle(new ServerRequest());

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());
    }
}
