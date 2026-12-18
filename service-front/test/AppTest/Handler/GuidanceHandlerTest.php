<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Handler\GuidanceHandler;
use App\Middleware\RequestAttribute;
use App\Model\Service\Authentication\Identity\User;
use App\Service\Guidance\GuidanceService;
use DateTime;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\ServerRequest;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class GuidanceHandlerTest extends TestCase
{
    private TemplateRendererInterface&MockObject $renderer;
    private GuidanceService&MockObject $guidanceService;
    private string|false $sharedSpacesEnabled;

    protected function setUp(): void
    {
        $this->renderer = $this->createMock(TemplateRendererInterface::class);
        $this->guidanceService = $this->createMock(GuidanceService::class);
        $this->sharedSpacesEnabled = getenv('SHARED_SPACES_ENABLED');
    }

    protected function tearDown(): void
    {
        putenv($this->sharedSpacesEnabled === false
            ? 'SHARED_SPACES_ENABLED'
            : 'SHARED_SPACES_ENABLED=' . $this->sharedSpacesEnabled);
    }

    public function testRendersGuidancePageWithLayoutForStandardRequest(): void
    {
        $handler = new GuidanceHandler($this->renderer, $this->guidanceService);
        $data = ['sections' => [['id' => 'topic-1']]];

        $this->guidanceService
            ->expects($this->once())
            ->method('parseMarkdown')
            ->with(false)
            ->willReturn($data);

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with('guidance/opg-help-with-layout.twig', $data)
            ->willReturn('<html>guidance</html>');

        $response = $handler->handle(new ServerRequest());

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertEquals(200, $response->getStatusCode());
    }

    public function testRendersGuidanceContentTemplateForAjaxRequest(): void
    {
        $handler = new GuidanceHandler($this->renderer, $this->guidanceService);
        $data = ['sections' => [['id' => 'topic-1']]];

        $this->guidanceService
            ->expects($this->once())
            ->method('parseMarkdown')
            ->willReturn($data);

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with('guidance/opg-help-content.twig', $data)
            ->willReturn('<html>guidance content</html>');

        $request = (new ServerRequest())
            ->withHeader('X-Requested-With', 'XMLHttpRequest');

        $response = $handler->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    /**
     * @return array<string, array{string, ?string, bool}>
     */
    public static function sharedSpaceProvider(): array
    {
        return [
            'member of a shared space' => ['true', 'space-1', true],
            'not in a shared space'    => ['true', null, false],
            'shared spaces turned off' => ['false', 'space-1', false],
        ];
    }

    #[DataProvider('sharedSpaceProvider')]
    public function testTellsGuidanceWhetherTheUserIsInASharedSpace(
        string $sharedSpacesEnabled,
        ?string $sharedSpaceId,
        bool $expected,
    ): void {
        putenv('SHARED_SPACES_ENABLED=' . $sharedSpacesEnabled);
        $handler = new GuidanceHandler($this->renderer, $this->guidanceService);

        $this->guidanceService
            ->expects($this->once())
            ->method('parseMarkdown')
            ->with($expected)
            ->willReturn(['sections' => []]);

        $request = (new ServerRequest())->withAttribute(
            RequestAttribute::IDENTITY,
            new User('user-1', 'token', 10000, new DateTime('2026-01-01'), false, $sharedSpaceId),
        );

        $handler->handle($request);
    }
}
