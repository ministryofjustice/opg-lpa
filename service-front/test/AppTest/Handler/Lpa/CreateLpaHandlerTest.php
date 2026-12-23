<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa;

use App\Handler\Lpa\CreateLpaHandler;
use App\Service\Lpa\Application as LpaApplicationService;
use App\View\Twig\FlashMessenger;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use MakeShared\DataModel\Lpa\Lpa;
use Mezzio\Flash\FlashMessageMiddleware;
use Mezzio\Flash\FlashMessagesInterface;
use Mezzio\Session\SessionInterface;
use Mezzio\Session\SessionMiddleware;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class CreateLpaHandlerTest extends TestCase
{
    private LpaApplicationService&Stub $lpaApplicationService;
    private SessionInterface&Stub $session;
    private FlashMessagesInterface&Stub $flash;
    private CreateLpaHandler $handler;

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
        $this->session = in_array('session', $mocks, true)
            ? $this->createMock(SessionInterface::class)
            : $this->createStub(SessionInterface::class);
        $this->flash = in_array('flash', $mocks, true)
            ? $this->createMock(FlashMessagesInterface::class)
            : $this->createStub(FlashMessagesInterface::class);

        $this->handler = new CreateLpaHandler($this->lpaApplicationService);
    }

    private function createRequest(?string $seedId = null): ServerRequest
    {
        $request = (new ServerRequest())
            ->withMethod('GET')
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $this->session)
            ->withAttribute(FlashMessageMiddleware::FLASH_ATTRIBUTE, $this->flash);

        if ($seedId !== null) {
            $request = $request->withAttribute('lpa-id', $seedId);
        }

        return $request;
    }

    public function testRedirectsToTypeWhenNoSeedId(): void
    {
        $this->buildFixtures(['lpaApplicationService']);
        $this->lpaApplicationService->expects($this->never())->method('createApplication');

        $response = $this->handler->handle($this->createRequest());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/lpa/type', $response->getHeaderLine('Location'));
    }

    public function testCreatesLpaFromSeedClearsCloneDataAndRedirects(): void
    {
        $this->buildFixtures(['lpaApplicationService', 'session', 'flash']);
        $lpa = new Lpa(['id' => 123, 'version' => 1]);

        $this->lpaApplicationService
            ->expects($this->once())
            ->method('createApplication')
            ->willReturn($lpa);

        $this->lpaApplicationService
            ->expects($this->once())
            ->method('setSeed')
            ->with($lpa, 'seed-1')
            ->willReturn(true);

        $this->session->expects($this->once())->method('get')->with('clone_data')->willReturn([
            'seed-1' => ['name' => 'Original'],
            'other-seed' => ['name' => 'Other'],
        ]);
        $this->session->expects($this->once())->method('set')->with('clone_data', [
            'other-seed' => ['name' => 'Other'],
        ]);
        $this->flash->expects($this->never())->method('flash');

        $response = $this->handler->handle($this->createRequest('seed-1'));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/lpa/123/type', $response->getHeaderLine('Location'));
    }

    public function testFlashesErrorAndRedirectsToDashboardWhenCreateFails(): void
    {
        $this->buildFixtures(['lpaApplicationService', 'session', 'flash']);
        $this->lpaApplicationService
            ->expects($this->once())
            ->method('createApplication')
            ->willReturn(false);

        $this->lpaApplicationService->expects($this->never())->method('setSeed');
        $this->session->expects($this->never())->method('get');

        $this->flash
            ->expects($this->once())
            ->method('flash')
            ->with(FlashMessenger::ERROR, ['Error creating a new LPA. Please try again.']);

        $response = $this->handler->handle($this->createRequest('seed-1'));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/user/dashboard', $response->getHeaderLine('Location'));
    }

    public function testFlashesWarningWhenSetSeedFailsButStillRedirects(): void
    {
        $this->buildFixtures(['lpaApplicationService', 'session', 'flash']);
        $lpa = new Lpa(['id' => 456, 'version' => 1]);

        $this->lpaApplicationService->method('createApplication')->willReturn($lpa);
        $this->lpaApplicationService
            ->expects($this->once())
            ->method('setSeed')
            ->with($lpa, 'seed-1')
            ->willReturn(false);

        $this->session->expects($this->once())->method('get')->with('clone_data')->willReturn([
            'seed-1' => ['name' => 'Original'],
        ]);
        $this->session->expects($this->once())->method('set')->with('clone_data', []);

        $this->flash
            ->expects($this->once())
            ->method('flash')
            ->with(FlashMessenger::WARNING, ['LPA created but could not set seed']);

        $response = $this->handler->handle($this->createRequest('seed-1'));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/lpa/456/type', $response->getHeaderLine('Location'));
    }
}
