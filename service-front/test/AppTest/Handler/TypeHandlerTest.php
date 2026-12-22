<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Handler\TypeHandler;
use App\Middleware\CsrfValidationMiddleware;
use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use App\Form\Lpa\TypeForm;
use App\Service\Lpa\Application as LpaApplicationService;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\FormElementManager;
use MakeShared\DataModel\Lpa\Document\Document;
use MakeShared\DataModel\Lpa\Document\Donor;
use MakeShared\DataModel\Lpa\Lpa;
use MakeSharedTest\DataModel\FixturesData;
use Mezzio\Helper\UrlHelper;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class TypeHandlerTest extends TestCase
{
    private TemplateRendererInterface&MockObject $renderer;
    private LpaApplicationService&MockObject $lpaApplicationService;
    private UrlHelper&MockObject $urlHelper;
    private TypeForm&MockObject $form;
    private FormFlowChecker&MockObject $flowChecker;
    private Lpa $lpa;
    private TypeHandler $handler;

    protected function setUp(): void
    {
        $this->renderer = $this->createMock(TemplateRendererInterface::class);
        $formElementManager = $this->createMock(FormElementManager::class);
        $this->lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $this->urlHelper = $this->createMock(UrlHelper::class);
        $this->form = $this->createMock(TypeForm::class);
        $this->flowChecker = $this->createMock(FormFlowChecker::class);

        $formElementManager
            ->method('get')
            ->with('App\Form\Lpa\TypeForm')
            ->willReturn($this->form);

        $this->handler = new TypeHandler(
            $this->renderer,
            $formElementManager,
            $this->lpaApplicationService,
            $this->urlHelper,
        );

        $this->lpa = FixturesData::getHwLpa();
    }

    private function createRequest(string $method = 'GET', array $body = []): ServerRequest
    {
        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(RequestAttribute::LPA, $this->lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $this->flowChecker)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/form-type')
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-csrf-token')
            ->withAttribute('secondsUntilSessionExpires', 3600);

        if ($method === 'POST') {
            $request = $request->withParsedBody($body);
        }

        return $request;
    }

    public function testGetRequestRendersFormWithDocumentDataBound(): void
    {
        $this->flowChecker->method('nextRoute')->with('lpa/form-type')->willReturn('lpa/donor');
        $this->flowChecker->method('getRouteOptions')->willReturn([]);
        $this->form->expects($this->once())->method('bind')->with($this->anything());

        $lpaId = $this->lpa->id;
        $this->urlHelper
            ->method('generate')
            ->willReturnCallback(function (string $route) use ($lpaId): string {
                return $route === 'lpa/donor'
                    ? '/lpa/' . $lpaId . '/donor'
                    : '/user/dashboard/create?lpa-id=' . $lpaId;
            });

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/lpa/type/index.twig',
                $this->callback(
                    function ($p): bool {
                        $this->assertSame($this->form, $p['form']);
                        $this->assertArrayHasKey('nextUrl', $p);
                        $this->assertNotNull($p['nextUrl']);
                        $this->assertArrayHasKey('cloneUrl', $p);
                        $this->assertNotNull($p['cloneUrl']);
                        return true;
                    }
                )
            )
            ->willReturn('<html lang="en">type form</html>');

        $response = $this->handler->handle($this->createRequest('GET'));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());
    }

    public function testGetRequestWithDonorDisallowsChange(): void
    {
        $lpaWithDonor = FixturesData::getHwLpa();
        $this->assertInstanceOf(Donor::class, $lpaWithDonor->document->donor);

        $this->flowChecker->method('nextRoute')->willReturn('lpa/donor');
        $this->flowChecker->method('getRouteOptions')->willReturn([]);
        $this->urlHelper->method('generate')->willReturn('/lpa/' . $lpaWithDonor->id . '/donor');
        $this->form->method('bind')->with($this->anything());

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/lpa/type/index.twig',
                $this->callback(function ($p): bool {
                    $this->assertFalse($p['isChangeAllowed']);
                    return true;
                })
            )
            ->willReturn('<html lang="en">form</html>');

        $request = (new ServerRequest())
            ->withMethod('GET')
            ->withAttribute(RequestAttribute::LPA, $lpaWithDonor)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $this->flowChecker)
            ->withAttribute(RequestAttribute::CURRENT_ROUTE_NAME, 'lpa/form-type')
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-csrf-token')
            ->withAttribute('secondsUntilSessionExpires', 3600);

        $response = $this->handler->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testGetRequestWithNoDocumentAllowsChange(): void
    {
        $this->lpa->document = new Document();

        $this->flowChecker->method('nextRoute')->willReturn('lpa/donor');
        $this->flowChecker->method('getRouteOptions')->willReturn([]);
        $this->urlHelper->method('generate')->willReturn('/lpa/123/donor');
        $this->form->method('bind')->with($this->anything());

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/lpa/type/index.twig',
                $this->callback(function ($p): bool {
                    $this->assertTrue($p['isChangeAllowed']);
                    return true;
                })
            )
            ->willReturn('<html lang="en">form</html>');

        $response = $this->handler->handle($this->createRequest('GET'));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostInvalidFormRendersForm(): void
    {
        $this->form->method('isValid')->willReturn(false);
        $this->flowChecker->method('nextRoute')->willReturn('lpa/donor');
        $this->flowChecker->method('getRouteOptions')->willReturn([]);
        $this->urlHelper->method('generate')->willReturn('/lpa/' . $this->lpa->id . '/donor');

        $this->renderer
            ->expects($this->once())
            ->method('render')
            ->with('application/authenticated/lpa/type/index.twig', $this->anything())
            ->willReturn('<html lang="en">form with errors</html>');

        $response = $this->handler->handle($this->createRequest('POST', ['type' => '']));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostValidFormWithSameTypeRedirectsWithoutCallingSetType(): void
    {
        $existingType = $this->lpa->document->type;

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn(['type' => $existingType]);
        $this->lpaApplicationService->expects($this->never())->method('setType');
        $this->flowChecker->method('nextRoute')->with('lpa/form-type')->willReturn('lpa/donor');
        $this->flowChecker->method('getRouteOptions')->willReturn([]);

        $this->urlHelper
            ->expects($this->once())
            ->method('generate')
            ->with('lpa/donor', ['lpa-id' => $this->lpa->id], [])
            ->willReturn('/lpa/' . $this->lpa->id . '/donor');

        $response = $this->handler->handle($this->createRequest('POST', [
            'type' => $existingType,
            'version' => '7',
        ]));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(302, $response->getStatusCode());
        $this->assertStringContainsString('/donor', $response->getHeaderLine('Location'));
    }

    public function testPostValidFormWithDifferentTypeCallsSetTypeAndRedirects(): void
    {
        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn(['type' => Document::LPA_TYPE_PF]);
        $this->lpa->document->type = Document::LPA_TYPE_HW;

        $this->lpaApplicationService
            ->expects($this->once())
            ->method('setType')
            ->with($this->lpa, Document::LPA_TYPE_PF)
            ->willReturn(true);

        $this->flowChecker->method('nextRoute')->willReturn('lpa/donor');
        $this->flowChecker->method('getRouteOptions')->willReturn([]);

        $this->urlHelper
            ->expects($this->once())
            ->method('generate')
            ->willReturn('/lpa/' . $this->lpa->id . '/donor');

        $response = $this->handler->handle($this->createRequest('POST', [
            'type' => Document::LPA_TYPE_PF,
            'version' => '6',
        ]));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(302, $response->getStatusCode());
    }

    public function testPostValidFormSetTypeFailureThrowsException(): void
    {
        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn(['type' => Document::LPA_TYPE_PF]);
        $this->lpa->document->type = Document::LPA_TYPE_HW;
        $this->lpaApplicationService->method('setType')->willReturn(false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('API client failed to set LPA type for id: ' . $this->lpa->id);

        $this->handler->handle($this->createRequest('POST', [
            'type' => Document::LPA_TYPE_PF,
            'version' => '5',
        ]));
    }
}
