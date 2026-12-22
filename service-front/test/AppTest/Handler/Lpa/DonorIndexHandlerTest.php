<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa;

use App\Handler\Lpa\DonorIndexHandler;
use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\ServerRequest;
use MakeShared\DataModel\Common\Dob;
use MakeShared\DataModel\Common\LongName;
use MakeShared\DataModel\Lpa\Document\Document;
use MakeShared\DataModel\Lpa\Document\Donor;
use MakeShared\DataModel\Lpa\Lpa;
use Mezzio\Helper\UrlHelper;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class DonorIndexHandlerTest extends TestCase
{
    private TemplateRendererInterface&MockObject $renderer;
    private UrlHelper&MockObject $urlHelper;
    private DonorIndexHandler $handler;

    protected function setUp(): void
    {
        $this->renderer  = $this->createMock(TemplateRendererInterface::class);
        $this->urlHelper = $this->createMock(UrlHelper::class);

        $this->handler = new DonorIndexHandler(
            $this->renderer,
            $this->urlHelper,
        );
    }

    private function createLpa(?Donor $donor = null): Lpa
    {
        $lpa                   = new Lpa();
        $lpa->id               = 91333263035;
        $lpa->document         = new Document();
        $lpa->document->donor  = $donor;

        return $lpa;
    }

    private function createDonor(): Donor
    {
        $donor       = new Donor();
        $donor->name = new LongName(['title' => 'Miss', 'first' => 'Unit', 'last' => 'Test']);
        $donor->dob  = new Dob(['date' => '1970-02-01']);

        return $donor;
    }

    private function createRequest(Lpa $lpa): ServerRequest
    {
        $flowChecker = $this->createMock(FormFlowChecker::class);
        $flowChecker->method('nextRoute')->willReturn('lpa/when-lpa-starts');
        $flowChecker->method('getRouteOptions')->willReturn([]);

        return (new ServerRequest())
            ->withMethod('GET')
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $flowChecker)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/donor');
    }

    public function testIndexWithNoDonorRendersWithAddUrlOnly(): void
    {
        $lpa = $this->createLpa();

        $this->urlHelper
            ->expects($this->once())
            ->method('generate')
            ->with('lpa/donor/add', ['lpa-id' => $lpa->id])
            ->willReturn('/lpa/91333263035/donor/add');

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/lpa/donor/index.twig',
                $this->callback(function (array $vars): bool {
                    $this->assertSame('/lpa/91333263035/donor/add', $vars['addUrl']);
                    $this->assertNull($vars['editUrl']);
                    $this->assertNull($vars['nextUrl']);
                    return true;
                })
            )
            ->willReturn('rendered-html');

        $response = $this->handler->handle($this->createRequest($lpa));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame('rendered-html', $response->getBody()->__toString());
    }

    public function testIndexWithDonorRendersWithAllUrls(): void
    {
        $lpa = $this->createLpa($this->createDonor());

        $this->urlHelper
            ->expects($this->exactly(3))
            ->method('generate')
            ->willReturnMap([
                ['lpa/donor/add', ['lpa-id' => $lpa->id], [], '/lpa/91333263035/donor/add'],
                ['lpa/donor/edit', ['lpa-id' => $lpa->id], [], '/lpa/91333263035/donor/edit'],
                ['lpa/when-lpa-starts', ['lpa-id' => $lpa->id], [], '/lpa/91333263035/when-lpa-starts'],
            ]);

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/lpa/donor/index.twig',
                $this->callback(function (array $vars): bool {
                    $this->assertSame('/lpa/91333263035/donor/add', $vars['addUrl']);
                    $this->assertSame('/lpa/91333263035/donor/edit', $vars['editUrl']);
                    $this->assertSame('/lpa/91333263035/when-lpa-starts', $vars['nextUrl']);
                    return true;
                })
            )
            ->willReturn('rendered-html');

        $response = $this->handler->handle($this->createRequest($lpa));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }
}
