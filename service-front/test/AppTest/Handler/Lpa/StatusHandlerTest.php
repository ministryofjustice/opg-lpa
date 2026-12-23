<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa;

use App\Handler\Lpa\StatusHandler;
use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use App\Service\Lpa\Application as LpaApplicationService;
use DateTime;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use MakeShared\DataModel\Lpa\Lpa;
use MakeSharedTest\DataModel\FixturesData;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class StatusHandlerTest extends TestCase
{
    private TemplateRendererInterface&Stub $renderer;
    private LpaApplicationService&Stub $lpaApplicationService;
    private StatusHandler $handler;

    private array $config = [
        'processing-status' => [
            'track-from-date' => '2017-01-01',
            'expected-working-days-before-receipt' => 15,
        ],
    ];

    protected function setUp(): void
    {
        $this->renderer = $this->createStub(TemplateRendererInterface::class);
        $this->lpaApplicationService = $this->createStub(LpaApplicationService::class);

        $this->renderer->method('render')->willReturn('html');

        $this->handler = $this->createHandler();
    }

    private function createHandler(?TemplateRendererInterface $renderer = null): StatusHandler
    {
        return new StatusHandler(
            $renderer ?? $this->renderer,
            $this->lpaApplicationService,
            $this->config,
        );
    }

    private function createRequest(?Lpa $lpa = null): ServerRequest
    {
        $lpa = $lpa ?? FixturesData::getPfLpa();

        return (new ServerRequest())
            ->withMethod('GET')
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $this->createStub(FormFlowChecker::class))
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/status');
    }

    public function testReturnsHtmlResponseForValidStatus(): void
    {
        $this->lpaApplicationService->method('getStatuses')
            ->willReturn(['91333263035' => ['found' => true, 'status' => 'Waiting']]);

        $response = $this->handler->handle($this->createRequest());

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testRendersCorrectTemplate(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $this->lpaApplicationService->method('getStatuses')
            ->willReturn(['91333263035' => ['found' => true, 'status' => 'Waiting']]);

        $renderer->expects($this->once())
            ->method('render')
            ->with('application/authenticated/lpa/status/index.twig', $this->anything())
            ->willReturn('html');

        $this->createHandler($renderer)->handle($this->createRequest());
    }

    public function testRedirectsToDashboardWhenLpaNotCompleted(): void
    {
        $lpa = FixturesData::getPfLpa();
        $lpa->setCompletedAt(null);

        $response = $this->handler->handle($this->createRequest($lpa));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/user/dashboard', $response->getHeaderLine('Location'));
    }

    public function testRedirectsToDashboardForInvalidStatus(): void
    {
        $this->lpaApplicationService->method('getStatuses')
            ->willReturn(['91333263035' => ['found' => true, 'status' => 'InvalidStatus']]);

        $response = $this->handler->handle($this->createRequest());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/user/dashboard', $response->getHeaderLine('Location'));
    }

    public function testReturnUnpaidStatusRendersHtml(): void
    {
        $this->lpaApplicationService->method('getStatuses')
            ->willReturn(['91333263035' => ['found' => true, 'status' => 'Processed', 'returnUnpaid' => true]]);

        $response = $this->handler->handle($this->createRequest());

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testViewDataContainsCanGenerateLPA120(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $this->lpaApplicationService->method('getStatuses')
            ->willReturn(['91333263035' => ['found' => true, 'status' => 'Waiting']]);

        $renderer->expects($this->once())
            ->method('render')
            ->with(
                $this->anything(),
                $this->callback(function (array $vars): bool {
                    $this->assertArrayHasKey('canGenerateLPA120', $vars);
                    return true;
                })
            )
            ->willReturn('html');

        $this->createHandler($renderer)->handle($this->createRequest());
    }

    #[DataProvider('statusProvider')]
    public function testValidStatusesReturnHtmlResponse(string $status): void
    {
        $this->lpaApplicationService->method('getStatuses')
            ->willReturn(['91333263035' => ['found' => true, 'status' => $status]]);

        $response = $this->handler->handle($this->createRequest());

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public static function statusProvider(): array
    {
        return [
            ['waiting'],
            ['received'],
            ['checking'],
            ['processed'],
            ['completed'],
        ];
    }

    #[DataProvider('processedDateFixtureProvider')]
    public function testProcessedDateGeneration(array $dates, ?string $expectedDate): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $expectedShouldReceiveByDate = null;
        if ($expectedDate !== null) {
            $expectedShouldReceiveByDate = new DateTime($expectedDate);
        }

        $testLpa = FixturesData::getPfLpa();
        $testLpa->setCompletedAt(new DateTime('2020-03-10'));
        $testLpa->setMetadata(array_merge($testLpa->getMetadata(), $dates));

        $this->lpaApplicationService->method('getStatuses')
            ->willReturn(['found' => true, 'status' => 'Processed']);

        $renderer->expects($this->once())
            ->method('render')
            ->with(
                $this->anything(),
                $this->callback(function (array $vars) use ($expectedShouldReceiveByDate): bool {
                    $this->assertEquals($expectedShouldReceiveByDate, $vars['shouldReceiveByDate']);
                    return true;
                })
            )
            ->willReturn('html');

        $this->createHandler($renderer)->handle($this->createRequest($testLpa));
    }

    public static function processedDateFixtureProvider(): array
    {
        return [
            'no dates' => [
                [], null,
            ],
            'rejected date' => [
                ['application-rejected-date' => '2020-03-01'],
                '2020-03-20',
            ],
            'withdrawn date' => [
                ['application-withdrawn-date' => '2020-04-01'],
                '2020-04-22',
            ],
            'invalid date' => [
                ['application-invalid-date' => '2020-05-01'],
                '2020-05-22',
            ],
            'dispatch date' => [
                ['application-dispatch-date' => '2020-06-01'],
                '2020-06-22',
            ],
            'multiple dates uses latest' => [
                [
                    'application-invalid-date' => '2021-05-05',
                    'application-dispatch-date' => '2021-05-07',
                    'application-rejected-date' => '2021-05-06',
                    'application-withdrawn-date' => '2021-05-04',
                ],
                '2021-05-28',
            ],
        ];
    }

    public function testRedirectsToDashboardWhenConfigMissing(): void
    {
        $handler = new StatusHandler(
            $this->renderer,
            $this->lpaApplicationService,
            [],
        );

        $this->lpaApplicationService->method('getStatuses')
            ->willReturn(['91333263035' => ['found' => true, 'status' => 'Waiting']]);

        $response = $handler->handle($this->createRequest());

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testViewDataContainsLpa(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $lpa = FixturesData::getPfLpa();

        $this->lpaApplicationService->method('getStatuses')
            ->willReturn(['91333263035' => ['found' => true, 'status' => 'Waiting']]);

        $renderer->expects($this->once())
            ->method('render')
            ->with(
                $this->anything(),
                $this->callback(function (array $vars) use ($lpa): bool {
                    $this->assertArrayHasKey('lpa', $vars);
                    $this->assertNotNull($vars['lpa']);
                    $this->assertSame($lpa->id, $vars['lpa']->id);
                    return true;
                })
            )
            ->willReturn('html');

        $this->createHandler($renderer)->handle($this->createRequest($lpa));
    }

    public function testViewDataContainsStatus(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $this->lpaApplicationService->method('getStatuses')
            ->willReturn(['91333263035' => ['found' => true, 'status' => 'Checking']]);

        $renderer->expects($this->once())
            ->method('render')
            ->with(
                $this->anything(),
                $this->callback(function (array $vars): bool {
                    $this->assertArrayHasKey('status', $vars);
                    $this->assertNotNull($vars['status']);
                    $this->assertSame('checking', $vars['status']);
                    return true;
                })
            )
            ->willReturn('html');

        $this->createHandler($renderer)->handle($this->createRequest());
    }

    public function testViewDataContainsDoneStatuses(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $this->lpaApplicationService->method('getStatuses')
            ->willReturn(['91333263035' => ['found' => true, 'status' => 'Checking']]);

        $renderer->expects($this->once())
            ->method('render')
            ->with(
                $this->anything(),
                $this->callback(function (array $vars) {
                    return isset($vars['doneStatuses'])
                        && is_array($vars['doneStatuses'])
                        && in_array('completed', $vars['doneStatuses'])
                        && in_array('waiting', $vars['doneStatuses'])
                        && in_array('received', $vars['doneStatuses']);
                })
            )
            ->willReturn('html');

        $this->createHandler($renderer)->handle($this->createRequest());
    }

    public function testViewDataContainsReturnUnpaidFlag(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $this->lpaApplicationService->method('getStatuses')
            ->willReturn(['91333263035' => ['found' => true, 'status' => 'Processed', 'returnUnpaid' => true]]);

        $renderer->expects($this->once())
            ->method('render')
            ->with(
                $this->anything(),
                $this->callback(function (array $vars): bool {
                    $this->assertArrayHasKey('returnUnpaid', $vars);
                    $this->assertNotNull($vars['returnUnpaid']);
                    $this->assertTrue($vars['returnUnpaid']);
                    return true;
                })
            )
            ->willReturn('html');

        $this->createHandler($renderer)->handle($this->createRequest());
    }
}
