<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Handler\AboutYouHandler;
use App\Middleware\CsrfValidationMiddleware;
use App\Middleware\RequestAttribute;
use App\Service\UserDetails as UserService;
use App\View\Twig\FlashMessenger;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\FormElementManager;
use Laminas\Form\FormInterface;
use MakeShared\DataModel\Common\Name;
use MakeShared\DataModel\User\User as UserModel;
use Mezzio\Flash\FlashMessageMiddleware;
use Mezzio\Flash\FlashMessagesInterface;
use Mezzio\Session\SessionInterface;
use Mezzio\Session\SessionMiddleware;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class AboutYouHandlerTest extends TestCase
{
    private TemplateRendererInterface&Stub $renderer;
    private UserService&Stub $userService;
    private FormInterface&Stub $form;
    private FlashMessagesInterface&Stub $flash;
    private AboutYouHandler $handler;

    protected function setUp(): void
    {
        $this->renderer = $this->createStub(TemplateRendererInterface::class);
        $this->userService = $this->createStub(UserService::class);
        $this->form = $this->createStub(FormInterface::class);
        $this->flash = $this->createStub(FlashMessagesInterface::class);

        $this->handler = $this->createHandler();
    }

    private function createHandler(
        ?FormInterface $form = null,
        ?TemplateRendererInterface $renderer = null,
        ?UserService $userService = null,
    ): AboutYouHandler {
        $formElementManager = $this->createStub(FormElementManager::class);
        $formElementManager
            ->method('get')
            ->willReturnMap([['App\Form\User\AboutYou', null, $form ?? $this->form]]);

        return new AboutYouHandler(
            $renderer ?? $this->renderer,
            $formElementManager,
            $userService ?? $this->userService,
        );
    }

    private function createUserWithName(): UserModel
    {
        $user = new UserModel([
            'id'        => '12345678901234567890123456789012',
            'createdAt' => '2020-01-01',
            'updatedAt' => '2020-01-02',
        ]);
        $user->name = new Name(['first' => 'Test', 'last' => 'User']);
        return $user;
    }

    private function createAuthenticatedSession(): SessionInterface&Stub
    {
        $session = $this->createStub(SessionInterface::class);
        $session->method('has')->willReturnMap([['identity', true]]);
        return $session;
    }

    private function createRequest(
        string $method = 'GET',
        array $postData = [],
        ?SessionInterface $session = null,
        ?UserModel $userDetails = null,
        bool $isNew = false,
        ?FlashMessagesInterface $flash = null,
    ): ServerRequest {
        $session = $session ?? $this->createAuthenticatedSession();
        $userDetails = $userDetails ?? $this->createUserWithName();

        $request = (new ServerRequest())
            ->withMethod($method)
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $session)
            ->withAttribute(FlashMessageMiddleware::FLASH_ATTRIBUTE, $flash ?? $this->flash)
            ->withAttribute(RequestAttribute::USER_DETAILS, $userDetails)
            ->withAttribute('secondsUntilSessionExpires', 3600)
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token');

        if ($isNew) {
            $request = $request->withAttribute('new', 'new');
        }

        if ($method === 'POST') {
            $request = $request->withParsedBody($postData);
        }

        return $request;
    }

    public function testUnauthenticatedUserIsRedirectedToTheSignInPage(): void
    {
        $unauthSession = $this->createStub(SessionInterface::class);
        $unauthSession->method('has')->willReturn(false);

        $request = (new ServerRequest())
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $unauthSession);

        $response = $this->handler->handle($request);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/home', $response->getHeaderLine('Location'));
    }

    public function testMissingSessionAttributeRedirectsToTheSignInPage(): void
    {
        $response = $this->handler->handle(new ServerRequest());

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/home', $response->getHeaderLine('Location'));
    }

    public function testGetRequestRendersForm(): void
    {
        $form = $this->createMock(FormInterface::class);
        $renderer = $this->createMock(TemplateRendererInterface::class);
        putenv('SHARED_SPACES_ENABLED=true');

        $form->expects($this->once())
            ->method('setAttribute')
            ->with('action', '/user/about-you');

        $renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/about-you/index.twig',
                $this->callback(function ($params) use ($form): bool {
                    $this->assertSame($form, $params['form']);
                    $this->assertFalse($params['isNew']);
                    $this->assertSame('/user/dashboard', $params['cancelUrl']);
                    $this->assertTrue($params['sharedSpacesEnabled']);
                    return true;
                })
            )
            ->willReturn('<html>about you form</html>');

        $response = $this->createHandler($form, $renderer)->handle($this->createRequest());

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testUserWithoutNameIsRedirectedToNewRoute(): void
    {
        $userWithoutName = new UserModel([
            'id'        => '12345678901234567890123456789012',
            'createdAt' => '2020-01-01',
            'updatedAt' => '2020-01-02',
        ]);

        $response = $this->handler->handle($this->createRequest('GET', [], null, $userWithoutName));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/user/about-you/new', $response->getHeaderLine('Location'));
    }

    public function testNullUserDetailsIsRedirectedToNewRoute(): void
    {
        $response = $this->handler->handle($this->createRequest('GET', [], null, null));

        // createRequest sets a user with name by default; override with null
        $session = $this->createAuthenticatedSession();
        $request = (new ServerRequest())
            ->withMethod('GET')
            ->withAttribute(SessionMiddleware::SESSION_ATTRIBUTE, $session)
            ->withAttribute(FlashMessageMiddleware::FLASH_ATTRIBUTE, $this->flash)
            ->withAttribute(RequestAttribute::USER_DETAILS, null)
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token');

        $response = $this->handler->handle($request);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/user/about-you/new', $response->getHeaderLine('Location'));
    }

    public function testGetNewRouteRendersIsNewTrue(): void
    {
        $form = $this->createMock(FormInterface::class);
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $form->expects($this->once())
            ->method('setAttribute')
            ->with('action', '/user/about-you/new');

        $renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/about-you/index.twig',
                $this->callback(function ($params) use ($form): bool {
                    $this->assertSame($form, $params['form']);
                    $this->assertTrue($params['isNew']);
                    return true;
                })
            )
            ->willReturn('<html>new user form</html>');

        $response = $this->createHandler($form, $renderer)->handle($this->createRequest('GET', [], null, null, true));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostInvalidRendersForm(): void
    {
        $userService = $this->createMock(UserService::class);
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $this->form->method('isValid')->willReturn(false);

        $userService->expects($this->never())->method('updateAllDetails');

        $renderer
            ->expects($this->once())
            ->method('render')
            ->willReturn('<html>form with errors</html>');

        $response = $this->createHandler(null, $renderer, $userService)->handle($this->createRequest('POST', ['name' => '']));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostValidUpdatesAndRedirects(): void
    {
        $postData = ['name' => 'Updated Name'];

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn($postData);

        $userService = $this->createMock(UserService::class);
        $userService
            ->expects($this->once())
            ->method('updateAllDetails')
            ->with($postData);

        $flash = $this->createMock(FlashMessagesInterface::class);
        $flash->expects($this->once())
            ->method('flash')
            ->with(FlashMessenger::SUCCESS, ['Your details have been updated.']);

        $response = $this->createHandler(null, null, $userService)
            ->handle($this->createRequest('POST', $postData, null, null, false, $flash));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/user/dashboard', $response->getHeaderLine('Location'));
    }

    public function testPostValidNewUserDoesNotSetFlash(): void
    {
        $postData = ['name' => 'New User Name'];

        $this->form->method('isValid')->willReturn(true);
        $this->form->method('getData')->willReturn($postData);

        $this->userService->method('updateAllDetails');

        $flash = $this->createMock(FlashMessagesInterface::class);
        $flash->expects($this->never())->method('flash');

        $response = $this->handler->handle($this->createRequest('POST', $postData, null, null, true, $flash));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/user/dashboard', $response->getHeaderLine('Location'));
    }
}
