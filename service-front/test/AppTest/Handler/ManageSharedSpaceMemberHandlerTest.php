<?php

declare(strict_types=1);

namespace AppTest\Handler;

use App\Form\SharedSpace\SharedSpaceMemberForm;
use App\Handler\ManageSharedSpaceMemberHandler;
use App\Middleware\CsrfValidationMiddleware;
use App\Service\SharedSpace\SharedSpaceService;
use Laminas\Diactoros\Response\HtmlResponse;
use Laminas\Diactoros\Response\RedirectResponse;
use Laminas\Diactoros\ServerRequest;
use Laminas\Form\Element\Checkbox;
use Laminas\Form\Element\Radio;
use Laminas\Form\FormElementManager;
use MakeShared\DataModel\SharedSpace\SharedSpaceMember;
use Mezzio\Router\RouteResult;
use Mezzio\Template\TemplateRendererInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

final class ManageSharedSpaceMemberHandlerTest extends TestCase
{
    private TemplateRendererInterface&Stub $renderer;
    private SharedSpaceService&MockObject $sharedSpaceService;
    private SharedSpaceMemberForm&Stub $form;
    private ManageSharedSpaceMemberHandler $handler;
    private SharedSpaceMember $member;

    protected function setUp(): void
    {
        $this->renderer = $this->createStub(TemplateRendererInterface::class);
        $this->sharedSpaceService = $this->createMock(SharedSpaceService::class);
        $this->form = $this->createStub(SharedSpaceMemberForm::class);
        $this->member = new SharedSpaceMember([
            'userId'      => 'member-1',
            'name'    => ['first' => 'Member', 'last' => 'One'],
            'email'   => 'member1@example.com',
            'isAdmin' => true,
            'isActive' => true,
            'createdAt' => new \DateTime('2024-01-01T00:00:00Z'),
            'sharedSpaceId' => 'shared-space-1',
            'sharedSpaceName' => 'Test Shared Space',
        ]);

        $this->handler = $this->createHandler();
    }

    private function createHandler(
        ?SharedSpaceMemberForm $form = null,
        ?TemplateRendererInterface $renderer = null,
    ): ManageSharedSpaceMemberHandler {
        $formElementManager = $this->createStub(FormElementManager::class);
        $formElementManager
            ->method('get')
            ->willReturnMap([[SharedSpaceMemberForm::class, null, $form ?? $this->form]]);

        return new ManageSharedSpaceMemberHandler(
            $renderer ?? $this->renderer,
            $formElementManager,
            $this->sharedSpaceService,
        );
    }

    private function createRequest(string $memberId = 'member-1'): ServerRequest
    {
        $routeResult = $this->createStub(RouteResult::class);
        $routeResult->method('getMatchedParams')->willReturn(['member-id' => $memberId]);

        return (new ServerRequest())
            ->withAttribute(RouteResult::class, $routeResult)
            ->withAttribute(CsrfValidationMiddleware::TOKEN_ATTRIBUTE, 'test-token');
    }

    public function testGetRequestDisplaysFormForExistingMember(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $form = $this->createMock(SharedSpaceMemberForm::class);
        $this->sharedSpaceService
            ->expects($this->atLeastOnce())
            ->method('getMember')
            ->with('member-1')
            ->willReturn($this->member);

        $permissionsElement = new Checkbox('permissions');
        $statusElement = new Radio('status')->setValueOptions([
            'active' => 'Active',
            'inactive' => 'Inactive',
        ]);

        $form->expects($this->atLeast(2))
            ->method('get')
            ->willReturnMap([
                ['permissions', $permissionsElement],
                ['status', $statusElement],
            ]);

        $renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/shared-space/manage-member.twig',
                $this->callback(function ($params): bool {
                    $this->assertTrue($params['memberActive']);
                    return true;
                })
            )
            ->willReturn('<html>member</html>');

        $response = $this->createHandler($form, $renderer)->handle($this->createRequest());

        $this->assertInstanceOf(HtmlResponse::class, $response);
        $this->assertTrue($permissionsElement->isChecked());
        $this->assertSame('active', $statusElement->getValue());
    }

    public function testGetRequestRedirectsWhenMemberNotFound(): void
    {
        $this->sharedSpaceService
            ->expects($this->atLeastOnce())
            ->method('getMember')
            ->with('unknown-member')
            ->willReturn(null);

        $response = $this->handler->handle($this->createRequest('unknown-member'));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/shared-space', $response->getHeaderLine('Location'));
    }

    public function testGetRequestRedirectsWhenSignedInUserIsNotAdmin(): void
    {
        // The API only returns member details to admins of the shared
        // space, so a non-admin's request results in a null response here.
        $this->sharedSpaceService
            ->expects($this->atLeastOnce())
            ->method('getMember')
            ->with('member-1')
            ->willReturn(null);

        $this->sharedSpaceService->expects($this->never())->method('updateMember');

        $response = $this->handler->handle($this->createRequest('member-1'));

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame('/shared-space', $response->getHeaderLine('Location'));
    }

    public function testPostValidDataUpdatesMemberAndRedirects(): void
    {
        $form = $this->createMock(SharedSpaceMemberForm::class);
        $this->sharedSpaceService
            ->expects($this->atLeastOnce())
            ->method('getMember')
            ->with('member-1')
            ->willReturn($this->member);

        $permissionsElement = new Checkbox('permissions');
        $permissionsElement->setChecked(false);

        $statusElement = new Radio('status')->setValueOptions([
            'active' => 'Active',
            'inactive' => 'Inactive',
        ]);
        $statusElement->setValue('active');

        $form->method('isValid')->willReturn(true);
        $form->expects($this->atLeast(2))
            ->method('get')
            ->willReturnMap([
                ['permissions', $permissionsElement],
                ['status', $statusElement],
            ]);

        $this->sharedSpaceService
            ->expects($this->once())
            ->method('updateMember')
            ->with($this->member, false, true)
            ->willReturn(true);

        $request = $this->createRequest()
            ->withMethod('POST')
            ->withParsedBody(['permissions' => '0']);

        $response = $this->createHandler($form)->handle($request);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(
            '/shared-space?member=updated&updatedMemberName=Member+One',
            $response->getHeaderLine('Location')
        );
    }

    public function testPostWithoutPermissionsKeyTreatsMemberAsNotAdmin(): void
    {
        $form = $this->createMock(SharedSpaceMemberForm::class);
        $this->sharedSpaceService
            ->expects($this->atLeastOnce())
            ->method('getMember')
            ->with('member-1')
            ->willReturn($this->member);

        $permissionsElement = new Checkbox('permissions');

        $statusElement = new Radio('status')->setValueOptions([
            'active' => 'Active',
            'inactive' => 'Inactive',
        ]);
        $statusElement->setValue('inactive');

        $form->method('isValid')->willReturn(true);
        $form->expects($this->atLeast(2))
            ->method('get')
            ->willReturnMap([
                ['permissions', $permissionsElement],
                ['status', $statusElement],
            ]);

        $this->sharedSpaceService
            ->expects($this->once())
            ->method('updateMember')
            ->with($this->member, false, false)
            ->willReturn(true);

        $request = $this->createRequest()
            ->withMethod('POST')
            ->withParsedBody([]);

        $response = $this->createHandler($form)->handle($request);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(
            '/shared-space?member=updated&updatedMemberName=Member+One',
            $response->getHeaderLine('Location')
        );
    }

    public function testPostWhenUpdateFailsShowsError(): void
    {
        $renderer = $this->createMock(TemplateRendererInterface::class);
        $form = $this->createMock(SharedSpaceMemberForm::class);
        $this->sharedSpaceService
            ->expects($this->atLeastOnce())
            ->method('getMember')
            ->with('member-1')
            ->willReturn($this->member);

        $permissionsElement = new Checkbox('permissions');
        $permissionsElement->setChecked(false);

        $statusElement = new Radio('status')->setValueOptions([
            'active' => 'Active',
            'inactive' => 'Inactive',
        ]);
        $statusElement->setValue('inactive');

        $form->method('isValid')->willReturn(true);
        $form->expects($this->atLeast(2))
            ->method('get')
            ->willReturnMap([
                ['permissions', $permissionsElement],
                ['status', $statusElement],
            ]);

        $this->sharedSpaceService->method('updateMember')->willReturn(false);

        $renderer
            ->expects($this->once())
            ->method('render')
            ->with(
                'application/authenticated/shared-space/manage-member.twig',
                $this->callback(function ($params): bool {
                    $this->assertSame('Failed to update member. Please try again.', $params['error']);
                    return true;
                })
            )
            ->willReturn('<html>error</html>');

        $request = $this->createRequest()
            ->withMethod('POST')
            ->withParsedBody(['permissions' => '0']);

        $response = $this->createHandler($form, $renderer)->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }

    public function testPostInvalidDataRedisplaysFormWithoutUpdating(): void
    {
        $this->sharedSpaceService
            ->expects($this->atLeastOnce())
            ->method('getMember')
            ->with('member-1')
            ->willReturn($this->member);

        $this->form->method('isValid')->willReturn(false);

        $this->sharedSpaceService->expects($this->never())->method('updateMember');

        $this->renderer->method('render')->willReturn('<html>invalid</html>');

        $request = $this->createRequest()
            ->withMethod('POST')
            ->withParsedBody([]);

        $response = $this->handler->handle($request);

        $this->assertInstanceOf(HtmlResponse::class, $response);
    }
}
