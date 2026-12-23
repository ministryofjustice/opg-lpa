<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Handler\HomeHandler;
use Laminas\Diactoros\ServerRequest;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class HomeHandlerTest extends TestCase
{
    private TemplateRendererInterface&MockObject $renderer;

    protected function setUp(): void
    {
        $this->renderer = $this->createMock(TemplateRendererInterface::class);
    }

    /**
     * @return array<string, array{?string, bool, bool}>
     */
    public static function signedOutStates(): array
    {
        return [
            'no state'              => [null, false, false],
            'timed out'             => ['timeout', true, false],
            'internal system error' => ['internal-system-error', false, true],
        ];
    }

    #[DataProvider('signedOutStates')]
    public function testTellsASignedOutUserWhyTheyWereSignedOut(?string $state, bool $isTimeout, bool $isInternalSystemError): void
    {
        $handler = new HomeHandler($this->renderer);

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/general/home/index.twig',
                $this->callback(function ($params) use ($isTimeout, $isInternalSystemError): bool {
                    $this->assertSame($isTimeout, $params['isTimeout']);
                    $this->assertSame($isInternalSystemError, $params['isInternalSystemError']);
                    return true;
                })
            )
            ->willReturn('<html>home</html>');

        $handler->handle(new ServerRequest()->withAttribute('state', $state));
    }
}
