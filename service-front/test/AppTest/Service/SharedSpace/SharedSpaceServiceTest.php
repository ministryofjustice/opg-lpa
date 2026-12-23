<?php

declare(strict_types=1);

namespace AppTest\Service\SharedSpace;

use App\Service\ApiClient\Client;
use App\Service\Mail\MailParameters;
use App\Service\Mail\Transport\MailTransportInterface;
use App\Service\SharedSpace\SharedSpaceService;
use MakeShared\DataModel\SharedSpace\SharedSpaceMember;
use MakeShared\DataModel\User\User;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class SharedSpaceServiceTest extends TestCase
{
    private Stub&Client $client;
    private Stub&MailTransportInterface $mailTransport;

    protected function setUp(): void
    {
        $this->client = $this->createStub(Client::class);
        $this->mailTransport = $this->createStub(MailTransportInterface::class);
    }

    private function createService(?Client $client = null, ?MailTransportInterface $mailTransport = null): SharedSpaceService
    {
        return new SharedSpaceService(
            $client ?? $this->client,
            $mailTransport ?? $this->mailTransport,
            $this->createStub(LoggerInterface::class),
        );
    }

    public function testCreateReturnsSharedSpaceIdOnSuccess(): void
    {
        $client = $this->createMock(Client::class);
        $client->expects($this->once())
            ->method('httpPost')
            ->with('/v2/shared-space/create', ['name' => 'My family'])
            ->willReturn([
                'sharedSpaceId' => 'shared-space-1',
                'name'          => 'My family',
                'lpasMoved'     => 2,
            ]);

        $result = $this->createService($client)->create('My family');

        $this->assertSame('shared-space-1', $result);
    }

    public function testCreateReturnsNullWhenClientThrows(): void
    {
        $this->client->method('httpPost')->willThrowException(new \RuntimeException('api-error'));

        $result = $this->createService()->create('My family');

        $this->assertNull($result);
    }

    public function testCreateReturnsNullWhenResponseMissingSharedSpaceId(): void
    {
        $this->client->method('httpPost')->willReturn(['name' => 'My family']);

        $result = $this->createService()->create('My family');

        $this->assertNull($result);
    }

    public function testGet(): void
    {
        $client = $this->createMock(Client::class);
        $client->expects($this->once())
            ->method('httpGet')
            ->with('/v2/shared-space')
            ->willReturn(['a' => 'b']);

        $result = $this->createService($client)->get();

        $this->assertEquals(['a' => 'b'], $result);
    }

    public function testGetWhenException(): void
    {
        $this->client->method('httpGet')
            ->willThrowException(new \RuntimeException('err'));

        $result = $this->createService()->get();

        $this->assertNull($result);
    }

    public function testAddMemberReturnsTrueOnSuccess(): void
    {
        $client = $this->createMock(Client::class);
        $client->expects($this->once())
            ->method('httpPost')
            ->with('/v2/shared-space/members', ['sharedSpaceId' => 'shared-space-1', 'userIdToAdd' => 'user-1'])
            ->willReturn(['success' => true]);

        $result = $this->createService($client)->addMember('shared-space-1', 'user-1');

        $this->assertTrue($result);
    }

    public function testAddMemberReturnsFalseOnAnyException(): void
    {
        $this->client->method('httpPost')->willThrowException(new \RuntimeException('api-error'));

        $result = $this->createService()->addMember('shared-space-1', 'user-1');

        $this->assertFalse($result);
    }

    public function testGetMemberReturnsMemberOnSuccess(): void
    {
        $client = $this->createMock(Client::class);
        $client->expects($this->once())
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

        $result = $this->createService($client)->getMember('user-1');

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

        $result = $this->createService()->getMember('user-1');

        $this->assertNull($result);
    }

    public function testGetMemberReturnsNullOnAnyException(): void
    {
        $this->client->method('httpGet')->willThrowException(new \RuntimeException('api-error'));

        $result = $this->createService()->getMember('user-1');

        $this->assertNull($result);
    }

    public function testUpdateMemberIsAdminReturnsTrueOnSuccess(): void
    {
        $client = $this->createMock(Client::class);
        $client->expects($this->once())
            ->method('httpPatch')
            ->with('/v2/shared-space/members/user-1', ['isAdmin' => true, 'isActive' => true])
            ->willReturn(['success' => true]);

        $result = $this->createService($client)->updateMember(new SharedSpaceMember(['userId' => 'user-1']), true, true);

        $this->assertTrue($result);
    }

    public function testUpdateMemberIsAdminReturnsFalseOnAnyException(): void
    {
        $this->client->method('httpPatch')->willThrowException(new \RuntimeException('api-error'));

        $result = $this->createService()->updateMember(new SharedSpaceMember(['userId' => 'user-1']), true, true);

        $this->assertFalse($result);
    }

    public function testGetInviteReturnsInviteOnSuccess(): void
    {
        $client = $this->createMock(Client::class);
        $invite = ['id' => 5, 'fullName' => 'John Smith', 'email' => 'john@example.com', 'isExpired' => false];

        $client->expects($this->once())
            ->method('httpGet')
            ->with('/v2/shared-space/invites/5')
            ->willReturn(['invite' => $invite]);

        $this->assertSame($invite, $this->createService($client)->getInvite('5'));
    }

    public function testGetInviteReturnsNullWhenResponseMissingInviteKey(): void
    {
        $this->client->method('httpGet')->willReturn(['success' => true]);

        $this->assertNull($this->createService()->getInvite('5'));
    }

    public function testGetInviteReturnsNullOnAnyException(): void
    {
        $this->client->method('httpGet')->willThrowException(new \RuntimeException('api-error'));

        $this->assertNull($this->createService()->getInvite('5'));
    }

    public function testGetMembersAndInvites(): void
    {
        $client = $this->createMock(Client::class);
        $client->expects($this->once())
            ->method('httpGet')
            ->with('/v2/shared-space/members-and-invites')
            ->willReturn([
                'members' => [['userId' => 'member-1'], ['userId' => 'member-2']],
                'invites' => [['id' => 'invite-1']],
                'name' => 'Example Shared Space',
            ]);

        $result = $this->createService($client)->getMembersAndInvites();

        $this->assertEquals([
            'members' => [new SharedSpaceMember(['userId' => 'member-1']), new SharedSpaceMember(['userId' => 'member-2'])],
            'invites' => [['id' => 'invite-1']],
            'name' => 'Example Shared Space',
        ], $result);
    }

    public function testDeleteMember(): void
    {
        $client = $this->createMock(Client::class);
        $mailTransport = $this->createMock(MailTransportInterface::class);
        $client->expects($this->once())
            ->method('httpDelete')
            ->with('/v2/shared-space/members/member-id');

        $mailTransport->expects($this->once())
            ->method('send')
            ->with(new MailParameters('you@example.com', SharedSpaceService::EMAIL_DELETE_MEMBER, [
                'sharedSpaceName' => 'Blah',
            ]));

        $result = $this->createService($client, $mailTransport)->deleteMember(new SharedSpaceMember([
            'userId' => 'member-id',
            'email' => 'you@example.com',
            'sharedSpaceName' => 'Blah',
        ]));
        $this->assertTrue($result);
    }

    public function testDeleteMemberWhenError(): void
    {
        $client = $this->createMock(Client::class);
        $client->expects($this->once())
            ->method('httpDelete')
            ->willThrowException(new \RuntimeException('oops'));

        $result = $this->createService($client)->deleteMember(new SharedSpaceMember(['userId' => 'member-id']));
        $this->assertFalse($result);
    }

    public function testInvite(): void
    {
        $client = $this->createMock(Client::class);
        $mailTransport = $this->createMock(MailTransportInterface::class);
        $user = new User([
            'id' => 1,
            'name' => ['first' => 'Inv', 'last' => 'Ite'],
            'email' => ['address' => 'inv@example.com'],
        ]);

        $client->expects($this->once())
            ->method('httpPost')
            ->with('/v2/shared-space/invite', [
                'firstNames' => 'a',
                'lastName' => 'b',
                'email' => 'you@example.com',
                'isAdmin' => true,
            ])
            ->willReturn(['sharedSpaceName' => 'my space', 'inviteCode' => '12341234', 'expires' => '2024-12-11T12:11:10']);

        $mailTransport->expects($this->once())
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

        $result = $this->createService($client, $mailTransport)->invite($user, 'a', 'b', 'you@example.com', true);

        $this->assertTrue($result);
    }

    public function testInviteWhenInviteeIsInAnotherSharedSpace(): void
    {
        $client = $this->createMock(Client::class);
        $mailTransport = $this->createMock(MailTransportInterface::class);
        $user = new User([
            'id' => 1,
            'name' => ['first' => 'Inv', 'last' => 'Ite'],
            'email' => ['address' => 'inv@example.com'],
        ]);

        $client->expects($this->once())
            ->method('httpPost')
            ->willReturn([
                'sharedSpaceName' => 'my space',
                'inviteCode' => '12341234',
                'expires' => '2024-12-11T12:11:10',
                'existingSharedSpaceName' => 'other space',
            ]);

        $mailTransport->expects($this->once())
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

        $result = $this->createService($client, $mailTransport)->invite($user, 'a', 'b', 'you@example.com', true);

        $this->assertTrue($result);
    }

    public function testJoin(): void
    {
        $client = $this->createMock(Client::class);
        $client->expects($this->once())
            ->method('httpPost')
            ->with('/v2/shared-space/join', [
                'sharedSpaceName' => 'My Space',
                'accessCode' => '1234',
                'email' => 'a@example.com',
            ])
            ->willReturn(['sharedSpaceId' => 'my space']);

        $result = $this->createService($client)->join('My Space', '1234', 'a@example.com');

        $this->assertSame('my space', $result);
    }

    public function testResendInvite(): void
    {
        $client = $this->createMock(Client::class);
        $mailTransport = $this->createMock(MailTransportInterface::class);
        $user = new User([
            'id' => 1,
            'name' => ['first' => 'Inv', 'last' => 'Ite'],
            'email' => ['address' => 'inv@example.com'],
        ]);

        $client->expects($this->once())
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

        $mailTransport->expects($this->once())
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

        $result = $this->createService($client, $mailTransport)->resendInvite($user, '987');

        $this->assertSame('a b', $result);
    }

    public function testResendInviteWhenInviteeIsInAnotherSharedSpace(): void
    {
        $client = $this->createMock(Client::class);
        $mailTransport = $this->createMock(MailTransportInterface::class);
        $user = new User([
            'id' => 1,
            'name' => ['first' => 'Inv', 'last' => 'Ite'],
            'email' => ['address' => 'inv@example.com'],
        ]);

        $client->expects($this->once())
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

        $mailTransport->expects($this->once())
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

        $result = $this->createService($client, $mailTransport)->resendInvite($user, '987');

        $this->assertSame('a b', $result);
    }
}
