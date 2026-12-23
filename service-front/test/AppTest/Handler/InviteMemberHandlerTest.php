<?php

declare(strict_types=1);

namespace AppTest\Handler\Lpa;

use App\Form\SharedSpace\InviteMemberForm;
use App\Handler\InviteMemberHandler;
use App\Middleware\CsrfValidationMiddleware;
use App\Middleware\RequestAttribute;
use App\Service\ApiClient\Exception\ApiException;
use App\Service\SharedSpace\SharedSpaceService;
use App\View\Twig\FlashMessenger;
use Fig\Http\Message\StatusCodeInterface;
use Laminas\Diactoros\Response;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\Response\TextResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Diactoros\Uri;
use Laminas\Form\FormElementManager;
use MakeShared\DataModel\Common\EmailAddress;
use MakeShared\DataModel\User\User;
use Mezzio\Flash\FlashMessageMiddleware;
use Mezzio\Flash\FlashMessagesInterface;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class InviteMemberHandlerTest extends TestCase
{
    private TemplateRendererInterface&Stub $renderer;
    private SharedSpaceService&Stub $sharedSpaceService;
    private User $user;
    private InviteMemberHandler $handler;
    private FlashMessagesInterface&Stub $flash;

    protected function setUp(): void
    {
        $this->renderer           = $this->createStub(TemplateRendererInterface::class);
        $this->sharedSpaceService = $this->createStub(SharedSpaceService::class);
        $this->flash              = $this->createStub(FlashMessagesInterface::class);
        $this->user               = new User([
            'email' => new EmailAddress(['address' => 'me@example.com']),
        ]);

        $this->handler = $this->buildHandler();
    }

    private function buildHandler(): InviteMemberHandler
    {
        $form = new InviteMemberForm();
        $form->init();

        $formElementManager = $this->createStub(FormElementManager::class);
        $formElementManager->method('get')->willReturn($form);

        return new InviteMemberHandler(
            $this->renderer,
            $formElementManager,
            $this->sharedSpaceService,
        );
    }

    private function createRequest(
        string $method = 'GET',
        array $postData = [],
    ): ServerRequest {
        $request = (new ServerRequest())
            ->withMethod($method)
            ->withUri(new Uri('/invite-member'))
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token')
            ->withAttribute(RequestAttribute::USER_DETAILS, $this->user)
            ->withAttribute(FlashMessageMiddleware::FLASH_ATTRIBUTE, $this->flash);

        if ($method === 'POST') {
            $request = $request->withParsedBody($postData);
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

    public function testGetRendersForm(): void
    {
        $renderer = $this->mockProperty('renderer', TemplateRendererInterface::class);
        $renderer->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/shared-space/invite.twig',
                $this->callback(function (array $vars): bool {
                    $this->assertArrayHasKey('form', $vars);
                    $this->assertNotNull($vars['form']);
                    $this->assertSame('test-token', $vars['csrfToken']);
                    return true;
                }),
            )
            ->willReturn('<html>form</html>');

        $response = $this->handler->handle($this->createRequest('GET', []));

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostWithInvalidFormRendersForm(): void
    {
        $this->renderer->method('render')->willReturn('<html>form with errors</html>');

        $response = $this->handler->handle(
            $this->createRequest('POST', [])
        );

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostWithValidFormRedirectsToCorrectUrl(): void
    {
        $sharedSpaceService = $this->mockProperty('sharedSpaceService', SharedSpaceService::class);
        $flash              = $this->mockProperty('flash', FlashMessagesInterface::class);
        $sharedSpaceService->expects($this->once())
            ->method('invite')
            ->with($this->user, 'a', 'b', 'me@example.com', true)
            ->willReturn(true);

        $flash->expects($this->once())
            ->method('flash')
            ->with(FlashMessenger::SUCCESS, ['An invite has been sent to a b.']);

        $response = $this->handler->handle(
            $this->createRequest('POST', [
                'firstName'   => 'a',
                'lastName'    => 'b',
                'email'       => 'me@example.com',
                'permissions' => '1',
            ])
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $location = $response->getHeaderLine('Location');
        $this->assertSame('/shared-space', $location);
    }

    public function testPostWithUppercaseEmailIsLowercasedBeforeInvite(): void
    {
        $sharedSpaceService = $this->mockProperty('sharedSpaceService', SharedSpaceService::class);
        // Regression test: the handler must use the form's filtered data (which lowercases
        // the email), not the raw element value, so invites are not case-sensitive.
        $sharedSpaceService->expects($this->once())
            ->method('invite')
            ->with($this->user, 'a', 'b', 'me@example.com', true)
            ->willReturn(true);

        $response = $this->handler->handle(
            $this->createRequest('POST', [
                'firstName'   => 'a',
                'lastName'    => 'b',
                'email'       => 'ME@EXAMPLE.COM',
                'permissions' => '1',
            ])
        );

        $this->assertInstanceOf(RedirectResponse::class, $response);
    }

    public static function sharedServiceErrorProvider(): array
    {
        return [
            ['user-already-in-shared-space', 'Email address belongs to an active member of this shared space -– enter a different email address'],
            ['invite-already-exists', 'Email address is for a pending member of this shared space – enter a different one or cancel the previous invite'],
        ];
    }

    #[DataProvider('sharedServiceErrorProvider')]
    public function testPostWithExistingInviteResourceUpdatesFormErrorMessage(string $errorCode, string $expectedMessage): void
    {
        $renderer = $this->mockProperty('renderer', TemplateRendererInterface::class);
        $renderer->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/shared-space/invite.twig',
                $this->callback(function (array $vars) use ($expectedMessage): bool {
                    $this->assertSame($expectedMessage, $vars['form']->getMessages()['email'][0]);
                    return true;
                }),
            )
            ->willReturn('<html>form</html>');

        $this->sharedSpaceService
            ->method('invite')
            ->willThrowException(new ApiException(new TextResponse('[]', StatusCodeInterface::STATUS_UNPROCESSABLE_ENTITY), $errorCode));

        $response = $this->handler->handle(
            $this->createRequest('POST', [
                'firstName'   => 'a',
                'lastName'    => 'b',
                'email'       => 'me@example.com',
                'permissions' => '1',
            ])
        );

        $this->assertInstanceOf(Response::class, $response);
    }

    public function testPostWithUnexpectedErrorSetsErrorInRender(): void
    {
        $renderer = $this->mockProperty('renderer', TemplateRendererInterface::class);
        $renderer->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/shared-space/invite.twig',
                $this->callback(function (array $vars): bool {
                    $this->assertSame('An error occurred while sending the invitation. Please try again later.', $vars['error']);
                    return true;
                }),
            )
            ->willReturn('<html>form</html>');

        $this->sharedSpaceService
            ->method('invite')
            ->willThrowException(new ApiException(new TextResponse('[]', StatusCodeInterface::STATUS_UNPROCESSABLE_ENTITY), 'some-error'));

        $response = $this->handler->handle(
            $this->createRequest('POST', [
                'firstName'   => 'a',
                'lastName'    => 'b',
                'email'       => 'me@example.com',
                'permissions' => '1',
            ])
        );

        $this->assertInstanceOf(Response::class, $response);
    }
}
