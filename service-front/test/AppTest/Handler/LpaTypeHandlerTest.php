<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Handler\LpaTypeHandler;
use App\Middleware\CsrfValidationMiddleware;
use App\Service\Lpa\Application as LpaApplicationService;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\FormElementManager;
use Laminas\Form\FormInterface;
use MakeShared\DataModel\Lpa\Document\Document;
use MakeShared\DataModel\Lpa\Lpa;
use App\View\Twig\FlashMessenger;
use Mezzio\Flash\FlashMessageMiddleware;
use Mezzio\Flash\FlashMessagesInterface;
use Mezzio\Session\SessionInterface;
use Mezzio\Session\SessionMiddleware;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class LpaTypeHandlerTest extends TestCase
{
    private TemplateRendererInterface&Stub $renderer;
    private FormElementManager&Stub $formElementManager;
    private LpaApplicationService&Stub $lpaApplicationService;
    private FormInterface&Stub $form;
    private SessionInterface&Stub $session;
    private FlashMessagesInterface&Stub $flash;
    private LpaTypeHandler $handler;

    protected function setUp(): void
    {
        $this->renderer = $this->createStub(TemplateRendererInterface::class);
        $this->formElementManager = $this->createStub(FormElementManager::class);
        $this->lpaApplicationService = $this->createStub(LpaApplicationService::class);
        $this->session = $this->createStub(SessionInterface::class);
        $this->form = $this->createStub(FormInterface::class);
        $this->flash = $this->createStub(FlashMessagesInterface::class);

        $this->formElementManager
            ->method('get')
            ->willReturnMap([['App\Form\Lpa\TypeForm', null, $this->form]]);

        $this->handler = $this->createHandler();
    }

    private function createHandler(
        ?TemplateRendererInterface $renderer = null,
        ?LpaApplicationService $lpaApplicationService = null,
        ?\Mezzio\Helper\UrlHelper $urlHelper = null,
    ): LpaTypeHandler {
        return new LpaTypeHandler(
            $renderer ?? $this->renderer,
            $this->formElementManager,
            $lpaApplicationService ?? $this->lpaApplicationService,
            $urlHelper ?? $this->createStub(\Mezzio\Helper\UrlHelper::class),
        );
    }

    private function createRequest(
        string $method = 'GET',
        array $body = [],
        ?FlashMessagesInterface $flash = null,
    ): ServerRequest {
        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $this->session)
            ->withAttribute(FlashMessageMiddleware::FLASH_ATTRIBUTE, $flash ?? $this->flash)
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token')
            ->withAttribute('secondsUntilSessionExpires', 3600);

        if ($method === 'POST') {
            $request = $request->withParsedBody($body);
        }

        return $request;
    }

    public function testGetRequestRendersForm(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/lpa/type/index.twig',
                $this->callback(
                    function ($p): bool {
                        $this->assertSame($this->form, $p['form']);
                        $this->assertTrue($p['isChangeAllowed']);
                        $this->assertSame('lpa-type-no-id', $p['currentRouteName']);
                        return true;
                    }
                )
            )
            ->willReturn('<html lang="en">type form</html>');

        $response = $this->createHandler($renderer)->handle($this->createRequest('GET'));

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertSame(200, $response->getStatusCode());
    }

    public function testPostInvalidFormRendersForm(): void
    {
        $this->form->method('isValid')->willReturn(false);

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer
            ->expects($this->once())
            ->method('render')
            ->with('application/authenticated/lpa/type/index.twig', $this->anything())
            ->willReturn('<html lang="en">form with errors</html>');

        $response = $this->createHandler($renderer)->handle($this->createRequest('POST', ['type' => '']));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostValidFormCreateApplicationFailureFlashesErrorAndRedirects(): void
    {
        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn(['type' => Document::LPA_TYPE_HW]);

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService
            ->expects($this->once())
            ->method('createApplication')
            ->willReturn(false);

        $flash = $this->createMock(FlashMessagesInterface::class);
        $flash
            ->expects($this->once())
            ->method('flash')
            ->with(FlashMessenger::ERROR, ['Error creating a new LPA. Please try again.']);

        $response = $this->createHandler(null, $lpaApplicationService)
            ->handle($this->createRequest('POST', ['type' => Document::LPA_TYPE_HW], $flash));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(302, $response->getStatusCode());
        $this->assertStringContainsString('/user/dashboard', $response->getHeaderLine('Location'));
    }

    public function testPostValidFormSetTypeFailureThrowsException(): void
    {
        $lpa = new Lpa(['id' => 123, 'document' => ['type' => Document::LPA_TYPE_HW], 'version' => 1]);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn(['type' => Document::LPA_TYPE_HW]);

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService->expects($this->once())->method('createApplication')->willReturn($lpa);
        $lpaApplicationService->expects($this->once())->method('setType')->willReturn(false);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('API client failed to set LPA type for id: ' . $lpa->id);

        $this->createHandler(null, $lpaApplicationService)
            ->handle($this->createRequest('POST', ['type' => Document::LPA_TYPE_HW]));
    }

    public function testPostValidFormSuccessfullyCreatesLpaAndRedirects(): void
    {
        $lpa = new Lpa(['id' => 123, 'document' => ['type' => Document::LPA_TYPE_PF], 'version' => 1]);

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn(['type' => Document::LPA_TYPE_PF]);

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService->expects($this->once())->method('createApplication')->willReturn($lpa);
        $lpaApplicationService
            ->expects($this->once())
            ->method('setType')
            ->with($lpa, Document::LPA_TYPE_PF)
            ->willReturn(true);

        $urlHelper = $this->createStub(\Mezzio\Helper\UrlHelper::class);
        $urlHelper->method('generate')->willReturn('/lpa/123/donor');

        $handler = $this->createHandler(null, $lpaApplicationService, $urlHelper);

        $response = $handler->handle($this->createRequest('POST', ['type' => Document::LPA_TYPE_PF]));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('/lpa/123/donor', $response->getHeaderLine('Location'));
    }
}
