<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa\PrimaryAttorney;

use App\Handler\Lpa\PrimaryAttorney\PrimaryAttorneyConfirmDeleteHandler;
use App\Middleware\RequestAttribute;
use App\Middleware\StubMiddleware;
use App\Model\FormFlowChecker;
use App\Service\Lpa\Applicant as ApplicantService;
use App\Service\Lpa\Application as LpaApplicationService;
use App\Service\Lpa\ReplacementAttorneyCleanup;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use MakeShared\DataModel\Common\Address;
use MakeShared\DataModel\Common\Name;
use MakeShared\DataModel\Lpa\Document\Attorneys\Human;
use MakeShared\DataModel\Lpa\Document\Attorneys\TrustCorporation;
use MakeShared\DataModel\Lpa\Document\Decisions\PrimaryAttorneyDecisions;
use MakeShared\DataModel\Lpa\Document\Document;
use MakeShared\DataModel\Lpa\Lpa;
use Mezzio\Helper\UrlHelper;
use Mezzio\Router\Route;
use Mezzio\Router\RouteResult;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PrimaryAttorneyConfirmDeleteHandlerTest extends TestCase
{
    private Stub&LpaApplicationService $lpaApplicationService;
    private Stub&ApplicantService $applicantService;
    private Stub&ReplacementAttorneyCleanup $replacementAttorneyCleanup;
    private Stub&TemplateRendererInterface $renderer;
    private Stub&UrlHelper $urlHelper;
    private PrimaryAttorneyConfirmDeleteHandler $handler;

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
        $this->applicantService = in_array('applicantService', $mocks, true)
            ? $this->createMock(ApplicantService::class)
            : $this->createStub(ApplicantService::class);
        $this->replacementAttorneyCleanup = in_array('replacementAttorneyCleanup', $mocks, true)
            ? $this->createMock(ReplacementAttorneyCleanup::class)
            : $this->createStub(ReplacementAttorneyCleanup::class);
        $this->renderer = in_array('renderer', $mocks, true)
            ? $this->createMock(TemplateRendererInterface::class)
            : $this->createStub(TemplateRendererInterface::class);
        $this->urlHelper = in_array('urlHelper', $mocks, true)
            ? $this->createMock(UrlHelper::class)
            : $this->createStub(UrlHelper::class);

        $this->urlHelper->method('generate')->willReturnCallback(
            fn(string $route, array $params = [], array $options = []): string =>
                '/lpa/' . ($params['lpa-id'] ?? '') . '/' . $route
        );

        $this->handler = new PrimaryAttorneyConfirmDeleteHandler(
            $this->lpaApplicationService,
            $this->applicantService,
            $this->replacementAttorneyCleanup,
            $this->renderer,
            $this->urlHelper,
        );
    }

    private function createLpaWithAttorney(int $attorneyCount = 1): Lpa
    {
        $attorney = new Human();
        $attorney->id = 208925;
        $attorney->name = new Name(['title' => 'Mr', 'first' => 'Test', 'last' => 'Attorney']);
        $attorney->address = new Address(['address1' => '1 Street', 'postcode' => 'AB1 2CD']);

        $lpa = new Lpa();
        $lpa->id = 91333263035;
        $lpa->version = 4;
        $lpa->document = new Document();

        for ($i = 0; $i < $attorneyCount; $i++) {
            $a = clone $attorney;
            $a->id += $i;
            $lpa->document->primaryAttorneys[$i] = $a;
        }

        return $lpa;
    }

    private function createLpaWithTrustCorporation(): Lpa
    {
        $trust = new TrustCorporation();
        $trust->name = 'Test Trust Corp';
        $trust->number = '12345678';
        $trust->address = new Address(['address1' => '1 Street', 'postcode' => 'AB1 2CD']);

        $lpa = new Lpa();
        $lpa->id = 91333263035;
        $lpa->version = 4;
        $lpa->document = new Document();
        $lpa->document->primaryAttorneys = [0 => $trust];

        return $lpa;
    }

    private function createRequest(
        string $method,
        Lpa $lpa,
        int|string|null $idx = 0,
        array $postData = [],
    ): ServerRequest {
        $route = new Route('/lpa/:lpa-id/primary-attorney/confirm-delete/:idx', new StubMiddleware(), null, 'lpa/primary-attorney/confirm-delete');
        $routeResult = RouteResult::fromRoute($route, ['lpa-id' => $lpa->id, 'idx' => $idx]);

        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $this->createStub(FormFlowChecker::class))
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/primary-attorney/confirm-delete')
            ->withAttribute(RouteResult::class, $routeResult);

        if ($method === 'POST') {
            $request = $request->withParsedBody($postData);
        }

        return $request;
    }

    public function testRendersConfirmDeletePageForHumanAttorney(): void
    {
        $this->buildFixtures(['renderer']);
        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/lpa/primary-attorney/confirm-delete.twig',
                $this->callback(function (array $params): bool {
                    $this->assertEquals('/lpa/91333263035/lpa/primary-attorney/confirm-delete', $params['actionUrl']);
                    $this->assertEquals(new Name(['title' => 'Mr', 'first' => 'Test', 'last' => 'Attorney']), $params['attorneyName']);
                    $this->assertEquals('/lpa/91333263035/lpa/primary-attorney', $params['cancelUrl']);
                    $this->assertFalse($params['isTrust']);
                    return true;
                })
            )
            ->willReturn('rendered-html');

        $response = $this->handler->handle($this->createRequest('GET', $this->createLpaWithAttorney()));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());
    }

    public function testRendersConfirmDeletePageForTrust(): void
    {
        $this->buildFixtures(['renderer']);

        $this->urlHelper->method('generate')->willReturn('/some-url');

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                $this->anything(),
                $this->callback(function (array $params): bool {
                    $this->assertTrue($params['isTrust']);
                    return true;
                })
            )
            ->willReturn('rendered-html');

        $response = $this->handler->handle($this->createRequest('GET', $this->createLpaWithTrustCorporation()));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testInvalidIdxReturns404(): void
    {
        $response = $this->handler->handle($this->createRequest('GET', $this->createLpaWithAttorney(), 999));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(404, $response->getStatusCode());
    }

    public function testPostSuccessfullyRedirects(): void
    {
        $this->buildFixtures(['lpaApplicationService', 'applicantService', 'replacementAttorneyCleanup']);
        $lpa = $this->createLpaWithAttorney();

        $this->applicantService
            ->expects($this->once())
            ->method('removeAttorney')
            ->with($lpa, 208925, 5)
            ->willReturn(6);

        $this->lpaApplicationService
            ->expects($this->once())
            ->method('deletePrimaryAttorney')
            ->with($lpa, 208925, 6)
            ->willReturn(true);

        $this->replacementAttorneyCleanup
            ->expects($this->once())
            ->method('cleanUp')
            ->with($lpa, 7);

        $response = $this->handler->handle($this->createRequest('POST', $lpa, postData: ['version' => '5']));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertEquals(['/lpa/91333263035/lpa/primary-attorney'], $response->getHeader('Location'));
    }

    public function testDeleteThrowsExceptionWhenApiFails(): void
    {
        $this->lpaApplicationService
            ->method('deletePrimaryAttorney')
            ->willReturn(false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('API client failed to delete a primary attorney');

        $this->handler->handle($this->createRequest('POST', $this->createLpaWithAttorney(), postData: ['version' => '5']));
    }


    public function testDeleteResetsHowDecisionsWhenOnlyTwoAttorneys(): void
    {
        $this->buildFixtures(['applicantService', 'lpaApplicationService']);
        $lpa = $this->createLpaWithAttorney(2);
        $decisions = new PrimaryAttorneyDecisions();
        $decisions->how = PrimaryAttorneyDecisions::LPA_DECISION_HOW_JOINTLY_AND_SEVERALLY;
        $decisions->howDetails = 'some details';
        $lpa->document->primaryAttorneyDecisions = $decisions;

        $this->lpaApplicationService
            ->expects($this->once())
            ->method('setPrimaryAttorneyDecisions')
            ->with($lpa, $decisions, 5);

        $this->applicantService
            ->expects($this->once())
            ->method('removeAttorney')
            ->with($lpa, 208925, 6)
            ->willReturn(7);

        $this->lpaApplicationService
            ->expects($this->atLeastOnce())
            ->method('deletePrimaryAttorney')
            ->with($lpa, 208925, 7)
            ->willReturn(true);

        $this->handler->handle($this->createRequest('POST', $lpa, 0, postData: ['version' => '5']));
    }

    public function testDeleteDoesNotResetHowDecisionsWhenMoreThanTwoAttorneys(): void
    {
        $this->buildFixtures(['lpaApplicationService']);
        $lpa = $this->createLpaWithAttorney(3);
        $decisions = new PrimaryAttorneyDecisions();
        $decisions->how = PrimaryAttorneyDecisions::LPA_DECISION_HOW_JOINTLY;
        $lpa->document->primaryAttorneyDecisions = $decisions;

        $this->lpaApplicationService
            ->expects($this->never())
            ->method('setPrimaryAttorneyDecisions');

        $this->lpaApplicationService
            ->method('deletePrimaryAttorney')
            ->willReturn(true);

        $this->handler->handle($this->createRequest('POST', $lpa, 0, postData: ['version' => '5']));
    }
}
