<?php

declare(strict_types=1);

namespace AppTest\Middleware;

use App\Middleware\CsrfValidationMiddleware;
use App\View\Twig\FlashMessenger;
use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Mezzio\Csrf\CsrfGuardInterface;
use Mezzio\Csrf\CsrfMiddleware;
use Mezzio\Flash\FlashMessageMiddleware;
use Mezzio\Flash\FlashMessages;
use Mezzio\Router\Route;
use Mezzio\Router\RouteResult;
use Mezzio\Session\SessionInterface;
use Mezzio\Session\SessionMiddleware;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class CsrfValidationMiddlewareTest extends TestCase
{
    private CsrfGuardInterface&Stub $guard;
    private SessionInterface&Stub $session;
    private FlashMessages&Stub $flashMessage;
    private CsrfValidationMiddleware $middleware;

    protected function setUp(): void
    {
        $this->guard        = $this->createStub(CsrfGuardInterface::class);
        $this->session      = $this->createStub(SessionInterface::class);
        $this->flashMessage = $this->createStub(FlashMessages::class);
        $this->middleware   = new CsrfValidationMiddleware();
    }

    private function makeRequest(
        string $method = 'GET',
        ?array $body = null,
        bool $withSession = true,
        bool $withFlash = false,
    ): ServerRequest {
        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(CsrfMiddleware::GUARD_ATTRIBUTE, $this->guard);

        if ($withSession) {
            $request = $request->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $this->session);
        }

        if ($withFlash) {
            $request = $request->withAttribute(FlashMessageMiddleware::FLASH_ATTRIBUTE, $this->flashMessage);
        }

        if ($body !== null) {
            $request = $request->withParsedBody($body);
        }

        return $request;
    }

    /**
     * @param array<string, bool> $options
     */
    private function withRoute(ServerRequest $request, array $options): ServerRequest
    {
        $route = new Route('/anything', $this->createStub(MiddlewareInterface::class), ['GET', 'POST'], 'a-route');
        $route->setOptions($options);

        return $request->withAttribute(RouteResult::class, RouteResult::fromRoute($route));
    }

    /**
     * @param class-string $class
     */
    private function mockProperty(string $property, string $class): MockObject
    {
        $mock              = $this->createMock($class);
        $this->{$property} = $mock;

        return $mock;
    }

    public function testUnauthenticatedRouteWithoutOptInSkipsValidationEntirely(): void
    {
        $request = $this->withRoute(
            $this->makeRequest('POST', ['__csrf' => 'a-forged-token']),
            ['unauthenticated_route' => true],
        );

        $this->session->method('get')->willReturn('the-real-token');

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->once())
            ->method('handle')
            ->willReturnCallback(function (ServerRequest $r): EmptyResponse {
                $this->assertNull($r->getAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE));
                return new EmptyResponse();
            });

        $this->middleware->process($request, $handler);
    }

    public function testUnauthenticatedRouteThatOptsInIsValidated(): void
    {
        $flashMessage = $this->mockProperty('flashMessage', FlashMessages::class);
        $request      = $this->withRoute(
            $this->makeRequest('POST', ['__csrf' => 'a-forged-token'], true, true),
            ['unauthenticated_route' => true, 'csrf' => true],
        );

        $this->session->method('get')->willReturn('the-real-token');
        $flashMessage->expects($this->once())->method('flash');

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->never())->method('handle');

        $this->assertInstanceOf(RedirectResponse::class, $this->middleware->process($request, $handler));
    }

    public function testRouteWithNoOptionsIsValidated(): void
    {
        $request = $this->withRoute(
            $this->makeRequest('POST', ['__csrf' => 'a-forged-token'], true, true),
            [],
        );

        $this->session->method('get')->willReturn('the-real-token');

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->never())->method('handle');

        $this->assertInstanceOf(RedirectResponse::class, $this->middleware->process($request, $handler));
    }

    private function handlerReturning(ResponseInterface $response): RequestHandlerInterface
    {
        $handler = $this->createStub(RequestHandlerInterface::class);
        $handler->method('handle')->willReturn($response);
        return $handler;
    }

    public function testGetWithNoExistingTokenGeneratesNewToken(): void
    {
        $guard   = $this->mockProperty('guard', CsrfGuardInterface::class);
        $session = $this->mockProperty('session', SessionInterface::class);
        // No existing token in session
        $session->expects($this->atLeastOnce())->method('has')->with('__csrf')->willReturn(false);
        $guard->expects($this->once())->method('generateToken')->willReturn('fresh-token');

        $expected = new EmptyResponse();
        $handler  = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->once())
            ->method('handle')
            ->willReturnCallback(function ($request) use ($expected): ResponseInterface {
                $this->assertEquals('fresh-token', $request->getAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE));
                return $expected;
            });

        $result = $this->middleware->process($this->makeRequest('GET'), $handler);

        $this->assertSame($expected, $result);
    }

    public function testGetWithExistingTokenReusesItWithoutRegenerating(): void
    {
        $guard   = $this->mockProperty('guard', CsrfGuardInterface::class);
        $session = $this->mockProperty('session', SessionInterface::class);
        // Existing token in session — must be reused, guard must NOT be called
        $session->expects($this->atLeastOnce())->method('has')->with('__csrf')->willReturn(true);
        $session->expects($this->atLeastOnce())->method('get')->with('__csrf')->willReturn('existing-token');
        $guard->expects($this->never())->method('generateToken');

        $expected = new EmptyResponse();
        $handler  = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->once())
            ->method('handle')
            ->willReturnCallback(function ($request) use ($expected): ResponseInterface {
                $this->assertEquals('existing-token', $request->getAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE));
                return $expected;
            });

        $result = $this->middleware->process($this->makeRequest('GET'), $handler);

        $this->assertSame($expected, $result);
    }

    public function testPostWithValidTokenPassesThrough(): void
    {
        $guard   = $this->mockProperty('guard', CsrfGuardInterface::class);
        $session = $this->mockProperty('session', SessionInterface::class);
        // Session contains the matching token
        $session->expects($this->atLeastOnce())->method('has')->with('__csrf')->willReturn(true);
        // Called both for validation (with default '') and for reuse (without default)
        $session->method('get')->willReturn('valid-token');
        $guard->expects($this->never())->method('validateToken');
        $guard->expects($this->never())->method('generateToken');

        $expected = new EmptyResponse();

        $result = $this->middleware->process(
            $this->makeRequest('POST', ['__csrf' => 'valid-token']),
            $this->handlerReturning($expected)
        );

        $this->assertSame($expected, $result);
    }

    public function testPostWithInvalidTokenRedirectsToSamePath(): void
    {
        $guard        = $this->mockProperty('guard', CsrfGuardInterface::class);
        $session      = $this->mockProperty('session', SessionInterface::class);
        $flashMessage = $this->mockProperty('flashMessage', FlashMessages::class);
        // Session contains a different token
        $session->expects($this->atLeastOnce())->method('get')->with('__csrf', '')->willReturn('session-token');
        $guard->expects($this->never())->method('validateToken');
        $guard->expects($this->never())->method('generateToken');
        $flashMessage
            ->expects($this->once())->method('flash')
            ->with(FlashMessenger::ERROR, ['Invalid CSRF token. Please try submitting the form again.']);

        $request = (new ServerRequest(uri: 'https://example.com/lpa/123/type'))
            ->withMethod('POST')
            ->withAttribute(CsrfMiddleware::GUARD_ATTRIBUTE, $guard)
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $session)
            ->withAttribute(FlashMessageMiddleware::FLASH_ATTRIBUTE, $flashMessage)
            ->withParsedBody(['__csrf' => 'bad-token']);

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->never())->method('handle');

        $result = $this->middleware->process($request, $handler);

        $this->assertInstanceOf(RedirectResponse::class, $result);
        $this->assertSame('/lpa/123/type', $result->getHeaderLine('Location'));
    }

    public function testPostWithMissingCsrfFieldRedirects(): void
    {
        $session      = $this->mockProperty('session', SessionInterface::class);
        $flashMessage = $this->mockProperty('flashMessage', FlashMessages::class);
        // Session has a token but POST body doesn't include __csrf
        $session->expects($this->atLeastOnce())->method('get')->with('__csrf', '')->willReturn('some-token');
        $flashMessage
            ->expects($this->once())->method('flash')
            ->with(FlashMessenger::ERROR, ['Invalid CSRF token. Please try submitting the form again.']);

        $result = $this->middleware->process(
            $this->makeRequest('POST', ['other' => 'data'], withFlash: true),
            $this->createStub(RequestHandlerInterface::class)
        );

        $this->assertInstanceOf(RedirectResponse::class, $result);
    }

    public function testPostWithEmptyCsrfFieldRedirects(): void
    {
        $session      = $this->mockProperty('session', SessionInterface::class);
        $flashMessage = $this->mockProperty('flashMessage', FlashMessages::class);
        $session->expects($this->atLeastOnce())->method('get')->with('__csrf', '')->willReturn('some-token');
        $flashMessage
            ->expects($this->once())->method('flash')
            ->with(FlashMessenger::ERROR, ['Invalid CSRF token. Please try submitting the form again.']);

        $result = $this->middleware->process(
            $this->makeRequest('POST', ['__csrf' => ''], withFlash: true),
            $this->createStub(RequestHandlerInterface::class)
        );

        $this->assertInstanceOf(RedirectResponse::class, $result);
    }

    public function testTokenAttributeNameIsCorrect(): void
    {
        $this->assertSame('csrfToken', CsrfValidationMiddleware::TOKEN_ATTRIBUTE);
    }

    public function testJsonPostBypassesCsrfValidationAndPassesThrough(): void
    {
        $session = $this->mockProperty('session', SessionInterface::class);
        // No __csrf in session or body, but it's a JSON request — should pass through
        $session->expects($this->atLeastOnce())->method('has')->with('__csrf')->willReturn(false);
        $this->guard->method('generateToken')->willReturn('new-token');

        $expected = new EmptyResponse();

        $request = (new ServerRequest())
            ->withMethod('POST')
            ->withHeader('Content-Type', 'application/json')
            ->withAttribute(CsrfMiddleware::GUARD_ATTRIBUTE, $this->guard)
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $session);

        $result = $this->middleware->process($request, $this->handlerReturning($expected));

        $this->assertSame($expected, $result);
    }

    public function testJsonPostWithCharsetBypassesCsrfValidation(): void
    {
        $session = $this->mockProperty('session', SessionInterface::class);
        $session->expects($this->atLeastOnce())->method('has')->with('__csrf')->willReturn(false);
        $this->guard->method('generateToken')->willReturn('new-token');

        $expected = new EmptyResponse();

        $request = (new ServerRequest())
            ->withMethod('POST')
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withAttribute(CsrfMiddleware::GUARD_ATTRIBUTE, $this->guard)
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $session);

        $result = $this->middleware->process($request, $this->handlerReturning($expected));

        $this->assertSame($expected, $result);
    }

    public function testFormPostWithoutCsrfStillRedirects(): void
    {
        $session      = $this->mockProperty('session', SessionInterface::class);
        $flashMessage = $this->mockProperty('flashMessage', FlashMessages::class);
        // Confirm that form/urlencoded POST without __csrf is still rejected
        $session->expects($this->atLeastOnce())->method('get')->with('__csrf', '')->willReturn('some-token');
        $flashMessage
            ->expects($this->once())->method('flash')
            ->with(FlashMessenger::ERROR, ['Invalid CSRF token. Please try submitting the form again.']);

        $request = (new ServerRequest())
            ->withMethod('POST')
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withAttribute(CsrfMiddleware::GUARD_ATTRIBUTE, $this->guard)
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $session)
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $session)
            ->withAttribute(FlashMessageMiddleware::FLASH_ATTRIBUTE, $flashMessage)
            ->withParsedBody(['other' => 'data']);

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->never())->method('handle');

        $result = $this->middleware->process($request, $handler);

        $this->assertInstanceOf(RedirectResponse::class, $result);
    }
}
