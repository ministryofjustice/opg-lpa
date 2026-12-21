<?php

namespace ApplicationTest\Model\DataAccess\Postgres;

use ApplicationTest\Helpers;
use Application\Library\MillisecondDateTime;
use Application\Model\DataAccess\Postgres\DbWrapper;
use Application\Model\DataAccess\Postgres\SharedSpaceData;
use Application\Model\DataAccess\Postgres\UserData;
use Application\Model\Entity\MemberInvite;
use Application\Model\Service\SharedSpace\InviteExpiredException;
use Application\Model\Service\SharedSpace\InviteNotFoundException;
use Application\Model\Service\SharedSpace\InviteNotMatchedException;
use Application\Model\Service\SharedSpace\MemberNotInSharedSpaceException;
use DateTime;
use Laminas\Db\Adapter\Driver\Pdo\Result;
use Laminas\Db\Adapter\Driver\ResultInterface;
use Laminas\Db\Adapter\Driver\StatementInterface;
use Laminas\Db\Adapter\Exception\InvalidQueryException;
use Laminas\Db\Sql\Delete;
use Laminas\Db\Sql\Expression;
use Laminas\Db\Sql\Insert;
use Laminas\Db\Sql\Predicate\Predicate;
use Laminas\Db\Sql\Select;
use Laminas\Db\Sql\Sql;
use Laminas\Db\Sql\Update;
use MakeShared\DataModel\SharedSpace\SharedSpaceMember;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryTestCase;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;

class SharedSpaceDataTest extends MockeryTestCase
{
    public function testCreate(): void
    {
        $id = 'shared-space-1';

        $details = [
            'name'         => 'My Space',
            'created'      => new MillisecondDateTime(),
            'last_updated' => new MillisecondDateTime(),
        ];

        // mocks
        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $sqlMock = Mockery::mock(Sql::class);
        $insertMock = Mockery::mock(Insert::class);
        $statementMock = Mockery::mock(StatementInterface::class);

        // expectations
        $dbWrapperMock->shouldReceive('createSql')->andReturn($sqlMock);
        $sqlMock->shouldReceive('insert')
            ->with(SharedSpaceData::SHARED_SPACE)
            ->andReturn($insertMock);

        $insertMock->shouldReceive('values')
            ->with([
                'id'      => $id,
                'name'    => $details['name'],
                'created' => $details['created']->format(DbWrapper::TIME_FORMAT),
                'updated' => $details['last_updated']->format(DbWrapper::TIME_FORMAT),
            ])
            ->andReturn($insertMock);

        $sqlMock->shouldReceive('prepareStatementForSqlObject')
            ->with($insertMock)
            ->andReturn($statementMock);

        $statementMock->shouldReceive('execute');

        // test method
        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $actual = $sharedSpaceData->create($id, $details);

        // assertions
        $this->assertTrue($actual);
    }

    public function testCreateRethrowsInvalidQueryException(): void
    {
        $id = 'shared-space-1';

        $details = [
            'name'         => 'My Space',
            'created'      => new MillisecondDateTime(),
            'last_updated' => new MillisecondDateTime(),
        ];

        // mocks
        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $sqlMock = Mockery::mock(Sql::class);
        $insertMock = Mockery::mock(Insert::class);
        $statementMock = Mockery::mock(StatementInterface::class);

        // expectations
        $dbWrapperMock->shouldReceive('createSql')->andReturn($sqlMock);
        $sqlMock->shouldReceive('insert')->andReturn($insertMock);
        $insertMock->shouldReceive('values')->andReturn($insertMock);

        $sqlMock->shouldReceive('prepareStatementForSqlObject')
            ->with($insertMock)
            ->andReturn($statementMock);

        $statementMock->shouldReceive('execute')->andThrow(
            new InvalidQueryException(
                'something wrong',
                1,
                new PDOException('unique constraint violation', 23505),
            )
        );

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);

        $this->expectException(InvalidQueryException::class);

        $sharedSpaceData->create($id, $details);
    }

    public function testAddMember(): void
    {
        $sharedSpaceId = 'shared-space-1';
        $userId = 'user-1';

        // mocks
        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $sqlMock = Mockery::mock(Sql::class);
        $insertMock = Mockery::mock(Insert::class);
        $statementMock = Mockery::mock(StatementInterface::class);

        // expectations
        $dbWrapperMock->shouldReceive('createSql')->andReturn($sqlMock);
        $sqlMock->shouldReceive('insert')
            ->with(SharedSpaceData::SHARED_SPACE_MEMBERS)
            ->andReturn($insertMock);

        $insertMock->shouldReceive('values')
            ->with(Mockery::on(function ($data) use ($sharedSpaceId, $userId) {
                return $data['sharedSpaceId'] === $sharedSpaceId
                    && $data['userId'] === $userId
                    && Helpers::isGmDateString($data['created']);
            }))
            ->andReturn($insertMock);

        $sqlMock->shouldReceive('prepareStatementForSqlObject')
            ->with($insertMock)
            ->andReturn($statementMock);

        $statementMock->shouldReceive('execute');

        // test method
        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $actual = $sharedSpaceData->addMember($sharedSpaceId, $userId);

        // assertions
        $this->assertTrue($actual);
    }

    public function testAddMemberRethrowsInvalidQueryException(): void
    {
        $sharedSpaceId = 'shared-space-1';
        $userId = 'user-1';

        // mocks
        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $sqlMock = Mockery::mock(Sql::class);
        $insertMock = Mockery::mock(Insert::class);
        $statementMock = Mockery::mock(StatementInterface::class);

        // expectations
        $dbWrapperMock->shouldReceive('createSql')->andReturn($sqlMock);
        $sqlMock->shouldReceive('insert')->andReturn($insertMock);
        $insertMock->shouldReceive('values')->andReturn($insertMock);

        $sqlMock->shouldReceive('prepareStatementForSqlObject')
            ->with($insertMock)
            ->andReturn($statementMock);

        $statementMock->shouldReceive('execute')->andThrow(
            new InvalidQueryException(
                'something wrong',
                1,
                new PDOException('unique constraint violation', 23505),
            )
        );

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);

        $this->expectException(InvalidQueryException::class);

        $sharedSpaceData->addMember($sharedSpaceId, $userId);
    }

    public function testGetSharedSpace(): void
    {
        $sharedSpaceId = 'shared-space-1';

        $resultMock = Mockery::mock(Result::class);
        $resultMock->shouldReceive('isQueryResult')->andReturn(true);
        $resultMock->shouldReceive('count')->andReturn(1);
        $resultMock->shouldReceive('current')->andReturn([
            'id' => $sharedSpaceId,
            'name' => 'My space',
        ]);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('select')
            ->with(
                SharedSpaceData::SHARED_SPACE,
                ['id' => $sharedSpaceId],
                ['limit' => 1]
            )
            ->andReturn($resultMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $actual = $sharedSpaceData->getSharedSpace($sharedSpaceId);

        $this->assertEquals('My space', $actual);
    }

    public static function noResultsProvider(): array
    {
        return [
            [false, -1],
            [true, 0],
        ];
    }

    #[DataProvider('noResultsProvider')]
    public function testGetSharedSpaceWhenNoResults(bool $isQueryResult, int $count): void
    {
        $sharedSpaceId = 'shared-space-1';

        $resultMock = Mockery::mock(Result::class);
        $resultMock->shouldReceive('isQueryResult')->andReturn($isQueryResult);
        $resultMock->shouldReceive('count')->andReturn($count);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('select')
            ->with(
                SharedSpaceData::SHARED_SPACE,
                ['id' => $sharedSpaceId],
                ['limit' => 1]
            )
            ->andReturn($resultMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $actual = $sharedSpaceData->getSharedSpace($sharedSpaceId);

        $this->assertNull($actual);
    }

    public static function getSharedSpaceIdForUserDataProvider(): array
    {
        return [
            [['isQueryResult' => false, 'count' => -1]],
            [['isQueryResult' => true, 'count' => 0]],
            [['isQueryResult' => true, 'count' => 1]],
        ];
    }

    #[DataProvider('getSharedSpaceIdForUserDataProvider')]
    public function testGetSharedSpaceIdForUser($data): void
    {
        $userId = 'user-1';
        $sharedSpaceId = 'shared-space-1';

        $isQueryResult = $data['isQueryResult'];
        $count = $data['count'];

        // mocks
        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $resultMock = Mockery::mock(Result::class);

        $resultMock->shouldReceive('isQueryResult')->andReturn($isQueryResult);
        $resultMock->shouldReceive('count')->andReturn($count);

        if ($isQueryResult && $count === 1) {
            $resultMock->shouldReceive('current')->andReturn(['sharedSpaceId' => $sharedSpaceId]);
        }

        // expectations
        $dbWrapperMock->shouldReceive('select')
            ->with(
                SharedSpaceData::SHARED_SPACE_MEMBERS,
                ['userId' => $userId],
                ['columns' => ['sharedSpaceId'], 'limit' => 1]
            )
            ->andReturn($resultMock);

        // test method
        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $actual = $sharedSpaceData->getSharedSpaceIdForUser($userId);

        // assertions
        $expected = ($isQueryResult && $count === 1) ? $sharedSpaceId : null;
        $this->assertSame($expected, $actual);
    }

    public function testCountMembers(): void
    {
        $sharedSpaceId = 'shared-space-1';

        $resultMock = Mockery::mock(Result::class);
        $resultMock->shouldReceive('isQueryResult')->andReturn(true);
        $resultMock->shouldReceive('count')->andReturn(3);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('select')
            ->with(
                SharedSpaceData::SHARED_SPACE_MEMBERS,
                ['sharedSpaceId' => $sharedSpaceId],
                ['columns' => ['id']]
            )
            ->andReturn($resultMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $actual = $sharedSpaceData->countMembers($sharedSpaceId);

        $this->assertSame(3, $actual);
    }

    public function testCountMembersWhenNotQueryResult(): void
    {
        $sharedSpaceId = 'shared-space-1';

        $resultMock = Mockery::mock(Result::class);
        $resultMock->shouldReceive('isQueryResult')->andReturn(false);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('select')
            ->with(
                SharedSpaceData::SHARED_SPACE_MEMBERS,
                ['sharedSpaceId' => $sharedSpaceId],
                ['columns' => ['id']]
            )
            ->andReturn($resultMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $actual = $sharedSpaceData->countMembers($sharedSpaceId);

        $this->assertSame(0, $actual);
    }

    public function testHasOtherAdmin(): void
    {
        $sharedSpaceId = 'shared-space-1';

        $resultMock = Mockery::mock(Result::class);
        $resultMock->shouldReceive('isQueryResult')->andReturn(true);
        $resultMock->shouldReceive('count')->andReturn(1);

        $selectMock = Mockery::mock(Select::class);
        $selectMock->shouldReceive('where')->andReturnSelf();
        $selectMock->shouldReceive('columns')->andReturnSelf();
        $selectMock->shouldReceive('limit')->andReturnSelf();

        $statementMock = Mockery::mock(Statement::class);
        $statementMock->shouldReceive('execute')->andReturn($resultMock);

        $sqlMock = Mockery::mock(Sql::class);
        $sqlMock->shouldReceive('select')->with(SharedSpaceData::SHARED_SPACE_MEMBERS)->andReturn($selectMock);
        $sqlMock->shouldReceive('prepareStatementForSqlObject')->with($selectMock)->andReturn($statementMock);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('createSql')->andReturn($sqlMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $actual = $sharedSpaceData->hasOtherAdmin($sharedSpaceId, 'user-id');

        $this->assertTrue($actual);
    }

    public function testGetMember(): void
    {
        $sharedSpaceId = 'shared-space-1';
        $memberUserId = 'user-1';

        $row = [
            'name'            => 'My Space',
            'userId'          => $memberUserId,
            'first_name'      => 'Jane',
            'last_name'       => 'Doe',
            'title'           => 'Mrs',
            'isAdmin'         => true,
            'isActive'        => true,
            'created'         => '2024-01-01T00:00:00.000Z',
            'last_login'      => '2024-01-02T00:00:00.000Z',
            'one_login_email' => 'jane@example.com',
            'identity'        => 'jane@example.com',
        ];

        $resultMock = Mockery::mock(Result::class);
        $resultMock->shouldReceive('isQueryResult')->andReturn(true);
        $resultMock->shouldReceive('count')->andReturn(1);
        $resultMock->shouldReceive('current')->andReturn($row);

        $selectMock = Mockery::mock(Select::class);
        $selectMock->shouldReceive('from')->with(['members' => SharedSpaceData::SHARED_SPACE_MEMBERS])->andReturn($selectMock);
        $selectMock->shouldReceive('join')->andReturn($selectMock);
        $selectMock->shouldReceive('where')->with(['sharedSpaceId' => $sharedSpaceId, 'userId' => $memberUserId])->andReturn($selectMock);
        $selectMock->shouldReceive('columns')->with(['id', 'userId', 'isAdmin', 'isActive', 'created'])->andReturn($selectMock);
        $selectMock->shouldReceive('limit')->with(1)->andReturn($selectMock);

        $statementMock = Mockery::mock(StatementInterface::class);
        $statementMock->shouldReceive('getSql')->andReturn('SQL');
        $statementMock->shouldReceive('execute')->andReturn($resultMock);

        $sqlMock = Mockery::mock(Sql::class);
        $sqlMock->shouldReceive('select')->andReturn($selectMock);
        $sqlMock->shouldReceive('prepareStatementForSqlObject')->with($selectMock)->andReturn($statementMock);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('createSql')->andReturn($sqlMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $actual = $sharedSpaceData->getMember($sharedSpaceId, $memberUserId);

        $expected = new SharedSpaceMember([
            'sharedSpaceName' => $row['name'],
            'sharedSpaceId'   => $sharedSpaceId,
            'userId'          => $row['userId'],
            'name'            => ['first' => 'Jane', 'last' => 'Doe', 'title' => 'Mrs'],
            'isAdmin'         => true,
            'isActive'        => true,
            'createdAt'       => $row['created'],
            'lastLoginAt'     => $row['last_login'],
            'email'           => $row['one_login_email'],
        ]);

        $this->assertEquals($expected, $actual);
    }

    #[DataProvider('noResultsProvider')]
    public function testGetMemberWhenNoResults(bool $isQueryResult, int $count): void
    {
        $sharedSpaceId = 'shared-space-1';
        $memberUserId = 'user-1';

        $resultMock = Mockery::mock(Result::class);
        $resultMock->shouldReceive('isQueryResult')->andReturn($isQueryResult);
        $resultMock->shouldReceive('count')->andReturn($count);

        $selectMock = Mockery::mock(Select::class);
        $selectMock->shouldReceive('from')->andReturn($selectMock);
        $selectMock->shouldReceive('join')->andReturn($selectMock);
        $selectMock->shouldReceive('where')->andReturn($selectMock);
        $selectMock->shouldReceive('columns')->andReturn($selectMock);
        $selectMock->shouldReceive('limit')->andReturn($selectMock);

        $statementMock = Mockery::mock(StatementInterface::class);
        $statementMock->shouldReceive('getSql')->andReturn('SQL');
        $statementMock->shouldReceive('execute')->andReturn($resultMock);

        $sqlMock = Mockery::mock(Sql::class);
        $sqlMock->shouldReceive('select')->andReturn($selectMock);
        $sqlMock->shouldReceive('prepareStatementForSqlObject')->andReturn($statementMock);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('createSql')->andReturn($sqlMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $actual = $sharedSpaceData->getMember($sharedSpaceId, $memberUserId);

        $this->assertNull($actual);
    }

    public function testGetMemberRethrowsInvalidQueryException(): void
    {
        $sharedSpaceId = 'shared-space-1';
        $memberUserId = 'user-1';

        $selectMock = Mockery::mock(Select::class);
        $selectMock->shouldReceive('from')->andReturn($selectMock);
        $selectMock->shouldReceive('join')->andReturn($selectMock);
        $selectMock->shouldReceive('where')->andReturn($selectMock);
        $selectMock->shouldReceive('columns')->andReturn($selectMock);
        $selectMock->shouldReceive('limit')->andReturn($selectMock);

        $statementMock = Mockery::mock(StatementInterface::class);
        $statementMock->shouldReceive('getSql')->andReturn('SQL');
        $statementMock->shouldReceive('execute')->andThrow(
            new InvalidQueryException('something wrong', 1, new PDOException('unique constraint violation', 23505))
        );

        $sqlMock = Mockery::mock(Sql::class);
        $sqlMock->shouldReceive('select')->andReturn($selectMock);
        $sqlMock->shouldReceive('prepareStatementForSqlObject')->andReturn($statementMock);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('createSql')->andReturn($sqlMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);

        $this->expectException(InvalidQueryException::class);

        $sharedSpaceData->getMember($sharedSpaceId, $memberUserId);
    }

    public function testGetMembers(): void
    {
        $sharedSpaceId = 'shared-space-1';

        $row = [
            'name'            => 'My Space',
            'userId'          => 'user-1',
            'first_name'      => 'Jane',
            'last_name'       => 'Doe',
            'title'           => 'Mrs',
            'isAdmin'         => false,
            'isActive'        => true,
            'created'         => '2024-01-01T00:00:00.000Z',
            'last_login'      => '2024-01-02T00:00:00.000Z',
            'one_login_email' => 'jane@example.com',
            'identity'        => 'jane@example.com',
        ];

        $resultMock = Mockery::mock(Result::class);
        $resultMock->shouldReceive('rewind');
        $resultMock->shouldReceive('valid')->andReturnValues([true, false]);
        $resultMock->shouldReceive('current')->andReturn($row);
        $resultMock->shouldReceive('key')->andReturn(0);
        $resultMock->shouldReceive('next');

        $selectMock = Mockery::mock(Select::class);
        $selectMock->shouldReceive('from')->with(['members' => SharedSpaceData::SHARED_SPACE_MEMBERS])->andReturn($selectMock);
        $selectMock->shouldReceive('join')->andReturn($selectMock);
        $selectMock->shouldReceive('where')->with(['sharedSpaceId' => $sharedSpaceId])->andReturn($selectMock);
        $selectMock->shouldReceive('columns')->with(['id', 'userId', 'isAdmin', 'isActive', 'created'])->andReturn($selectMock);

        $statementMock = Mockery::mock(StatementInterface::class);
        $statementMock->shouldReceive('getSql')->andReturn('SQL');
        $statementMock->shouldReceive('execute')->andReturn($resultMock);

        $sqlMock = Mockery::mock(Sql::class);
        $sqlMock->shouldReceive('select')->andReturn($selectMock);
        $sqlMock->shouldReceive('prepareStatementForSqlObject')->with($selectMock)->andReturn($statementMock);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('createSql')->andReturn($sqlMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $actual = $sharedSpaceData->getMembers($sharedSpaceId);

        $expected = new SharedSpaceMember([
            'sharedSpaceName' => $row['name'],
            'sharedSpaceId'   => $sharedSpaceId,
            'userId'          => $row['userId'],
            'name'            => ['first' => 'Jane', 'last' => 'Doe', 'title' => 'Mrs'],
            'isAdmin'         => false,
            'isActive'        => true,
            'createdAt'       => $row['created'],
            'lastLoginAt'     => $row['last_login'],
            'email'           => $row['one_login_email'],
        ]);

        $this->assertEquals([$expected], $actual);
    }

    public function testGetMembersWhenNoResults(): void
    {
        $sharedSpaceId = 'shared-space-1';

        $resultMock = Mockery::mock(Result::class);
        $resultMock->shouldReceive('rewind');
        $resultMock->shouldReceive('valid')->andReturn(false);

        $selectMock = Mockery::mock(Select::class);
        $selectMock->shouldReceive('from')->andReturn($selectMock);
        $selectMock->shouldReceive('join')->andReturn($selectMock);
        $selectMock->shouldReceive('where')->andReturn($selectMock);
        $selectMock->shouldReceive('columns')->andReturn($selectMock);

        $statementMock = Mockery::mock(StatementInterface::class);
        $statementMock->shouldReceive('getSql')->andReturn('SQL');
        $statementMock->shouldReceive('execute')->andReturn($resultMock);

        $sqlMock = Mockery::mock(Sql::class);
        $sqlMock->shouldReceive('select')->andReturn($selectMock);
        $sqlMock->shouldReceive('prepareStatementForSqlObject')->andReturn($statementMock);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('createSql')->andReturn($sqlMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $actual = $sharedSpaceData->getMembers($sharedSpaceId);

        $this->assertEmpty($actual);
    }

    public function testGetMembersRethrowsInvalidQueryException(): void
    {
        $sharedSpaceId = 'shared-space-1';

        $selectMock = Mockery::mock(Select::class);
        $selectMock->shouldReceive('from')->andReturn($selectMock);
        $selectMock->shouldReceive('join')->andReturn($selectMock);
        $selectMock->shouldReceive('where')->andReturn($selectMock);
        $selectMock->shouldReceive('columns')->andReturn($selectMock);

        $statementMock = Mockery::mock(StatementInterface::class);
        $statementMock->shouldReceive('getSql')->andReturn('SQL');
        $statementMock->shouldReceive('execute')->andThrow(
            new InvalidQueryException('something wrong', 1, new PDOException('unique constraint violation', 23505))
        );

        $sqlMock = Mockery::mock(Sql::class);
        $sqlMock->shouldReceive('select')->andReturn($selectMock);
        $sqlMock->shouldReceive('prepareStatementForSqlObject')->andReturn($statementMock);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('createSql')->andReturn($sqlMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);

        $this->expectException(InvalidQueryException::class);

        $sharedSpaceData->getMembers($sharedSpaceId);
    }

    public static function isAdminDataProvider(): array
    {
        return [
            [['isQueryResult' => false, 'count' => -1, 'isAdmin' => null]],
            [['isQueryResult' => true, 'count' => 0, 'isAdmin' => null]],
            [['isQueryResult' => true, 'count' => 1, 'isAdmin' => true]],
            [['isQueryResult' => true, 'count' => 1, 'isAdmin' => false]],
        ];
    }

    #[DataProvider('isAdminDataProvider')]
    public function testIsAdmin($data): void
    {
        $userId = 'user-1';
        $sharedSpaceId = 'shared-space-1';

        $isQueryResult = $data['isQueryResult'];
        $count = $data['count'];
        $isAdmin = $data['isAdmin'];

        // mocks
        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $resultMock = Mockery::mock(Result::class);

        $resultMock->shouldReceive('isQueryResult')->andReturn($isQueryResult);
        $resultMock->shouldReceive('count')->andReturn($count);

        if ($isQueryResult && $count === 1) {
            $resultMock->shouldReceive('current')->andReturn(['isAdmin' => $isAdmin]);
        }

        // expectations
        $dbWrapperMock->shouldReceive('select')
            ->with(
                SharedSpaceData::SHARED_SPACE_MEMBERS,
                ['sharedSpaceId' => $sharedSpaceId, 'userId' => $userId],
                ['columns' => ['isAdmin'], 'limit' => 1]
            )
            ->andReturn($resultMock);

        // test method
        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $actual = $sharedSpaceData->isAdmin($sharedSpaceId, $userId);

        // assertions
        $expected = ($isQueryResult && $count === 1) ? $isAdmin : false;
        $this->assertSame($expected, $actual);
    }

    #[DoesNotPerformAssertions]
    public function testUpdateMemberIsAdmin(): void
    {
        $sharedSpaceId = 'shared-space-1';
        $userId = 'user-1';

        // mocks
        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $sqlMock = Mockery::mock(Sql::class);
        $updateMock = Mockery::mock(Update::class);
        $statementMock = Mockery::mock(StatementInterface::class);
        $resultMock = Mockery::mock(Result::class);

        // expectations
        $dbWrapperMock->shouldReceive('createSql')->andReturn($sqlMock);
        $sqlMock->shouldReceive('update')
            ->with(SharedSpaceData::SHARED_SPACE_MEMBERS)
            ->andReturn($updateMock);

        $updateMock->shouldReceive('where')
            ->with(['sharedSpaceId' => $sharedSpaceId, 'userId' => $userId])
            ->andReturn($updateMock);

        $updateMock->shouldReceive('set')
            ->with(['isAdmin' => true, 'isActive' => true])
            ->andReturn($updateMock);

        $sqlMock->shouldReceive('prepareStatementForSqlObject')
            ->with($updateMock)
            ->andReturn($statementMock);

        $statementMock->shouldReceive('execute')->andReturn($resultMock);
        $resultMock->shouldReceive('getAffectedRows')->andReturn(1);

        // test method
        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $sharedSpaceData->updateMember($sharedSpaceId, $userId, true, true);
    }

    public function testUpdateMemberIsAdminThrowsWhenNoMatchingRow(): void
    {
        $sharedSpaceId = 'shared-space-1';
        $userId = 'user-1';

        // mocks
        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $sqlMock = Mockery::mock(Sql::class);
        $updateMock = Mockery::mock(Update::class);
        $statementMock = Mockery::mock(StatementInterface::class);
        $resultMock = Mockery::mock(Result::class);

        $dbWrapperMock->shouldReceive('createSql')->andReturn($sqlMock);
        $sqlMock->shouldReceive('update')->andReturn($updateMock);
        $updateMock->shouldReceive('where')->andReturn($updateMock);
        $updateMock->shouldReceive('set')->andReturn($updateMock);
        $sqlMock->shouldReceive('prepareStatementForSqlObject')->andReturn($statementMock);
        $statementMock->shouldReceive('execute')->andReturn($resultMock);
        $resultMock->shouldReceive('getAffectedRows')->andReturn(0);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);

        $this->expectException(MemberNotInSharedSpaceException::class);

        $sharedSpaceData->updateMember($sharedSpaceId, $userId, true, true);
    }

    public function testUpdateMemberIsAdminRethrowsInvalidQueryException(): void
    {
        $sharedSpaceId = 'shared-space-1';
        $userId = 'user-1';

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $sqlMock = Mockery::mock(Sql::class);
        $updateMock = Mockery::mock(Update::class);
        $statementMock = Mockery::mock(StatementInterface::class);

        $dbWrapperMock->shouldReceive('createSql')->andReturn($sqlMock);
        $sqlMock->shouldReceive('update')->andReturn($updateMock);
        $updateMock->shouldReceive('where')->andReturn($updateMock);
        $updateMock->shouldReceive('set')->andReturn($updateMock);
        $sqlMock->shouldReceive('prepareStatementForSqlObject')->andReturn($statementMock);

        $statementMock->shouldReceive('execute')->andThrow(
            new InvalidQueryException(
                'something wrong',
                1,
                new PDOException('unique constraint violation', 23505),
            )
        );

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);

        $this->expectException(InvalidQueryException::class);

        $sharedSpaceData->updateMember($sharedSpaceId, $userId, true, true);
    }

    #[DoesNotPerformAssertions]
    public function testDeleteMember(): void
    {
        $sharedSpaceId = 'space-id';
        $userId = 'user-id';

        $deleteMock = Mockery::mock(Delete::class);
        $deleteMock->shouldReceive('where')
            ->with(['sharedSpaceId' => $sharedSpaceId, 'userId' => $userId])
            ->andReturn($deleteMock);

        $resultMock = Mockery::mock(ResultInterface::class);
        $resultMock->shouldReceive('getAffectedRows')
            ->andReturn(1);

        $statementMock = Mockery::mock(StatementInterface::class);
        $statementMock->shouldReceive('execute')
            ->andReturn($resultMock);

        $sqlMock = Mockery::mock(Sql::class);
        $sqlMock->shouldReceive('delete')
            ->with(SharedSpaceData::SHARED_SPACE_MEMBERS)
            ->andReturn($deleteMock);
        $sqlMock->shouldReceive('prepareStatementForSqlObject')
            ->with($deleteMock)
            ->andReturn($statementMock);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('createSql')->andReturn($sqlMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $sharedSpaceData->deleteMember($sharedSpaceId, $userId);
    }

    public function testDeleteMemberWhenNothingDeleted(): void
    {
        $sharedSpaceId = 'space-id';
        $userId = 'user-id';

        $deleteMock = Mockery::mock(Delete::class);
        $deleteMock->shouldReceive('where')
            ->andReturn($deleteMock);

        $resultMock = Mockery::mock(ResultInterface::class);
        $resultMock->shouldReceive('getAffectedRows')
            ->andReturn(0);

        $statementMock = Mockery::mock(StatementInterface::class);
        $statementMock->shouldReceive('execute')
            ->andReturn($resultMock);

        $sqlMock = Mockery::mock(Sql::class);
        $sqlMock->shouldReceive('delete')
            ->andReturn($deleteMock);
        $sqlMock->shouldReceive('prepareStatementForSqlObject')
            ->andReturn($statementMock);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('createSql')->andReturn($sqlMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);

        $this->expectException(MemberNotInSharedSpaceException::class);
        $sharedSpaceData->deleteMember($sharedSpaceId, $userId);
    }

    public function testGetInvite(): void
    {
        $sharedSpaceName = 'My \'\'\'""" Space';
        $invite = new MemberInvite(
            1,
            'my user',
            'my space',
            'first',
            'last',
            'email@example.com',
            true,
            '12341234',
            new DateTime(),
            new DateTime('+7 days'),
        );

        $resultMock = Mockery::mock(Result::class);
        $resultMock->shouldReceive('isQueryResult')->andReturn(true);
        $resultMock->shouldReceive('rewind');
        $resultMock->shouldReceive('count')->andReturn(1);
        $resultMock->shouldReceive('valid')->andReturn(true, false);
        $resultMock->shouldReceive('key')->andReturn(0);
        $resultMock->shouldReceive('next');
        $resultMock->shouldReceive('current')->andReturn([
            'id' => 1,
            'invitedBy' => $invite->userId,
            'sharedSpaceId' => $invite->sharedSpaceId,
            'name' => 'My ‘\'’“"” Space',
            'firstNames' => $invite->firstNames,
            'lastName' => $invite->lastName,
            'email' => $invite->email,
            'isAdmin' => $invite->isAdmin,
            'code' => $invite->code,
            'created' => $invite->created->format(DbWrapper::TIME_FORMAT),
            'expires' => $invite->expires->format(DbWrapper::TIME_FORMAT),
        ]);

        $dbWrapperMock = $this->mockGetInvite($invite->email, $resultMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $actual = $sharedSpaceData->getInvite($invite->code, $sharedSpaceName, $invite->email);

        $this->assertEquals($invite, $actual);
    }

    public static function getInviteProvider(): array
    {
        $expiredInvite = new MemberInvite(
            6,
            'my user',
            'my space',
            'first',
            'last',
            'email@example.com',
            true,
            '12341234',
            new DateTime(),
            new DateTime('-1 seconds'),
        );

        $expiredNonMatchingInvite = new MemberInvite(
            7,
            'my user',
            'my space',
            'first',
            'last',
            'email@example.com',
            true,
            '1234123X',
            new DateTime(),
            new DateTime('-1 seconds'),
        );

        $deletedInvite = new MemberInvite(
            8,
            'my user',
            'my space',
            'first',
            'last',
            'email@example.com',
            true,
            '12341234',
            new DateTime('-30 days'),
            new DateTime('-1 seconds'),
        );

        $deletedNonMatchingInvite = new MemberInvite(
            9,
            'my user',
            'my space',
            'first',
            'last',
            'email@example.com',
            true,
            '1234123X',
            new DateTime('-30 days'),
            new DateTime('-1 seconds'),
        );

        $nonMatchingInvite = new MemberInvite(
            10,
            'my user',
            'my space',
            'first',
            'last',
            'email@example.com',
            true,
            '1234123X',
            new DateTime('-29 days'),
            new DateTime('+1 days'),
        );

        return [
            'single expired' => [[$expiredInvite], InviteExpiredException::class],
            'single deleted' => [[$deletedInvite], InviteNotFoundException::class],
            'single non-match' => [[$nonMatchingInvite], InviteNotMatchedException::class],
            'single non-match expired' => [[$expiredNonMatchingInvite], InviteExpiredException::class],
            'single non-match deleted' => [[$deletedNonMatchingInvite], InviteNotFoundException::class],
            'multiple expired' => [[$expiredInvite, $expiredInvite], InviteExpiredException::class],
            'multiple deleted' => [[$deletedInvite, $deletedInvite], InviteNotFoundException::class],
            'multiple non-match' => [[$nonMatchingInvite, $nonMatchingInvite], InviteNotMatchedException::class],
            'multiple non-match expired' => [[$expiredNonMatchingInvite, $expiredNonMatchingInvite], InviteNotFoundException::class],
            'multiple non-match deleted' => [[$deletedNonMatchingInvite, $deletedNonMatchingInvite], InviteNotFoundException::class],
            'mixed usable non-match' =>  [[$deletedNonMatchingInvite, $expiredNonMatchingInvite, $nonMatchingInvite], InviteNotMatchedException::class],
            'mixed un-usable non-match' =>  [[$deletedNonMatchingInvite, $expiredNonMatchingInvite], InviteNotFoundException::class],
        ];
    }

    #[DataProvider('getInviteProvider')]
    public function testGetInviteErrorCases(array $invites, string $exception): void
    {
        $sharedSpaceName = 'My Space';

        $validReturns = array_fill(0, count($invites), true);
        array_push($validReturns, false);

        $resultMock = Mockery::mock(Result::class);
        $resultMock->shouldReceive('isQueryResult')->andReturn(true);
        $resultMock->shouldReceive('rewind');
        $resultMock->shouldReceive('count')->andReturn(count($invites));
        $resultMock->shouldReceive('valid')->andReturnValues($validReturns);
        $resultMock->shouldReceive('key')->andReturn(0, 1);
        $resultMock->shouldReceive('next');
        $resultMock->shouldReceive('current')->andReturnValues(
            array_map(fn(MemberInvite $invite) => [
                'id' => 1,
                'invitedBy' => $invite->userId,
                'sharedSpaceId' => $invite->sharedSpaceId,
                'name' => $sharedSpaceName,
                'firstNames' => $invite->firstNames,
                'lastName' => $invite->lastName,
                'email' => $invite->email,
                'isAdmin' => $invite->isAdmin,
                'code' => $invite->code,
                'created' => $invite->created->format(DbWrapper::TIME_FORMAT),
                'expires' => $invite->expires->format(DbWrapper::TIME_FORMAT),
            ], $invites),
        );

        $dbWrapperMock = $this->mockGetInvite('email@example.com', $resultMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);

        $this->expectException($exception);
        $sharedSpaceData->getInvite('12341234', $sharedSpaceName, 'email@example.com');
    }

    #[DataProvider('noResultsProvider')]
    public function testGetInviteWhenNoResults(bool $isQueryResult, int $count): void
    {
        $sharedSpaceName = 'My Space';
        $code = '1243';
        $email = 'a@example.com';

        $resultMock = Mockery::mock(Result::class);
        $resultMock->shouldReceive('isQueryResult')->andReturn($isQueryResult);
        $resultMock->shouldReceive('count')->andReturn($count);

        $dbWrapperMock = $this->mockGetInvite($email, $resultMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $this->expectException(InviteNotFoundException::class);
        $sharedSpaceData->getInvite($code, $sharedSpaceName, $email);
    }

    private function mockGetInvite(string $email, Result|MockInterface $resultMock): DbWrapper|MockInterface
    {
        $selectMock = Mockery::mock(Select::class);
        $selectMock->shouldReceive('from')
            ->with(['invite' => SharedSpaceData::SHARED_SPACE_INVITES])
            ->andReturn($selectMock);
        $selectMock->shouldReceive('join')
            ->with(['space' => SharedSpaceData::SHARED_SPACE], 'invite.sharedSpaceId = space.id', ['name'])
            ->andReturn($selectMock);
        $selectMock->shouldReceive('where')
            ->with(['invite.email' => $email])
            ->andReturn($selectMock);

        $sqlMock = Mockery::mock(Sql::class);
        $sqlMock->shouldReceive('select')
            ->andReturn($selectMock);
        $sqlMock->shouldReceive('prepareStatementForSqlObject')
            ->with($selectMock)
            ->andReturn($sqlMock);
        $sqlMock->shouldReceive('execute')
            ->andReturn($resultMock);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('createSql')
            ->andReturn($sqlMock);

        return $dbWrapperMock;
    }

    public function testGetInviteById(): void
    {
        $sharedSpaceName = 'My Space';
        $invite = new MemberInvite(
            1,
            'my user',
            'my space',
            'first',
            'last',
            'email@example.com',
            true,
            '12341234',
            new DateTime(),
            new DateTime('-7 days'),
        );

        $resultMock = Mockery::mock(Result::class);
        $resultMock->shouldReceive('isQueryResult')->andReturn(true);
        $resultMock->shouldReceive('count')->andReturn(1);
        $resultMock->shouldReceive('current')->andReturn([
            'id' => 1,
            'invitedBy' => $invite->userId,
            'sharedSpaceId' => $invite->sharedSpaceId,
            'name' => $sharedSpaceName,
            'firstNames' => $invite->firstNames,
            'lastName' => $invite->lastName,
            'email' => $invite->email,
            'isAdmin' => $invite->isAdmin,
            'code' => $invite->code,
            'created' => $invite->created->format(DbWrapper::TIME_FORMAT),
            'expires' => $invite->expires->format(DbWrapper::TIME_FORMAT),
        ]);

        $dbWrapperMock = $this->mockGetInviteById($invite->id, $invite->sharedSpaceId, $resultMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $actual = $sharedSpaceData->getInviteById($invite->id, $invite->sharedSpaceId);

        $this->assertEquals($invite, $actual);
    }

    #[DataProvider('noResultsProvider')]
    public function testGetInviteByIdWhenNoResults(bool $isQueryResult, int $count): void
    {
        $sharedSpaceName = 'My Space';
        $invite = new MemberInvite(
            1,
            'my user',
            'my space',
            'first',
            'last',
            'email@example.com',
            true,
            '12341234',
            new DateTime(),
            new DateTime('+7 days'),
        );

        $resultMock = Mockery::mock(Result::class);
        $resultMock->shouldReceive('isQueryResult')->andReturn($isQueryResult);
        $resultMock->shouldReceive('count')->andReturn($count);

        $dbWrapperMock = $this->mockGetInviteById($invite->id, $invite->sharedSpaceId, $resultMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);

        $this->expectException(InviteNotFoundException::class);
        $sharedSpaceData->getInviteById($invite->id, $invite->sharedSpaceId);
    }

    public function testGetInviteByIdWhenDeleted(): void
    {
        $sharedSpaceName = 'My Space';
        $invite = new MemberInvite(
            1,
            'my user',
            'my space',
            'first',
            'last',
            'email@example.com',
            true,
            '12341234',
            new DateTime('-30 days'),
            new DateTime('+7 days'),
        );

        $resultMock = Mockery::mock(Result::class);
        $resultMock->shouldReceive('isQueryResult')->andReturn(true);
        $resultMock->shouldReceive('count')->andReturn(1);
        $resultMock->shouldReceive('current')->andReturn([
            'id' => 1,
            'invitedBy' => $invite->userId,
            'sharedSpaceId' => $invite->sharedSpaceId,
            'name' => $sharedSpaceName,
            'firstNames' => $invite->firstNames,
            'lastName' => $invite->lastName,
            'email' => $invite->email,
            'isAdmin' => $invite->isAdmin,
            'code' => $invite->code,
            'created' => $invite->created->format(DbWrapper::TIME_FORMAT),
            'expires' => $invite->expires->format(DbWrapper::TIME_FORMAT),
        ]);

        $dbWrapperMock = $this->mockGetInviteById($invite->id, $invite->sharedSpaceId, $resultMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);

        $this->expectException(InviteNotFoundException::class);
        $sharedSpaceData->getInviteById($invite->id, $invite->sharedSpaceId);
    }

    private function mockGetInviteById(int $inviteId, string $sharedSpaceId, Result|MockInterface $resultMock): DbWrapper|MockInterface
    {
        $selectMock = Mockery::mock(Select::class);
        $selectMock->shouldReceive('from')
            ->with(['invite' => SharedSpaceData::SHARED_SPACE_INVITES])
            ->andReturnSelf();
        $selectMock->shouldReceive('join')
            ->with(['space' => SharedSpaceData::SHARED_SPACE], 'invite.sharedSpaceId = space.id', ['name'])
            ->andReturnSelf();
        $selectMock->shouldReceive('where')
            ->with(['invite.id' => $inviteId, 'invite.sharedSpaceId' => $sharedSpaceId])
            ->andReturnSelf();
        $selectMock->shouldReceive('limit')
            ->with(1)
            ->andReturnSelf();

        $sqlMock = Mockery::mock(Sql::class);
        $sqlMock->shouldReceive('select')
            ->andReturn($selectMock);
        $sqlMock->shouldReceive('prepareStatementForSqlObject')
            ->with($selectMock)
            ->andReturn($sqlMock);
        $sqlMock->shouldReceive('execute')
            ->andReturn($resultMock);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('createSql')
            ->andReturn($sqlMock);

        return $dbWrapperMock;
    }

    public function testGetInvites(): void
    {
        $invite = new MemberInvite(
            1,
            'my user',
            'my space',
            'first',
            'last',
            'email@example.com',
            true,
            '12341234',
            new DateTime(),
            new DateTime('+7 days'),
        );

        $resultMock = Mockery::mock(Result::class);
        $resultMock->shouldReceive('isQueryResult')->andReturn(true);
        $resultMock->shouldReceive('rewind');
        $resultMock->shouldReceive('valid')->andReturnValues([true, false]);
        $resultMock->shouldReceive('current')->andReturn([
            'id' => 1,
            'invitedBy' => $invite->userId,
            'sharedSpaceId' => $invite->sharedSpaceId,
            'firstNames' => $invite->firstNames,
            'lastName' => $invite->lastName,
            'email' => $invite->email,
            'isAdmin' => $invite->isAdmin,
            'code' => $invite->code,
            'created' => $invite->created->format(DbWrapper::TIME_FORMAT),
            'expires' => $invite->expires->format(DbWrapper::TIME_FORMAT),
        ]);
        $resultMock->shouldReceive('key')->andReturn(0);
        $resultMock->shouldReceive('next');

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('select')
            ->with(SharedSpaceData::SHARED_SPACE_INVITES, ['sharedSpaceId' => $invite->sharedSpaceId])
            ->andReturn($resultMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $actual = $sharedSpaceData->getInvites($invite->sharedSpaceId);

        $this->assertEquals([$invite], $actual);
    }

    public function testGetInvitesWhenCanBeDeleted(): void
    {
        $invite = new MemberInvite(
            1,
            'my user',
            'my space',
            'first',
            'last',
            'email@example.com',
            true,
            '12341234',
            new DateTime('-31 days'),
            new DateTime('+7 days'),
        );

        $resultMock = Mockery::mock(Result::class);
        $resultMock->shouldReceive('isQueryResult')->andReturn(true);
        $resultMock->shouldReceive('rewind');
        $resultMock->shouldReceive('valid')->andReturnValues([true, false]);
        $resultMock->shouldReceive('current')->andReturn([
            'id' => 1,
            'invitedBy' => $invite->userId,
            'sharedSpaceId' => $invite->sharedSpaceId,
            'firstNames' => $invite->firstNames,
            'lastName' => $invite->lastName,
            'email' => $invite->email,
            'isAdmin' => $invite->isAdmin,
            'code' => $invite->code,
            'created' => $invite->created->format(DbWrapper::TIME_FORMAT),
            'expires' => $invite->expires->format(DbWrapper::TIME_FORMAT),
        ]);
        $resultMock->shouldReceive('key')->andReturn(0);
        $resultMock->shouldReceive('next');

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('select')
            ->with(SharedSpaceData::SHARED_SPACE_INVITES, ['sharedSpaceId' => $invite->sharedSpaceId])
            ->andReturn($resultMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $actual = $sharedSpaceData->getInvites($invite->sharedSpaceId);

        $this->assertEquals([], $actual);
    }

    #[DataProvider('noResultsProvider')]
    public function testGetInvitesWhenNoResults(bool $isQueryResult, int $count): void
    {
        $sharedSpaceId = 'shared-space-1';

        $resultMock = Mockery::mock(Result::class);
        $resultMock->shouldReceive('isQueryResult')->andReturn($isQueryResult);
        $resultMock->shouldReceive('rewind');
        $resultMock->shouldReceive('valid')->andReturn(false);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('select')
            ->with(SharedSpaceData::SHARED_SPACE_INVITES, ['sharedSpaceId' => $sharedSpaceId])
            ->andReturn($resultMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $actual = $sharedSpaceData->getInvites($sharedSpaceId);

        $this->assertEmpty($actual);
    }

    public function testCreateInvite(): void
    {
        $invite = new MemberInvite(
            1,
            'my user',
            'my space',
            'first',
            'last',
            'email@example.com',
            true,
            '12341234',
            new DateTime(),
            new DateTime('+7 days'),
        );

        $insertMock = Mockery::mock(Insert::class);
        $insertMock->shouldReceive('values')
            ->with([
                'sharedSpaceId' => $invite->sharedSpaceId,
                'invitedBy' => $invite->userId,
                'firstNames' => $invite->firstNames,
                'lastName' => $invite->lastName,
                'email' => $invite->email,
                'isAdmin' => $invite->isAdmin,
                'code' => $invite->code,
                'created' => $invite->created->format(DbWrapper::TIME_FORMAT),
                'expires' => $invite->expires->format(DbWrapper::TIME_FORMAT),
            ])
            ->andReturn($insertMock);

        $resultMock = Mockery::mock(Result::class);
        $resultMock->shouldReceive('current')->andReturn(4);

        $statementMock = Mockery::mock(StatementInterface::class);
        $statementMock->shouldReceive('execute')->andReturn($resultMock);
        $statementMock->shouldReceive('getSql')->andReturn('SOMETHING');
        $statementMock->shouldReceive('setSql')->with('SOMETHING RETURNING "id"')->andReturn($statementMock);

        $sqlMock = Mockery::mock(Sql::class);
        $sqlMock->shouldReceive('insert')
            ->with(SharedSpaceData::SHARED_SPACE_INVITES)
            ->andReturn($insertMock);
        $sqlMock->shouldReceive('prepareStatementForSqlObject')
            ->with($insertMock)
            ->andReturn($statementMock);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('createSql')->andReturn($sqlMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $id = $sharedSpaceData->createInvite($invite);

        $this->assertEquals(4, $id);
    }

    #[DoesNotPerformAssertions]
    public function testDeleteInvite(): void
    {
        $inviteId = 5;
        $sharedSpaceId = 'space-id';

        $deleteMock = Mockery::mock(Delete::class);
        $deleteMock->shouldReceive('where')
            ->with(['id' => $inviteId, 'sharedSpaceId' => $sharedSpaceId])
            ->andReturn($deleteMock);

        $statementMock = Mockery::mock(StatementInterface::class);
        $statementMock->shouldReceive('execute');

        $sqlMock = Mockery::mock(Sql::class);
        $sqlMock->shouldReceive('delete')
            ->with(SharedSpaceData::SHARED_SPACE_INVITES)
            ->andReturn($deleteMock);
        $sqlMock->shouldReceive('prepareStatementForSqlObject')
            ->with($deleteMock)
            ->andReturn($statementMock);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('createSql')->andReturn($sqlMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $sharedSpaceData->deleteInvite($inviteId, $sharedSpaceId);
    }

    #[DoesNotPerformAssertions]
    public function testDeleteInvites(): void
    {
        $email = 'a@example.com';
        $deleteMock = Mockery::mock(Delete::class);
        $deleteMock->shouldReceive('where')
            ->with(['email' => $email])
            ->andReturn($deleteMock);

        $statementMock = Mockery::mock(StatementInterface::class);
        $statementMock->shouldReceive('execute');

        $sqlMock = Mockery::mock(Sql::class);
        $sqlMock->shouldReceive('delete')
            ->with(SharedSpaceData::SHARED_SPACE_INVITES)
            ->andReturn($deleteMock);
        $sqlMock->shouldReceive('prepareStatementForSqlObject')
            ->with($deleteMock)
            ->andReturn($statementMock);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('createSql')->andReturn($sqlMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $sharedSpaceData->deleteInvites('a@example.com');
    }

    public function testDeleteInvitesBefore(): void
    {
        $email = 'a@example.com';
        $before = new DateTime('2026-01-02');

        $resultMock = Mockery::mock(ResultInterface::class);
        $resultMock->shouldReceive('getAffectedRows')->andReturn(5);

        $deleteMock = Mockery::mock(Delete::class);
        $deleteMock->shouldReceive('where')
            ->with($this->callback(function (Predicate $p) use ($before): bool {
                $this->assertEquals([[
                    '%s < %s',
                    ['created', $before->format(DbWrapper::TIME_FORMAT)],
                    ['identifier', 'value'],
                ]], $p->getExpressionData());
                return true;
            }))
            ->andReturn($deleteMock);

        $statementMock = Mockery::mock(StatementInterface::class);
        $statementMock->shouldReceive('execute')->andReturn($resultMock);

        $sqlMock = Mockery::mock(Sql::class);
        $sqlMock->shouldReceive('delete')
            ->with(SharedSpaceData::SHARED_SPACE_INVITES)
            ->andReturn($deleteMock);
        $sqlMock->shouldReceive('prepareStatementForSqlObject')
            ->with($deleteMock)
            ->andReturn($statementMock);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('createSql')->andReturn($sqlMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $count = $sharedSpaceData->deleteInvitesBefore($before);

        $this->assertEquals(5, $count);
    }

    public function testHasMemberWithEmail(): void
    {
        $selectMock = Mockery::mock(Select::class);
        $selectMock->shouldReceive('from')
            ->with(['members' => SharedSpaceData::SHARED_SPACE_MEMBERS])
            ->andReturn($selectMock);
        $selectMock->shouldReceive('join')
            ->with(['user' => UserData::USERS_TABLE], 'members.userId = user.id', [])
            ->andReturn($selectMock);
        $selectMock->shouldReceive('where')
            ->with([
                'members.sharedSpaceId' => 'space-id',
                'user.one_login_email'  => 'a@example.com',
            ])
            ->andReturn($selectMock);
        $selectMock->shouldReceive('columns')
            ->with(['id'])
            ->andReturn($selectMock);
        $selectMock->shouldReceive('limit')
            ->with(1)
            ->andReturn($selectMock);

        $resultMock = Mockery::mock(Result::class);
        $resultMock->shouldReceive('isQueryResult')
            ->andReturn(true);
        $resultMock->shouldReceive('count')
            ->andReturn(1);

        $statementMock = Mockery::mock(StatementInterface::class);
        $statementMock->shouldReceive('execute')
            ->andReturn($resultMock);

        $sqlMock = Mockery::mock(Sql::class);
        $sqlMock->shouldReceive('select')
            ->andReturn($selectMock);
        $sqlMock->shouldReceive('prepareStatementForSqlObject')
            ->with($selectMock)
            ->andReturn($statementMock);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('createSql')->andReturn($sqlMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $actual = $sharedSpaceData->hasMemberWithEmail('space-id', 'a@example.com');
        $this->assertTrue($actual);
    }

    #[DataProvider('noResultsProvider')]
    public function testHasMemberWithEmailWhenNoResult(bool $isQueryResult, int $count): void
    {
        $selectMock = Mockery::mock(Select::class);
        $selectMock->shouldReceive('from')
            ->andReturn($selectMock);
        $selectMock->shouldReceive('join')
            ->andReturn($selectMock);
        $selectMock->shouldReceive('where')
            ->andReturn($selectMock);
        $selectMock->shouldReceive('columns')
            ->andReturn($selectMock);
        $selectMock->shouldReceive('limit')
            ->andReturn($selectMock);

        $resultMock = Mockery::mock(Result::class);
        $resultMock->shouldReceive('isQueryResult')
            ->andReturn($isQueryResult);
        $resultMock->shouldReceive('count')
            ->andReturn($count);

        $statementMock = Mockery::mock(StatementInterface::class);
        $statementMock->shouldReceive('execute')
            ->andReturn($resultMock);

        $sqlMock = Mockery::mock(Sql::class);
        $sqlMock->shouldReceive('select')
            ->andReturn($selectMock);
        $sqlMock->shouldReceive('prepareStatementForSqlObject')
            ->andReturn($statementMock);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('createSql')->andReturn($sqlMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $actual = $sharedSpaceData->hasMemberWithEmail('space-id', 'a@example.com');
        $this->assertFalse($actual);
    }

    public function testGetSharedSpaceNameForMemberEmail(): void
    {
        $selectMock = Mockery::mock(Select::class);
        $selectMock->shouldReceive('from')
            ->with(['members' => SharedSpaceData::SHARED_SPACE_MEMBERS])
            ->andReturn($selectMock);
        $selectMock->shouldReceive('join')
            ->with(['space' => SharedSpaceData::SHARED_SPACE], 'members.sharedSpaceId = space.id', ['name'])
            ->andReturn($selectMock);
        $selectMock->shouldReceive('join')
            ->with(['user' => UserData::USERS_TABLE], 'members.userId = user.id', [])
            ->andReturn($selectMock);
        $selectMock->shouldReceive('where')
            ->with(['user.one_login_email' => 'a@example.com'])
            ->andReturn($selectMock);
        $selectMock->shouldReceive('columns')
            ->with([])
            ->andReturn($selectMock);
        $selectMock->shouldReceive('limit')
            ->with(1)
            ->andReturn($selectMock);

        $resultMock = Mockery::mock(Result::class);
        $resultMock->shouldReceive('isQueryResult')->andReturn(true);
        $resultMock->shouldReceive('count')->andReturn(1);
        $resultMock->shouldReceive('current')->andReturn(['name' => 'Space A']);

        $statementMock = Mockery::mock(StatementInterface::class);
        $statementMock->shouldReceive('execute')->andReturn($resultMock);

        $sqlMock = Mockery::mock(Sql::class);
        $sqlMock->shouldReceive('select')->andReturn($selectMock);
        $sqlMock->shouldReceive('prepareStatementForSqlObject')
            ->with($selectMock)
            ->andReturn($statementMock);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('createSql')->andReturn($sqlMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $this->assertSame('Space A', $sharedSpaceData->getSharedSpaceNameForMemberEmail('a@example.com'));
    }

    #[DataProvider('noResultsProvider')]
    public function testGetSharedSpaceNameForMemberEmailWhenNotAMember(bool $isQueryResult, int $count): void
    {
        $selectMock = Mockery::mock(Select::class);
        $selectMock->shouldReceive('from', 'join', 'where', 'columns', 'limit')->andReturn($selectMock);

        $resultMock = Mockery::mock(Result::class);
        $resultMock->shouldReceive('isQueryResult')->andReturn($isQueryResult);
        $resultMock->shouldReceive('count')->andReturn($count);

        $statementMock = Mockery::mock(StatementInterface::class);
        $statementMock->shouldReceive('execute')->andReturn($resultMock);

        $sqlMock = Mockery::mock(Sql::class);
        $sqlMock->shouldReceive('select')->andReturn($selectMock);
        $sqlMock->shouldReceive('prepareStatementForSqlObject')->andReturn($statementMock);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('createSql')->andReturn($sqlMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $this->assertNull($sharedSpaceData->getSharedSpaceNameForMemberEmail('a@example.com'));
    }

    public function testHasInvite(): void
    {
        $resultMock = Mockery::mock(Result::class);
        $resultMock->shouldReceive('isQueryResult')->andReturn(true);
        $resultMock->shouldReceive('count')->andReturn(1);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('select')
            ->with(SharedSpaceData::SHARED_SPACE_INVITES, ['sharedSpaceId' => 'space-id', 'email' => 'a@example.com'], ['columns' => ['id'], 'limit' => 1])
            ->andReturn($resultMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $hasInvite = $sharedSpaceData->hasInvite('space-id', 'a@example.com');
        $this->assertTrue($hasInvite);
    }

    #[DataProvider('noResultsProvider')]
    public function testHasInviteWhenNoInvite(bool $isQueryResult, int $count): void
    {
        $resultMock = Mockery::mock(Result::class);
        $resultMock->shouldReceive('isQueryResult')->andReturn($isQueryResult);
        $resultMock->shouldReceive('count')->andReturn($count);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('select')
            ->andReturn($resultMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $hasInvite = $sharedSpaceData->hasInvite('space-id', 'a@example.com');
        $this->assertFalse($hasInvite);
    }

    public function testMatchSharedSpaces(): void
    {
        $fullOrPartialName = 'The Space';
        $offset = 10;
        $limit = 20;

        $sqlMock = Mockery::mock(Sql::class);
        $selectMock = Mockery::mock(Select::class);
        $statementMock = Mockery::mock(StatementInterface::class);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('createSql')->andReturn($sqlMock);

        $sqlMock->shouldReceive('select')->andReturn($selectMock);

        $selectMock->shouldReceive('from')
            ->with(['sharedSpace' => SharedSpaceData::SHARED_SPACE])
            ->andReturn($selectMock);

        $selectMock->shouldReceive('where')
            ->with(Mockery::on(function ($predicates) use ($fullOrPartialName) {
                return count($predicates) === 1;
            }))
            ->andReturn($selectMock);

        $selectMock->shouldReceive('columns')
            ->with(Mockery::on(function ($columns) {
                $countExpression = $columns['total'];

                return $columns['sharedSpaceId'] === 'id' &&
                    is_a($countExpression, Expression::class) &&
                    $countExpression->getExpression() === 'COUNT(*) OVER()';
            }))
            ->andReturn($selectMock);

        $selectMock->shouldReceive('order')
            ->with('sharedSpace.name ASC')
            ->andReturn($selectMock);

        $selectMock->shouldReceive('offset')
            ->with($offset)
            ->andReturn($selectMock);

        $selectMock->shouldReceive('limit')
            ->with($limit)
            ->andReturn($selectMock);

        $sqlMock->shouldReceive('prepareStatementForSqlObject')
            ->with($selectMock)
            ->andReturn($statementMock);

        $statementMock->shouldReceive('execute')
            ->andReturn(Helpers::makePdoResultMock([
                [
                    'sharedSpaceId' => 'ss1',
                    'sharedSpaceName' => 'The Space One',
                    'created' => '2020-01-01T00:00:00+00:00',
                    'lpaCount' => 2,
                    'memberCount' => 4,
                    'total' => 3,
                ],
            ]));

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);
        $actual = $sharedSpaceData->matchSharedSpaces($fullOrPartialName, ['offset' => $offset, 'limit' => $limit]);

        $this->assertEquals(1, count($actual['results']));
        $this->assertEquals('ss1', $actual['results'][0]['sharedSpaceId']);
        $this->assertEquals(3, $actual['total']);
    }

    public static function hasExactlyOneActiveAdminDataProvider(): array
    {
        return [
            'not a query result' => [false, 0, false],
            'no active admins' => [true, 0, false],
            'exactly one active admin' => [true, 1, true],
            'multiple active admins' => [true, 2, false],
        ];
    }

    #[DataProvider('hasExactlyOneActiveAdminDataProvider')]
    public function testHasExactlyOneActiveAdmin(bool $isQueryResult, int $count, bool $expected): void
    {
        $sharedSpaceId = 'shared-space-1';

        $resultMock = Mockery::mock(Result::class);
        $resultMock->shouldReceive('isQueryResult')->andReturn($isQueryResult);
        $resultMock->shouldReceive('count')->andReturn($count);

        $dbWrapperMock = Mockery::mock(DbWrapper::class);
        $dbWrapperMock->shouldReceive('select')
            ->with(
                SharedSpaceData::SHARED_SPACE_MEMBERS,
                ['isAdmin' => true, 'isActive' => true, 'sharedSpaceId' => $sharedSpaceId],
                ['columns' => ['id'], 'limit' => 2]
            )
            ->once()
            ->andReturn($resultMock);

        $sharedSpaceData = new SharedSpaceData($dbWrapperMock, []);

        $this->assertSame($expected, $sharedSpaceData->hasExactlyOneActiveAdmin($sharedSpaceId));
    }
}
