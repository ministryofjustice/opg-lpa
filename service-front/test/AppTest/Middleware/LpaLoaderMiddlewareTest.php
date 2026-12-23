<?php

declare(strict_types=1);

namespace AppTest\Middleware;

use App\Middleware\LpaLoaderMiddleware;
use App\Middleware\RequestAttribute;
use App\Model\FormFlowChecker;
use App\Model\Service\Authentication\Identity\User;
use App\Service\ApiClient\Exception\ApiException;
use App\Service\Lpa\Application as LpaApplicationService;
use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use MakeShared\DataModel\Lpa\Document\Document;
use MakeShared\DataModel\Lpa\Lpa;
use Mezzio\Helper\UrlHelper;
use Mezzio\Router\Route;
use Mezzio\Router\RouteResult;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

final class LpaLoaderMiddlewareTest extends TestCase
{
    private LpaApplicationService&Stub $lpaApplicationService;
    private UrlHelper&Stub $urlHelper;
    private TemplateRendererInterface&Stub $renderer;
    private LpaLoaderMiddleware $middleware;

    protected function setUp(): void
    {
        $this->lpaApplicationService = $this->createStub(LpaApplicationService::class);
        $this->urlHelper = $this->createStub(UrlHelper::class);
        $this->renderer = $this->createStub(TemplateRendererInterface::class);

        $this->middleware = $this->buildMiddleware();
    }

    private function buildMiddleware(
        ?LpaApplicationService $lpaApplicationService = null,
        ?TemplateRendererInterface $renderer = null
    ): LpaLoaderMiddleware {
        return new LpaLoaderMiddleware(
            $lpaApplicationService ?? $this->lpaApplicationService,
            $this->urlHelper,
            $this->createStub(LoggerInterface::class),
            $renderer ?? $this->renderer,
        );
    }

    private function createLpa(int $id, string $userId): Lpa
    {
        $lpa = new Lpa();
        $lpa->id = $id;
        $lpa->user = $userId;
        $lpa->document = new Document();
        return $lpa;
    }

    private function createUserIdentity(string $userId): User&Stub
    {
        $identity = $this->createStub(User::class);
        $identity->method('id')->willReturn($userId);
        return $identity;
    }

    private function handlerReturning(ResponseInterface $response): RequestHandlerInterface
    {
        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn($response);
        return $handler;
    }

    private function stubMiddleware(): MiddlewareInterface
    {
        return new class implements MiddlewareInterface {
            public function process(
                \Psr\Http\Message\ServerRequestInterface $request,
                RequestHandlerInterface $handler
            ): ResponseInterface {
                return $handler->handle($request);
            }
        };
    }

    private function makeRouteResult(string $routeName, array $params = []): RouteResult
    {
        $route = new Route($routeName !== '' ? $routeName : '/', $this->stubMiddleware(), null, $routeName);
        return RouteResult::fromRoute($route, $params);
    }

    public function testPassesThroughWhenNoRouteResult(): void
    {
        $request = new ServerRequest();
        $expected = new EmptyResponse();

        $result = $this->middleware->process($request, $this->handlerReturning($expected));

        $this->assertSame($expected, $result);
    }

    public function testPassesThroughWhenNoLpaId(): void
    {
        $routeResult = $this->makeRouteResult('lpa/form-type');
        $request = (new ServerRequest())->withAttribute(RouteResult::class, $routeResult);
        $expected = new EmptyResponse();

        $result = $this->middleware->process($request, $this->handlerReturning($expected));

        $this->assertSame($expected, $result);
    }

    public function testPassesThroughWhenNoUserIdentity(): void
    {
        $routeResult = $this->makeRouteResult('lpa/form-type', ['lpa-id' => '123']);
        $request = (new ServerRequest())->withAttribute(RouteResult::class, $routeResult);
        $expected = new EmptyResponse();

        $result = $this->middleware->process($request, $this->handlerReturning($expected));

        $this->assertSame($expected, $result);
    }

    public function testReturns404WhenLpaNotFound(): void
    {
        $routeResult = $this->makeRouteResult('lpa/form-type', ['lpa-id' => '123']);
        $request = (new ServerRequest())
            ->withAttribute(RouteResult::class, $routeResult)
            ->withAttribute(RequestAttribute::IDENTITY, $this->createUserIdentity('user-123'));

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService->expects($this->atLeastOnce())->method('getApplication')->with(123)->willReturn(false);

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->once())
            ->method('render')
            ->with('error/404.twig', $this->anything())
            ->willReturn('<html>Not found</html>');

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->never())->method('handle');

        $result = $this->buildMiddleware($lpaApplicationService, $renderer)->process($request, $handler);

        $this->assertInstanceOf(HtmlResponse::class, $result);
        $this->assertSame(404, $result->getStatusCode());
    }

    public function testReturns404WhenUserDoesNotOwnLpa(): void
    {
        $routeResult = $this->makeRouteResult('lpa/form-type', ['lpa-id' => '123']);
        $request = (new ServerRequest())
            ->withAttribute(RouteResult::class, $routeResult)
            ->withAttribute(RequestAttribute::IDENTITY, $this->createUserIdentity('user-456'));

        $this->lpaApplicationService->method('getApplication')->willReturn($this->createLpa(123, 'user-123'));

        $this->renderer->method('render')->willReturn('<html>Not found</html>');

        $result = $this->middleware->process($request, $this->createStub(RequestHandlerInterface::class));

        $this->assertInstanceOf(HtmlResponse::class, $result);
        $this->assertSame(404, $result->getStatusCode());
    }

    public function testServiceFailuresAreNotReportedAsAMissingLpa(): void
    {
        $routeResult = $this->makeRouteResult('lpa/form-type', ['lpa-id' => '123']);
        $request = (new ServerRequest())
            ->withAttribute(RouteResult::class, $routeResult)
            ->withAttribute(RequestAttribute::IDENTITY, $this->createUserIdentity('user-123'));

        $this->lpaApplicationService->method('getApplication')
            ->willThrowException($this->makeApiException(500));

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer->expects($this->never())->method('render');

        $this->expectException(ApiException::class);

        $this->buildMiddleware(renderer: $renderer)->process($request, $this->createStub(RequestHandlerInterface::class));
    }

    private function makeApiException(int $status): ApiException
    {
        $stream = $this->createStub(StreamInterface::class);
        $stream->method('__toString')->willReturn('{}');

        $response = $this->createStub(ResponseInterface::class);
        $response->method('getStatusCode')->willReturn($status);
        $response->method('getBody')->willReturn($stream);

        return new ApiException($response);
    }

    public function testSetsRequestAttributesWhenRouteIsAccessible(): void
    {
        $lpa = $this->createLpa(123, 'user-123');

        $routeResult = $this->makeRouteResult('lpa/form-type', ['lpa-id' => '123']);
        $request = (new ServerRequest())
            ->withAttribute(RouteResult::class, $routeResult)
            ->withAttribute(RequestAttribute::IDENTITY, $this->createUserIdentity('user-123'));

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService->expects($this->atLeastOnce())->method('getApplication')->with(123)->willReturn($lpa);

        $expected = new EmptyResponse();
        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')
            ->willReturnCallback(function (ServerRequest $req) use ($expected, $lpa): ResponseInterface {
                $this->assertSame($lpa, $req->getAttribute(RequestAttribute::LPA));
                $this->assertInstanceOf(FormFlowChecker::class, $req->getAttribute(RequestAttribute::FLOW_CHECKER));
                return $expected;
            });

        $result = $this->buildMiddleware($lpaApplicationService)->process($request, $handler);

        $this->assertSame($expected, $result);
    }

    public function testRedirectsWhenCalculatedRouteDiffers(): void
    {
        $lpa = $this->createLpa(123, 'user-123');

        // 'lpa/complete' is inaccessible before the form is filled in
        $routeResult = $this->makeRouteResult('lpa/complete', ['lpa-id' => '123']);
        $request = (new ServerRequest())
            ->withAttribute(RouteResult::class, $routeResult)
            ->withAttribute(RequestAttribute::IDENTITY, $this->createUserIdentity('user-123'));

        $lpaApplicationService = $this->createMock(LpaApplicationService::class);
        $lpaApplicationService->expects($this->atLeastOnce())->method('getApplication')->with(123)->willReturn($lpa);
        $this->urlHelper->method('generate')->willReturn('/lpa/123/form-type');

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->never())->method('handle');

        $result = $this->buildMiddleware($lpaApplicationService)->process($request, $handler);

        $this->assertInstanceOf(RedirectResponse::class, $result);
        $this->assertSame(302, $result->getStatusCode());
    }
}
