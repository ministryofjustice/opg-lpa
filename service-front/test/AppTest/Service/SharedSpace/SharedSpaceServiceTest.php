<?php

declare(strict_types=1);

namespace AppTest\Service\SharedSpace;

use App\Service\ApiClient\Client;
use App\Service\Mail\MailParameters;
use App\Service\Mail\Transport\MailTransportInterface;
use App\Service\SharedSpace\SharedSpaceService;
use MakeShared\DataModel\SharedSpace\SharedSpaceMember;
use MakeShared\DataModel\User\User;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class SharedSpaceServiceTest extends TestCase
{
    private MockObject&Client $client;
    private MockObject&LoggerInterface $logger;
    private MockObject&MailTransportInterface $mailTransport;
    private SharedSpaceService $service;

    protected function setUp(): void
    {
        $this->client = $this->createMock(Client::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->mailTransport = $this->createMock(MailTransportInterface::class);

        $this->service = new SharedSpaceService($this->client, $this->mailTransport, $this->logger);
    }

    public function testCreateReturnsSharedSpaceIdOnSuccess(): void
    {
        $this->client->expects($this->once())
            ->method('httpPost')
            ->with('/v2/shared-space/create', ['name' => 'My family'])
            ->willReturn([
                'sharedSpaceId' => 'shared-space-1',
                'name'          => 'My family',
                'lpasMoved'     => 2,
            ]);

        $result = $this->service->create('My family');

        $this->assertSame('shared-space-1', $result);
    }

    public function testCreateReturnsNullWhenClientThrows(): void
    {
        $this->client->method('httpPost')->willThrowException(new \RuntimeException('api-error'));

        $result = $this->service->create('My family');

        $this->assertNull($result);
    }

    public function testCreateReturnsNullWhenResponseMissingSharedSpaceId(): void
    {
        $this->client->method('httpPost')->willReturn(['name' => 'My family']);

        $result = $this->service->create('My family');

        $this->assertNull($result);
    }

    public function testGet(): void
    {
        $this->client->method('httpGet')
            ->with('/v2/shared-space')
            ->willReturn(['a' => 'b']);

        $result = $this->service->get();

        $this->assertEquals(['a' => 'b'], $result);
    }

    public function testGetWhenException(): void
    {
        $this->client->method('httpGet')
            ->willThrowException(new \RuntimeException('err'));

        $result = $this->service->get();

        $this->assertNull($result);
    }

    public function testAddMemberReturnsTrueOnSuccess(): void
    {
        $this->client->expects($this->once())
            ->method('httpPost')
            ->with('/v2/shared-space/members', ['sharedSpaceId' => 'shared-space-1', 'userIdToAdd' => 'user-1'])
            ->willReturn(['success' => true]);

        $result = $this->service->addMember('shared-space-1', 'user-1');

        $this->assertTrue($result);
    }

    public function testAddMemberReturnsFalseOnAnyException(): void
    {
        $this->client->method('httpPost')->willThrowException(new \RuntimeException('api-error'));

        $result = $this->service->addMember('shared-space-1', 'user-1');

        $this->assertFalse($result);
    }

    public function testGetMemberReturnsMemberOnSuccess(): void
    {
        $this->client->expects($this->once())
            ->method('httpGet')
            ->with('/v2/shared-space/members/user-1')
            ->willReturn(['member' =>
                [
                    'userId' => 'member-1',
                    'isAdmin' => true,
                    'isActive' => true,
                    'sharedSpaceName' => 'a-space',
                    'sharedSpaceId' => 'space-1',
                    'createdAt' => '2024-01-01T00:00:00Z'
                ]
            ]);

        $result = $this->service->getMember('user-1');

        $this->assertEquals(
            new SharedSpaceMember()
            ->setUserId('member-1')
            ->setIsAdmin(true)
            ->setIsActive(true)
            ->setSharedSpaceName('a-space')
            ->setSharedSpaceId('space-1')
            ->setCreatedAt(new \DateTime('2024-01-01T00:00:00Z')),
            $result
        );
    }

    public function testGetMemberReturnsNullWhenResponseMissingMemberKey(): void
    {
        $this->client->method('httpGet')->willReturn(['success' => true]);

        $result = $this->service->getMember('user-1');

        $this->assertNull($result);
    }

    public function testGetMemberReturnsNullOnAnyException(): void
    {
        $this->client->method('httpGet')->willThrowException(new \RuntimeException('api-error'));

        $result = $this->service->getMember('user-1');

        $this->assertNull($result);
    }

    public function testUpdateMemberIsAdminReturnsTrueOnSuccess(): void
    {
        $this->client->expects($this->once())
            ->method('httpPatch')
            ->with('/v2/shared-space/members/user-1', ['isAdmin' => true, 'isActive' => true])
            ->willReturn(['success' => true]);

        $result = $this->service->updateMember(new SharedSpaceMember(['userId' => 'user-1']), true, true);

        $this->assertTrue($result);
    }

    public function testUpdateMemberIsAdminReturnsFalseOnAnyException(): void
    {
        $this->client->method('httpPatch')->willThrowException(new \RuntimeException('api-error'));

        $result = $this->service->updateMember(new SharedSpaceMember(['userId' => 'user-1']), true, true);

        $this->assertFalse($result);
    }

    public function testGetInviteReturnsInviteOnSuccess(): void
    {
        $invite = ['id' => 5, 'fullName' => 'John Smith', 'email' => 'john@example.com', 'isExpired' => false];

        $this->client->expects($this->once())
            ->method('httpGet')
            ->with('/v2/shared-space/invites/5')
            ->willReturn(['invite' => $invite]);

        $this->assertSame($invite, $this->service->getInvite('5'));
    }

    public function testGetInviteReturnsNullWhenResponseMissingInviteKey(): void
    {
        $this->client->method('httpGet')->willReturn(['success' => true]);

        $this->assertNull($this->service->getInvite('5'));
    }

    public function testGetInviteReturnsNullOnAnyException(): void
    {
        $this->client->method('httpGet')->willThrowException(new \RuntimeException('api-error'));

        $this->assertNull($this->service->getInvite('5'));
    }

    public function testGetMembersAndInvites(): void
    {
        $this->client->expects($this->once())
            ->method('httpGet')
            ->with('/v2/shared-space/members-and-invites')
            ->willReturn([
                'members' => [['userId' => 'member-1'], ['userId' => 'member-2']],
                'invites' => [['id' => 'invite-1']],
                'name' => 'Example Shared Space',
            ]);

        $result = $this->service->getMembersAndInvites();

        $this->assertEquals([
            'members' => [new SharedSpaceMember(['userId' => 'member-1']), new SharedSpaceMember(['userId' => 'member-2'])],
            'invites' => [['id' => 'invite-1']],
            'name' => 'Example Shared Space',
        ], $result);
    }

    public function testDeleteMember(): void
    {
        $this->client->expects($this->once())
            ->method('httpDelete')
            ->with('/v2/shared-space/members/member-id');

        $this->mailTransport->expects($this->once())
            ->method('send')
            ->with(new MailParameters('you@example.com', SharedSpaceService::EMAIL_DELETE_MEMBER, [
                'sharedSpaceName' => 'Blah',
            ]));

        $result = $this->service->deleteMember(new SharedSpaceMember([
            'userId' => 'member-id',
            'email' => 'you@example.com',
            'sharedSpaceName' => 'Blah',
        ]));
        $this->assertTrue($result);
    }

    public function testDeleteMemberWhenError(): void
    {
        $this->client->expects($this->once())
            ->method('httpDelete')
            ->willThrowException(new \RuntimeException('oops'));

        $result = $this->service->deleteMember(new SharedSpaceMember(['userId' => 'member-id']));
        $this->assertFalse($result);
    }

    public function testInvite(): void
    {
        $user = new User([
            'id' => 1,
            'name' => ['first' => 'Inv', 'last' => 'Ite'],
            'email' => ['address' => 'inv@example.com'],
        ]);

        $this->client->expects($this->once())
            ->method('httpPost')
            ->with('/v2/shared-space/invite', [
                'firstNames' => 'a',
                'lastName' => 'b',
                'email' => 'you@example.com',
                'isAdmin' => true,
            ])
            ->willReturn(['sharedSpaceName' => 'my space', 'inviteCode' => '12341234', 'expires' => '2024-12-11T12:11:10']);

        $this->mailTransport->expects($this->once())
            ->method('send')
            ->with(new MailParameters('you@example.com', SharedSpaceService::EMAIL_INVITE_MEMBER, [
                'inviteeFirstName' => 'a',
                'inviteeEmail' => 'you@example.com',
                'inviterFullName' => 'Inv Ite',
                'inviterEmail' => 'inv@example.com',
                'sharedSpaceName' => 'my space',
                'joiningCode' => '12341234',
                'expiryDate' => '11 December 2024',
            ]));

        $result = $this->service->invite($user, 'a', 'b', 'you@example.com', true);

        $this->assertTrue($result);
    }

    public function testInviteWhenInviteeIsInAnotherSharedSpace(): void
    {
        $user = new User([
            'id' => 1,
            'name' => ['first' => 'Inv', 'last' => 'Ite'],
            'email' => ['address' => 'inv@example.com'],
        ]);

        $this->client->expects($this->once())
            ->method('httpPost')
            ->willReturn([
                'sharedSpaceName' => 'my space',
                'inviteCode' => '12341234',
                'expires' => '2024-12-11T12:11:10',
                'existingSharedSpaceName' => 'other space',
            ]);

        $this->mailTransport->expects($this->once())
            ->method('send')
            ->with(new MailParameters('you@example.com', SharedSpaceService::EMAIL_INVITE_MEMBER_SECOND_SHARED_SPACE, [
                'inviteeFirstName' => 'a',
                'inviteeEmailAddress' => 'you@example.com',
                'inviterFullName' => 'Inv Ite',
                'inviterEmailAddress' => 'inv@example.com',
                'newSharedSpaceName' => 'my space',
                'existingSharedSpaceName' => 'other space',
                'joiningCode' => '12341234',
                'expiryDate' => '11 December 2024',
            ]));

        $result = $this->service->invite($user, 'a', 'b', 'you@example.com', true);

        $this->assertTrue($result);
    }

    public function testJoin(): void
    {
        $this->client->expects($this->once())
            ->method('httpPost')
            ->with('/v2/shared-space/join', [
                'sharedSpaceName' => 'My Space',
                'accessCode' => '1234',
                'email' => 'a@example.com',
            ])
            ->willReturn(['sharedSpaceId' => 'my space']);

        $result = $this->service->join('My Space', '1234', 'a@example.com');

        $this->assertEquals('my space', $result);
    }

    public function testResendInvite(): void
    {
        $user = new User([
            'id' => 1,
            'name' => ['first' => 'Inv', 'last' => 'Ite'],
            'email' => ['address' => 'inv@example.com'],
        ]);

        $this->client->expects($this->once())
            ->method('httpPost')
            ->with('/v2/shared-space/resend-invite/987')
            ->willReturn([
                'sharedSpaceName' => 'my space',
                'inviteCode' => '12341234',
                'expires' => '2024-12-11T12:11:10',
                'firstNames' => 'a',
                'lastName' => 'b',
                'email' => 'you@example.com',
            ]);

        $this->mailTransport->expects($this->once())
            ->method('send')
            ->with(new MailParameters('you@example.com', SharedSpaceService::EMAIL_INVITE_MEMBER, [
                'inviteeFirstName' => 'a',
                'inviteeEmail' => 'you@example.com',
                'inviterFullName' => 'Inv Ite',
                'inviterEmail' => 'inv@example.com',
                'sharedSpaceName' => 'my space',
                'joiningCode' => '12341234',
                'expiryDate' => '11 December 2024',
            ]));

        $result = $this->service->resendInvite($user, '987');

        $this->assertEquals('a b', $result);
    }

    public function testResendInviteWhenInviteeIsInAnotherSharedSpace(): void
    {
        $user = new User([
            'id' => 1,
            'name' => ['first' => 'Inv', 'last' => 'Ite'],
            'email' => ['address' => 'inv@example.com'],
        ]);

        $this->client->expects($this->once())
            ->method('httpPost')
            ->willReturn([
                'sharedSpaceName' => 'my space',
                'inviteCode' => '12341234',
                'expires' => '2024-12-11T12:11:10',
                'firstNames' => 'a',
                'lastName' => 'b',
                'email' => 'you@example.com',
                'existingSharedSpaceName' => 'other space',
            ]);

        $this->mailTransport->expects($this->once())
            ->method('send')
            ->with(new MailParameters('you@example.com', SharedSpaceService::EMAIL_INVITE_MEMBER_SECOND_SHARED_SPACE, [
                'inviteeFirstName' => 'a',
                'inviteeEmailAddress' => 'you@example.com',
                'inviterFullName' => 'Inv Ite',
                'inviterEmailAddress' => 'inv@example.com',
                'newSharedSpaceName' => 'my space',
                'existingSharedSpaceName' => 'other space',
                'joiningCode' => '12341234',
                'expiryDate' => '11 December 2024',
            ]));

        $result = $this->service->resendInvite($user, '987');

        $this->assertEquals('a b', $result);
    }
}
