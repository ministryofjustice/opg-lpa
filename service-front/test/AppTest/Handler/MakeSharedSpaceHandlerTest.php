<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Authentication\AuthenticationService;
use App\Form\SharedSpace\MakeSharedSpaceForm;
use App\Handler\MakeSharedSpaceHandler;
use App\Middleware\CsrfValidationMiddleware;
use App\Service\SharedSpace\SharedSpaceService;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\FormElementManager;
use LogicException;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

use function str_repeat;

final class MakeSharedSpaceHandlerTest extends TestCase
{
    private TemplateRendererInterface&Stub $renderer;
    private SharedSpaceService&Stub $sharedSpaceService;
    private AuthenticationService&Stub $authenticationService;

    protected function setUp(): void
    {
        $this->renderer              = $this->createStub(TemplateRendererInterface::class);
        $this->sharedSpaceService    = $this->createStub(SharedSpaceService::class);
        $this->authenticationService = $this->createStub(AuthenticationService::class);
    }

    private function createHandler(
        ?TemplateRendererInterface $renderer = null,
        ?SharedSpaceService $sharedSpaceService = null,
        ?AuthenticationService $authenticationService = null,
    ): MakeSharedSpaceHandler {
        $form = new MakeSharedSpaceForm();
        $form->init();

        $formElementManager = $this->createStub(FormElementManager::class);
        $formElementManager->method('get')->willReturnCallback(
            fn(string $name) => $name === MakeSharedSpaceForm::class ? $form : throw new LogicException($name)
        );

        return new MakeSharedSpaceHandler(
            $renderer ?? $this->renderer,
            $formElementManager,
            $sharedSpaceService ?? $this->sharedSpaceService,
            $authenticationService ?? $this->authenticationService,
        );
    }

    private function createRequest(): ServerRequest
    {
        return (new ServerRequest())
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token');
    }

    public function testGetRequestDisplaysForm(): void
    {
        $this->renderer->method('render')->willReturn('<html>make shared space form</html>');

        $response = $this->createHandler()->handle($this->createRequest());

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public static function validDataProvider(): array
    {
        return [
            ['a'],
            [str_repeat('1', 100)],
        ];
    }

    #[DataProvider('validDataProvider')]
    public function testPostValidDataCreatesSharedSpaceRefreshesIdentityAndRedirects(string $name): void
    {
        $sharedSpaceService = $this->createMock(SharedSpaceService::class);
        $sharedSpaceService
            ->expects($this->once())
            ->method('create')
            ->with($name)
            ->willReturn('shared-space-1');

        $authenticationService = $this->createMock(AuthenticationService::class);
        $authenticationService
            ->expects($this->once())
            ->method('refreshSharedSpaceId')
            ->with('shared-space-1');

        $request = $this->createRequest()
            ->withMethod('POST')
            ->withParsedBody(['space-name' => $name]);

        $response = $this->createHandler(null, $sharedSpaceService, $authenticationService)->handle($request);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/shared-space/dashboard?created=success', $response->getHeaderLine('Location'));
    }

    public function testPostWhenCreationFailsShowsErrorAndDoesNotRefreshIdentity(): void
    {
        $this->sharedSpaceService->method('create')->willReturn(null);

        $authenticationService = $this->createMock(AuthenticationService::class);
        $authenticationService
            ->expects($this->never())
            ->method('refreshSharedSpaceId');

        $renderer = $this->createMock(TemplateRendererInterface::class);
        $renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/shared-space/make.twig',
                $this->callback(function ($params): bool {
                    $this->assertSame('Failed to create shared space. Please try again.', $params['error']);
                    return true;
                })
            )
            ->willReturn('<html>error</html>');

        $request = $this->createRequest()
            ->withMethod('POST')
            ->withParsedBody(['space-name' => 'My family']);

        $response = $this->createHandler($renderer, null, $authenticationService)->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public static function invalidDataProvider(): array
    {
        return [
            [''],
            [str_repeat('1', 101)],
        ];
    }

    #[DataProvider('invalidDataProvider')]
    public function testPostInvalidDataRedisplaysFormWithoutCreatingSharedSpace(string $name): void
    {
        $sharedSpaceService = $this->createMock(SharedSpaceService::class);
        $sharedSpaceService->expects($this->never())->method('create');
        $authenticationService = $this->createMock(AuthenticationService::class);
        $authenticationService->expects($this->never())->method('refreshSharedSpaceId');

        $this->renderer->method('render')->willReturn('<html>invalid</html>');

        $request = $this->createRequest()
            ->withMethod('POST')
            ->withParsedBody(['space-name' => $name]);

        $response = $this->createHandler(null, $sharedSpaceService, $authenticationService)->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }
}
