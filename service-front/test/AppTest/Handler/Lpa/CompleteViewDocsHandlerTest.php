<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa;

use App\Handler\Lpa\CompleteViewDocsHandler;
use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use App\Service\CompleteViewParamsHelper;
use App\Service\Lpa\Application as LpaApplicationService;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\ServerRequest;
use MakeShared\DataModel\Lpa\Lpa;
use MakeSharedTest\DataModel\FixturesData;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class CompleteViewDocsHandlerTest extends TestCase
{
    private TemplateRendererInterface&Stub $renderer;
    private LpaApplicationService&Stub $lpaApplicationService;
    private CompleteViewDocsHandler $handler;

    protected function setUp(): void
    {
        $this->renderer              = $this->createStub(TemplateRendererInterface::class);
        $this->lpaApplicationService = $this->createStub(LpaApplicationService::class);
        $this->renderer->method('render')->willReturn('html');

        $this->handler = $this->buildHandler();
    }

    private function buildHandler(): CompleteViewDocsHandler
    {
        $completeViewParamsHelper = $this->createStub(CompleteViewParamsHelper::class);
        $completeViewParamsHelper->method('build')->willReturn([]);

        return new CompleteViewDocsHandler(
            $this->renderer,
            $this->lpaApplicationService,
            $completeViewParamsHelper,
        );
    }

    private function createRequest(?Lpa $lpa = null): ServerRequest
    {
        $lpa = $lpa ?? FixturesData::getPfLpa();

        return (new ServerRequest())
            ->withMethod('GET')
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $this->createStub(FormFlowChecker::class))
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/view-docs');
    }

    /**
     * @param class-string $class
     */
    private function mockProperty(string $property, string $class): MockObject
    {
        $mock              = $this->createMock($class);
        $this->{$property} = $mock;
        $this->handler     = $this->buildHandler();

        return $mock;
    }

    public function testLocksLpaWhenNotAlreadyLocked(): void
    {
        $lpaApplicationService = $this->mockProperty('lpaApplicationService', LpaApplicationService::class);
        $lpa                   = FixturesData::getPfLpa();
        $lpa->locked           = false;

        $lpaApplicationService->expects($this->once())->method('lockLpa')->with($lpa);

        $this->handler->handle($this->createRequest($lpa));
    }

    public function testDoesNotLockLpaWhenAlreadyLocked(): void
    {
        $lpaApplicationService = $this->mockProperty('lpaApplicationService', LpaApplicationService::class);
        $lpa                   = FixturesData::getPfLpa();
        $lpa->locked           = true;

        $lpaApplicationService->expects($this->never())->method('lockLpa');

        $this->handler->handle($this->createRequest($lpa));
    }

    public function testReturnsHtmlResponse(): void
    {
        $response = $this->handler->handle($this->createRequest());

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testRendersCorrectTemplate(): void
    {
        $renderer = $this->mockProperty('renderer', TemplateRendererInterface::class);
        $renderer->expects($this->once())->method('render')
            ->with('application/authenticated/lpa/complete/view-docs.twig', $this->anything())
            ->willReturn('html');

        $this->handler->handle($this->createRequest());
    }

    public function testViewParamsFromHelperPassedToRenderer(): void
    {
        $renderer = $this->mockProperty('renderer', TemplateRendererInterface::class);
        $lpa      = FixturesData::getPfLpa();
        $params   = ['lp1Url' => '/lpa/download/123', 'cloneUrl' => '/clone/123'];

        $completeViewParamsHelper = $this->createStub(CompleteViewParamsHelper::class);
        $completeViewParamsHelper->method('build')->willReturn($params);

        $handler = new CompleteViewDocsHandler(
            $renderer,
            $this->lpaApplicationService,
            $completeViewParamsHelper,
        );

        $renderer->expects($this->once())->method('render')
            ->with($this->anything(), $this->callback(
                function (array $vars): bool {
                    $this->assertSame('/lpa/download/123', $vars['lp1Url']);
                    $this->assertSame('/clone/123', $vars['cloneUrl']);
                    return true;
                }
            ))
            ->willReturn('html');

        $handler->handle($this->createRequest($lpa));
    }
}
