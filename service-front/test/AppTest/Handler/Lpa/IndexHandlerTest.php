<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa;

use App\Handler\Lpa\IndexHandler;
use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use App\Service\Lpa\Metadata;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use MakeShared\DataModel\Lpa\Lpa;
use MakeSharedTest\DataModel\FixturesData;
use Mezzio\Helper\UrlHelper;
use Mezzio\Session\SessionInterface;
use Mezzio\Session\SessionMiddleware;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class IndexHandlerTest extends TestCase
{
    private Metadata&Stub $metadata;
    private UrlHelper&Stub $urlHelper;
    private IndexHandler $handler;

    protected function setUp(): void
    {
        $this->metadata = $this->createStub(Metadata::class);
        $urlHelper = $this->createStub(UrlHelper::class);

        $urlHelper->method('generate')->willReturnCallback(
            fn(string $route, array $params = [], array $options = []): string => '/lpa/' . ($params['lpa-id'] ?? '') . '/' . $route
        );

        $this->urlHelper = $urlHelper;
        $this->handler = $this->createHandler($this->metadata);
    }

    private function createHandler(Metadata $metadata): IndexHandler
    {
        return new IndexHandler($metadata, $this->urlHelper);
    }

    private function createRequest(
        ?Lpa $lpa = null,
        string $destinationRoute = 'lpa/donor',
        ?SessionInterface $session = null
    ): ServerRequest {
        $lpa = $lpa ?? FixturesData::getPfLpa();

        $flowChecker = $this->createStub(FormFlowChecker::class);
        $flowChecker->method('backToForm')->willReturn($destinationRoute);
        $flowChecker->method('getRouteOptions')->willReturn([]);

        $request = (new ServerRequest())
            ->withMethod('GET')
            ->withAttribute(RequestAttribute::LPA, $lpa)
            ->withAttribute(RequestAttribute::FLOW_CHECKER, $flowChecker);

        if ($session !== null) {
            $request = $request->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $session);
        }

        return $request;
    }

    public function testHandleIncrementsAnalyticsReturnCountAndRedirects(): void
    {
        $metadata = $this->createMock(Metadata::class);
        $handler = $this->createHandler($metadata);
        $lpa = FixturesData::getPfLpa();
        $lpa->setMetadata([]);

        $metadata->expects($this->once())
            ->method('setAnalyticsReturnCount')
            ->with($lpa, 1);

        $response = $handler->handle($this->createRequest($lpa));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('lpa/donor', $response->getHeaderLine('Location'));
    }

    public function testHandleIncrementsExistingAnalyticsReturnCount(): void
    {
        $metadata = $this->createMock(Metadata::class);
        $handler = $this->createHandler($metadata);
        $lpa = FixturesData::getPfLpa();
        $lpa->setMetadata(['analyticsReturnCount' => 5]);

        $metadata->expects($this->once())
            ->method('setAnalyticsReturnCount')
            ->with($lpa, 6);

        $response = $handler->handle($this->createRequest($lpa));

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testHandleResetsSessionCloneDataWhenSeedIdPresent(): void
    {
        $lpa = FixturesData::getPfLpa();
        $lpa->setSeed(12345);
        $lpa->setMetadata([]);

        $session = $this->createMock(SessionInterface::class);
        $session->expects($this->atLeastOnce())->method('get')
            ->with('clone_data')
            ->willReturn(['12345' => ['some' => 'data'], '99999' => ['other' => 'data']]);

        $session->expects($this->once())
            ->method('set')
            ->with('clone_data', ['99999' => ['other' => 'data']]);

        $this->handler->handle($this->createRequest($lpa, 'lpa/donor', $session));
    }

    public function testHandleDoesNotResetSessionDataWhenNoSeedId(): void
    {
        $lpa = FixturesData::getPfLpa();
        $lpa->setMetadata([]);

        $session = $this->createMock(SessionInterface::class);
        $session->expects($this->never())->method('get');
        $session->expects($this->never())->method('set');

        $response = $this->handler->handle($this->createRequest($lpa, 'lpa/donor', $session));

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public function testHandleRedirectsToDestinationFromFlowChecker(): void
    {
        $lpa = FixturesData::getPfLpa();
        $lpa->setMetadata([]);

        $response = $this->handler->handle($this->createRequest($lpa, 'lpa/certificate-provider'));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertStringContainsString('certificate-provider', $response->getHeaderLine('Location'));
    }
}
