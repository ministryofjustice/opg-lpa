<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa\PeopleToNotify;

use App\Handler\Lpa\PeopleToNotify\PeopleToNotifyConfirmDeleteHandler;
use App\Middleware\RequestAttribute;
use App\Middleware\StubMiddleware;
use App\Service\Lpa\Application as LpaApplicationService;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use MakeShared\DataModel\Common\Address;
use MakeShared\DataModel\Common\Name;
use MakeShared\DataModel\Lpa\Document\Document;
use MakeShared\DataModel\Lpa\Document\NotifiedPerson;
use MakeShared\DataModel\Lpa\Lpa;
use Mezzio\Helper\UrlHelper;
use Mezzio\Router\Route;
use Mezzio\Router\RouteResult;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class PeopleToNotifyConfirmDeleteHandlerTest extends TestCase
{
    private LpaApplicationService&Stub $lpaApplicationService;
    private TemplateRendererInterface&Stub $renderer;
    private UrlHelper&Stub $urlHelper;
    private PeopleToNotifyConfirmDeleteHandler $handler;

    protected function setUp(): void
    {
        $this->buildFixtures();
    }

    /** @param list<string> $mocks properties that need expectations in the calling test */
    private function buildFixtures(array $mocks = []): void
    {
        $this->lpaApplicationService = in_array('lpaApplicationService', $mocks, true)
            ? $this->createMock(LpaApplicationService::class)
            : $this->createStub(LpaApplicationService::class);
        $this->renderer = in_array('renderer', $mocks, true)
            ? $this->createMock(TemplateRendererInterface::class)
            : $this->createStub(TemplateRendererInterface::class);
        $this->urlHelper = in_array('urlHelper', $mocks, true)
            ? $this->createMock(UrlHelper::class)
            : $this->createStub(UrlHelper::class);

        $this->handler = new PeopleToNotifyConfirmDeleteHandler(
            $this->lpaApplicationService,
            $this->renderer,
            $this->urlHelper,
        );
    }

    private function createLpa(): Lpa
    {
        $lpa = new Lpa();
        $lpa->id = 91333263035;
        $lpa->version = 5;
        $lpa->document = new Document();
        $lpa->document->primaryAttorneys = [];
        $lpa->document->replacementAttorneys = [];

        $np = new NotifiedPerson();
        $np->id = 1;
        $np->name = new Name(['title' => 'Mr', 'first' => 'John', 'last' => 'Notify']);
        $np->address = new Address(['address1' => '1 Road', 'postcode' => 'AB1 2CD']);
        $lpa->document->peopleToNotify = [$np];

        return $lpa;
    }

    private function createRequest(string $method, Lpa $lpa, ?string $idx = '0', array $headers = [], array $postData = []): ServerRequest
    {
        $routeParams = ['lpa-id' => $lpa->id];
        if ($idx !== null) {
            $routeParams['idx'] = $idx;
        }
        $route = new Route('/lpa/:lpa-id/people-to-notify/confirm-delete/:idx', new StubMiddleware(), null, 'lpa/people-to-notify/confirm-delete');
        $routeResult = RouteResult::fromRoute($route, $routeParams);

        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RouteResult::class, $routeResult);

        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        if ($method === 'POST') {
            $request = $request->withParsedBody($postData);
        }

        return $request;
    }

    public function testRendersConfirmDeletePage(): void
    {
        $this->buildFixtures(['renderer']);
        $lpa = $this->createLpa();

        $this->urlHelper->method('generate')->willReturn('/some-url');
        $this->renderer->expects($this->once())->method('render')->willReturn('<html>confirm</html>');

        $response = $this->handler->handle($this->createRequest('GET', $lpa));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());
    }

    public function testReturns404ForInvalidIndex(): void
    {
        $lpa = $this->createLpa();

        $response = $this->handler->handle($this->createRequest('GET', $lpa, '99'));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(404, $response->getStatusCode());
    }

    public function testReturns404ForNullIndex(): void
    {
        $lpa = $this->createLpa();

        $response = $this->handler->handle($this->createRequest('GET', $lpa, null));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(404, $response->getStatusCode());
    }

    public function testPopupRequestSetsIsPopup(): void
    {
        $this->buildFixtures(['renderer']);
        $lpa = $this->createLpa();

        $this->urlHelper->method('generate')->willReturn('/some-url');
        $this->renderer->expects($this->once())
            ->method('render')
            ->with(
                $this->anything(),
                $this->callback(function (array $params): bool {
                    $this->assertArrayHasKey('isPopup', $params);
                    $this->assertNotNull($params['isPopup']);
                    $this->assertTrue($params['isPopup']);
                    return true;
                })
            )
            ->willReturn('<html>confirm</html>');

        $response = $this->handler->handle(
            $this->createRequest('GET', $lpa, '0', ['X-Requested-With' => 'XMLHttpRequest'])
        );

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostDeletesPersonAndRedirects(): void
    {
        $this->buildFixtures(['lpaApplicationService']);
        $lpa = $this->createLpa();

        $this->lpaApplicationService->expects($this->once())
            ->method('deleteNotifiedPerson')
            ->with($lpa, 1, 5)
            ->willReturn(true);

        $this->urlHelper->method('generate')->willReturn('/lpa/91333263035/people-to-notify');

        $response = $this->handler->handle($this->createRequest('POST', $lpa, postData: ['version' => '5']));

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testPostDeleteThrowsOnApiFailure(): void
    {
        $lpa = $this->createLpa();

        $this->lpaApplicationService->method('deleteNotifiedPerson')->willReturn(false);

        $this->expectException(\RuntimeException::class);

        $this->handler->handle($this->createRequest('POST', $lpa, postData: ['version' => '5']));
    }
}
