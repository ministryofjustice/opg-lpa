<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa;

use App\Handler\Lpa\DeleteLpaHandler;
use App\Service\Lpa\Application as LpaApplicationService;
use App\View\Twig\FlashMessenger;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Mezzio\Flash\FlashMessageMiddleware;
use Mezzio\Flash\FlashMessagesInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class DeleteLpaHandlerTest extends TestCase
{
    private LpaApplicationService&Stub $lpaApplicationService;
    private FlashMessagesInterface&Stub $flash;
    private DeleteLpaHandler $handler;

    protected function setUp(): void
    {
        $this->lpaApplicationService = $this->createStub(LpaApplicationService::class);
        $this->flash                 = $this->createStub(FlashMessagesInterface::class);

        $this->handler = $this->buildHandler();
    }

    private function buildHandler(): DeleteLpaHandler
    {
        return new DeleteLpaHandler($this->lpaApplicationService);
    }

    private function createRequest(?string $page = null): ServerRequest
    {
        $request = (new ServerRequest())
            ->withMethod('GET')
            ->withAttribute('lpa-id', '123')
            ->withAttribute(FlashMessageMiddleware::FLASH_ATTRIBUTE, $this->flash);

        if ($page !== null) {
            $request = $request->withQueryParams(['page' => $page]);
        }

        return $request;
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

    public function testRedirectsToDashboardWhenDeleteSucceedsWithoutPage(): void
    {
        $lpaApplicationService = $this->mockProperty('lpaApplicationService', LpaApplicationService::class);
        $flash                 = $this->mockProperty('flash', FlashMessagesInterface::class);
        $lpaApplicationService
            ->expects($this->once())
            ->method('deleteApplication')
            ->with('123')
            ->willReturn(true);

        $flash->expects($this->never())->method('flash');

        $response = $this->handler->handle($this->createRequest());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/user/dashboard', $response->getHeaderLine('Location'));
    }

    public function testRedirectsToDashboardPageWhenDeleteSucceedsWithPage(): void
    {
        $flash = $this->mockProperty('flash', FlashMessagesInterface::class);
        $this->lpaApplicationService->method('deleteApplication')->willReturn(true);
        $flash->expects($this->never())->method('flash');

        $response = $this->handler->handle($this->createRequest('2'));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/user/dashboard/page/2', $response->getHeaderLine('Location'));
    }

    public function testFlashesErrorAndRedirectsToDashboardWhenDeleteFails(): void
    {
        $lpaApplicationService = $this->mockProperty('lpaApplicationService', LpaApplicationService::class);
        $flash                 = $this->mockProperty('flash', FlashMessagesInterface::class);
        $lpaApplicationService
            ->expects($this->once())
            ->method('deleteApplication')
            ->with('123')
            ->willReturn(false);

        $flash
            ->expects($this->once())
            ->method('flash')
            ->with(FlashMessenger::ERROR, ['LPA could not be deleted']);

        $response = $this->handler->handle($this->createRequest());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/user/dashboard', $response->getHeaderLine('Location'));
    }
}
