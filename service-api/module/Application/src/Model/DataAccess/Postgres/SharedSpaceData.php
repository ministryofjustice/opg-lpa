<?php

declare(strict_types=1);

namespace Application\Model\DataAccess\Postgres;

use Application\Model\DataAccess\Repository\SharedSpace\SharedSpaceRepositoryInterface;
use Application\Model\Service\SharedSpace\InviteExpiredException;
use Application\Model\Service\SharedSpace\InviteNotFoundException;
use Application\Model\Service\SharedSpace\InviteNotMatchedException;
use Application\Model\Service\SharedSpace\MemberNotInSharedSpaceException;
use Application\Model\Service\SharedSpace\SharedSpaceNotFoundException;
use Application\Model\Entity\MemberInvite;
use DateTime;
use Laminas\Db\Adapter\Exception\InvalidQueryException;
use Laminas\Db\Sql\Expression;
use Laminas\Db\Sql\Predicate\Like;
use Laminas\Db\Sql\Predicate\Predicate;
use MakeShared\DataModel\SharedSpace\SharedSpaceMember;

class SharedSpaceData extends AbstractBase implements SharedSpaceRepositoryInterface
{
    public const string SHARED_SPACE = 'shared_space';
    public const string SHARED_SPACE_MEMBERS = 'shared_space_members';
    public const string SHARED_SPACE_INVITES = 'shared_space_invites';

    /**
     * @inheritDoc
     */
    public function create(string $id, array $details): bool
    {
        $sql = $this->dbWrapper->createSql();
        $insert = $sql
            ->insert(self::SHARED_SPACE)
            ->values([
                'id' => $id,
                'name' => $details['name'],
                'created' => $details['created']->format(DbWrapper::TIME_FORMAT),
                'updated' => $details['last_updated']->format(DbWrapper::TIME_FORMAT),
            ]);

        $statement = $sql->prepareStatementForSqlObject($insert);

        try {
            $statement->execute();
        } catch (InvalidQueryException $e) {
            throw($e);
        }

        return true;
    }

    /**
     * @inheritDoc
     */
    public function addMember(string $sharedSpaceId, string $userId, bool $isAdmin = false): bool
    {
        $sql = $this->dbWrapper->createSql();
        $insert = $sql
            ->insert(self::SHARED_SPACE_MEMBERS)
            ->values([
                'sharedSpaceId' => $sharedSpaceId,
                'userId'        => $userId,
                'isAdmin'       => $isAdmin,
                'created'       => gmdate(DbWrapper::TIME_FORMAT),
            ]);

        $statement = $sql->prepareStatementForSqlObject($insert);

        try {
            $statement->execute();
        } catch (InvalidQueryException $e) {
            throw($e);
        }

        return true;
    }

    /**
     * @inheritDoc
     */
    public function getSharedSpace(string $id): ?string
    {
        $result = $this->dbWrapper->select(self::SHARED_SPACE, ['id' => $id], ['limit' => 1]);

        if (!$result->isQueryResult() || $result->count() !== 1) {
            return null;
        }

        $current = $result->current();

        return $current['name'];
    }

    /**
     * @inheritDoc
     */
    public function getSharedSpaceIdForUser(string $userId): ?string
    {
        $result = $this->dbWrapper->select(self::SHARED_SPACE_MEMBERS, ['userId' => $userId], [
            'columns' => ['sharedSpaceId'],
            'limit'   => 1,
        ]);

        if (!$result->isQueryResult() || $result->count() !== 1) {
            return null;
        }

        return $result->current()['sharedSpaceId'];
    }

    /**
     * @inheritDoc
     */
    public function getMember(string $sharedSpaceId, string $memberUserId): ?SharedSpaceMember
    {
        $sql = $this->dbWrapper->createSql();
        $select = $sql
            ->select()
            ->from(['members' => self::SHARED_SPACE_MEMBERS])
            ->join(['space' => self::SHARED_SPACE], 'members.sharedSpaceId = space.id', ['name'])
            ->join(
                ['user' => UserData::USERS_TABLE],
                'members.userId = user.id',
                [
                    'identity',
                    'one_login_email',
                    'profile',
                    'last_login',
                    'first_name' => new Expression('"user"."profile" -> \'name\' ->> \'first\''),
                    'last_name'  => new Expression('"user"."profile" -> \'name\' ->> \'last\''),
                    'title'      => new Expression('"user"."profile" -> \'name\' ->> \'title\''),
                ]
            )
            ->where(['sharedSpaceId' => $sharedSpaceId, 'userId' => $memberUserId])
            ->columns(['id', 'userId', 'isAdmin', 'isActive', 'created'])
            ->limit(1);

        $statement = $sql->prepareStatementForSqlObject($select);

        try {
            $result = $statement->execute();
        } catch (InvalidQueryException $e) {
            throw($e);
        }

        if (!$result->isQueryResult() || $result->count() !== 1) {
            return null;
        }

        $row = $result->current();

        return new SharedSpaceMember([
            'sharedSpaceName' => $row['name'],
            'sharedSpaceId'   => $sharedSpaceId,
            'userId'          => $row['userId'],
            'name'            => ['first' => $row['first_name'] ?? '', 'last' => $row['last_name'] ?? '', 'title' => $row['title'] ?? ''],
            'isAdmin'         => (bool) $row['isAdmin'],
            'isActive'        => (bool) $row['isActive'],
            'createdAt'       => $row['created'],
            'lastLoginAt'     => $row['last_login'],
            'email'           => $row['one_login_email'] ?? $row['identity'],
        ]);
    }

    /**
     * @inheritDoc
     */
    public function getMembers(string $sharedSpaceId): array
    {
        $sql = $this->dbWrapper->createSql();
        $select = $sql
            ->select()
            ->from(['members' => self::SHARED_SPACE_MEMBERS])
            ->join(['space' => self::SHARED_SPACE], 'members.sharedSpaceId = space.id', ['name'])
            ->join(
                ['user' => UserData::USERS_TABLE],
                'members.userId = user.id',
                [
                    'identity',
                    'one_login_email',
                    'profile',
                    'last_login',
                    'first_name' => new Expression('"user"."profile" -> \'name\' ->> \'first\''),
                    'last_name'  => new Expression('"user"."profile" -> \'name\' ->> \'last\''),
                    'title'      => new Expression('"user"."profile" -> \'name\' ->> \'title\''),
                ]
            )
            ->where(['sharedSpaceId' => $sharedSpaceId])
            ->columns(['id', 'userId', 'isAdmin', 'isActive', 'created']);

        $statement = $sql->prepareStatementForSqlObject($select);

        try {
            $result = $statement->execute();
        } catch (InvalidQueryException $e) {
            throw($e);
        }

        $members = [];

        foreach ($result as $row) {
            $members[] = new SharedSpaceMember([
                'sharedSpaceName' => $row['name'],
                'sharedSpaceId'   => $sharedSpaceId,
                'userId'          => $row['userId'],
                'name'            => ['first' => $row['first_name'] ?? '', 'last' => $row['last_name'] ?? '', 'title' => $row['title'] ?? ''],
                'isAdmin'         => (bool) $row['isAdmin'],
                'isActive'        => (bool) $row['isActive'],
                'createdAt'       => $row['created'],
                'lastLoginAt'     => $row['last_login'],
                'email'           => $row['one_login_email'] ?? $row['identity'],
            ]);
        }

        return $members;
    }

    /**
     * @inheritDoc
     */
    public function getMembersPaginated(string $sharedSpaceId, int $offset, int $limit): array
    {
        $sql = $this->dbWrapper->createSql();
        $select = $sql
            ->select()
            ->from(['members' => self::SHARED_SPACE_MEMBERS])
            ->join(['space' => self::SHARED_SPACE], 'members.sharedSpaceId = space.id', ['name'])
            ->join(
                ['user' => UserData::USERS_TABLE],
                'members.userId = user.id',
                [
                    'identity',
                    'one_login_email',
                    'profile',
                    'last_login',
                    'first_name' => new Expression('"user"."profile" -> \'name\' ->> \'first\''),
                    'last_name'  => new Expression('"user"."profile" -> \'name\' ->> \'last\''),
                    'title'      => new Expression('"user"."profile" -> \'name\' ->> \'title\''),
                ]
            )
            ->where(['sharedSpaceId' => $sharedSpaceId])
            ->columns(['id', 'userId', 'isAdmin', 'isActive', 'created', 'total' => new Expression('COUNT(*) OVER()')])
            ->order('members.created ASC')
            ->offset($offset)
            ->limit($limit);

        $statement = $sql->prepareStatementForSqlObject($select);

        try {
            $result = $statement->execute();
        } catch (InvalidQueryException $e) {
            throw($e);
        }

        $rows = iterator_to_array($result, false);

        $members = array_map(fn ($row) => new SharedSpaceMember([
            'sharedSpaceName' => $row['name'],
            'sharedSpaceId'   => $sharedSpaceId,
            'userId'          => $row['userId'],
            'name'            => ['first' => $row['first_name'] ?? '', 'last' => $row['last_name'] ?? '', 'title' => $row['title'] ?? ''],
            'isAdmin'         => (bool) $row['isAdmin'],
            'isActive'        => (bool) $row['isActive'],
            'createdAt'       => $row['created'],
            'lastLoginAt'     => $row['last_login'],
            'email'           => $row['one_login_email'] ?? $row['identity'],
        ]), $rows);

        return [
            'results' => $members,
            'total' => empty($rows) ? 0 : (int) reset($rows)['total'],
        ];
    }

    /**
     * @inheritDoc
     */
    public function hasMemberWithEmail(string $sharedSpaceId, string $email): bool
    {
        $sql = $this->dbWrapper->createSql();
        $select = $sql
            ->select()
            ->from(['members' => self::SHARED_SPACE_MEMBERS])
            ->join(
                ['user' => UserData::USERS_TABLE],
                'members.userId = user.id',
                []
            )
            ->where([
                'members.sharedSpaceId' => $sharedSpaceId,
                'user.one_login_email'  => $email,
            ])
            ->columns(['id'])
            ->limit(1);

        $statement = $sql->prepareStatementForSqlObject($select);

        try {
            $result = $statement->execute();
        } catch (InvalidQueryException $e) {
            throw($e);
        }

        return ($result->isQueryResult() && $result->count() === 1);
    }

    public function getSharedSpaceNameForMemberEmail(string $email): ?string
    {
        $sql = $this->dbWrapper->createSql();
        $select = $sql
            ->select()
            ->from(['members' => self::SHARED_SPACE_MEMBERS])
            ->join(['space' => self::SHARED_SPACE], 'members.sharedSpaceId = space.id', ['name'])
            ->join(['user' => UserData::USERS_TABLE], 'members.userId = user.id', [])
            ->where(['user.one_login_email' => $email])
            ->columns([])
            ->limit(1);

        $result = $sql->prepareStatementForSqlObject($select)->execute();

        if (!$result->isQueryResult() || $result->count() !== 1) {
            return null;
        }

        return $result->current()['name'];
    }

    /**
     * @inheritDoc
     */
    public function isAdmin(string $sharedSpaceId, string $userId): bool
    {
        $result = $this->dbWrapper->select(self::SHARED_SPACE_MEMBERS, [
            'sharedSpaceId' => $sharedSpaceId,
            'userId'        => $userId,
        ], [
            'columns' => ['isAdmin'],
            'limit'   => 1,
        ]);

        if (!$result->isQueryResult() || $result->count() !== 1) {
            return false;
        }

        return (bool) $result->current()['isAdmin'];
    }

    /**
     * @inheritDoc
     */
    public function updateMember(string $sharedSpaceId, string $userId, bool $isAdmin, bool $isActive): void
    {
        $sql = $this->dbWrapper->createSql();
        $update = $sql
            ->update(self::SHARED_SPACE_MEMBERS)
            ->where([
                'sharedSpaceId' => $sharedSpaceId,
                'userId'        => $userId,
            ])
            ->set([
                'isAdmin' => $isAdmin,
                'isActive' => $isActive,
            ]);

        $statement = $sql->prepareStatementForSqlObject($update);

        try {
            $result = $statement->execute();
        } catch (InvalidQueryException $e) {
            throw($e);
        }

        if ($result->getAffectedRows() !== 1) {
            throw new MemberNotInSharedSpaceException();
        }
    }

    /**
     * @inheritDoc
     */
    public function deleteMember(string $sharedSpaceId, string $userId): void
    {
        $sql = $this->dbWrapper->createSql();
        $delete = $sql
            ->delete(self::SHARED_SPACE_MEMBERS)
            ->where([
                'sharedSpaceId' => $sharedSpaceId,
                'userId'        => $userId,
            ]);

        try {
            $result = $sql->prepareStatementForSqlObject($delete)->execute();
        } catch (InvalidQueryException $e) {
            throw $e;
        }

        if ($result->getAffectedRows() !== 1) {
            throw new MemberNotInSharedSpaceException();
        }
    }

    /**
     * @inheritDoc
     */
    public function getInvite(string $accessCode, string $sharedSpaceName, string $userEmail): MemberInvite
    {
        $sql = $this->dbWrapper->createSql();
        $select = $sql->select()
            ->from(['invite' => self::SHARED_SPACE_INVITES])
            ->join(['space' => self::SHARED_SPACE], 'invite.sharedSpaceId = space.id', ['name'])
            ->where(['invite.email' => $userEmail]);

        $result = $sql->prepareStatementForSqlObject($select)->execute();

        if (!$result->isQueryResult() || $result->count() === 0) {
            throw new InviteNotFoundException();
        }

        $hasUsable = false;

        foreach ($result as $value) {
            $invite = new MemberInvite(
                id: (int) $value['id'],
                userId: $value['invitedBy'],
                sharedSpaceId: $value['sharedSpaceId'],
                firstNames: $value['firstNames'],
                lastName: $value['lastName'],
                email: $value['email'],
                isAdmin: $value['isAdmin'],
                code: $value['code'],
                created: new DateTime($value['created']),
                expires: new DateTime($value['expires']),
            );

            if ($value['code'] === $accessCode && self::normaliseSharedSpaceName($value['name']) === self::normaliseSharedSpaceName($sharedSpaceName)) {
                if ($invite->canBeDeleted()) {
                    throw new InviteNotFoundException();
                }
                if ($invite->isExpired()) {
                    throw new InviteExpiredException($invite->expires->format('c'));
                }

                return $invite;
            } elseif (!$hasUsable && !$invite->isExpired() && !$invite->canBeDeleted()) {
                $hasUsable = true;
            } elseif ($invite->isExpired() && !$invite->canBeDeleted() && $result->count() === 1) {
                // As we need to display when the invite expires on the error
                // page, we can only returned invite expired when details don't
                // match if there is only a single invite for the email.
                throw new InviteExpiredException($invite->expires->format('c'));
            }
        }

        throw ($hasUsable ? new InviteNotMatchedException() : new InviteNotFoundException());
    }

    /**
     * @inheritDoc
     */
    public function getInviteById(int $inviteId, string $sharedSpaceId): MemberInvite
    {
        $sql = $this->dbWrapper->createSql();
        $select = $sql->select()
            ->from(['invite' => self::SHARED_SPACE_INVITES])
            ->where(['invite.id' => $inviteId, 'invite.sharedSpaceId' => $sharedSpaceId])
            ->limit(1);

        $result = $sql->prepareStatementForSqlObject($select)->execute();

        if (!$result->isQueryResult() || $result->count() === 0) {
            throw new InviteNotFoundException();
        }

        $value = $result->current();

        $invite = new MemberInvite(
            id: (int) $value['id'],
            userId: $value['invitedBy'],
            sharedSpaceId: $value['sharedSpaceId'],
            firstNames: $value['firstNames'],
            lastName: $value['lastName'],
            email: $value['email'],
            isAdmin: $value['isAdmin'],
            code: $value['code'],
            created: new DateTime($value['created']),
            expires: new DateTime($value['expires']),
        );

        if ($invite->canBeDeleted()) {
            throw new InviteNotFoundException();
        }

        return $invite;
    }

    /**
     * @inheritDoc
     */
    public function getInvites(string $sharedSpaceId): array
    {
        $result = $this->dbWrapper->select(self::SHARED_SPACE_INVITES, ['sharedSpaceId' => $sharedSpaceId]);

        if (!$result->isQueryResult()) {
            return [];
        }

        $invites = [];
        foreach ($result as $value) {
            $invite = new MemberInvite(
                id: $value['id'],
                userId: $value['invitedBy'],
                sharedSpaceId: $value['sharedSpaceId'],
                firstNames: $value['firstNames'],
                lastName: $value['lastName'],
                email: $value['email'],
                isAdmin: $value['isAdmin'],
                code: $value['code'],
                created: new DateTime($value['created']),
                expires: new DateTime($value['expires']),
            );

            if (!$invite->canBeDeleted()) {
                $invites[] = $invite;
            }
        }

        return $invites;
    }

    /**
     * @inheritDoc
     */
    public function getInvitesPaginated(string $sharedSpaceId, int $offset, int $limit): array
    {
        $sql = $this->dbWrapper->createSql();
        $select = $sql
            ->select()
            ->from(self::SHARED_SPACE_INVITES)
            ->where(['sharedSpaceId' => $sharedSpaceId])
            ->columns(['id', 'invitedBy', 'sharedSpaceId', 'firstNames', 'lastName', 'email', 'isAdmin', 'code', 'created', 'expires', 'total' => new Expression('COUNT(*) OVER()')])
            ->order('created ASC')
            ->offset($offset)
            ->limit($limit);

        $rows = iterator_to_array($sql->prepareStatementForSqlObject($select)->execute(), false);

        $invites = array_map(fn ($value) => new MemberInvite(
            id: $value['id'],
            userId: $value['invitedBy'],
            sharedSpaceId: $value['sharedSpaceId'],
            firstNames: $value['firstNames'],
            lastName: $value['lastName'],
            email: $value['email'],
            isAdmin: $value['isAdmin'],
            code: $value['code'],
            created: new DateTime($value['created']),
            expires: new DateTime($value['expires']),
        ), $rows);

        return [
            'results' => $invites,
            'total' => empty($rows) ? 0 : (int) reset($rows)['total'],
        ];
    }

    /**
     * @inheritDoc
     */
    public function createInvite(MemberInvite $memberInvite): int
    {
        $sql = $this->dbWrapper->createSql();
        $insert = $sql
            ->insert(self::SHARED_SPACE_INVITES)
            ->values([
                'sharedSpaceId' => $memberInvite->sharedSpaceId,
                'invitedBy'     => $memberInvite->userId,
                'firstNames'    => $memberInvite->firstNames,
                'lastName'      => $memberInvite->lastName,
                'email'         => $memberInvite->email,
                'isAdmin'       => $memberInvite->isAdmin,
                'code'          => $memberInvite->code,
                'created'       => $memberInvite->created->format(DbWrapper::TIME_FORMAT),
                'expires'       => $memberInvite->expires->format(DbWrapper::TIME_FORMAT),
            ]);

        $statement = $sql->prepareStatementForSqlObject($insert);

        try {
            $statement->setSql($statement->getSql() . ' RETURNING "id"');
            $result = $statement->execute();
        } catch (InvalidQueryException $e) {
            throw $e;
        }

        return (int) $result->current();
    }

    /**
     * @inheritDoc
     */
    public function deleteInvite(int $inviteId, string $sharedSpaceId): void
    {
        $sql = $this->dbWrapper->createSql();
        $delete = $sql
            ->delete(self::SHARED_SPACE_INVITES)
            ->where(['id' => $inviteId, 'sharedSpaceId' => $sharedSpaceId]);

        try {
            $sql->prepareStatementForSqlObject($delete)->execute();
        } catch (InvalidQueryException $e) {
            throw $e;
        }
    }

    /**
     * @inheritDoc
     */
    public function deleteInvites(string $email): void
    {
        $sql = $this->dbWrapper->createSql();
        $delete = $sql
            ->delete(self::SHARED_SPACE_INVITES)
            ->where(['email' => $email]);

        try {
            $sql->prepareStatementForSqlObject($delete)->execute();
        } catch (InvalidQueryException $e) {
            throw $e;
        }
    }

    public function deleteInvitesBefore(DateTime $before): int
    {
        $sql = $this->dbWrapper->createSql();
        $delete = $sql
            ->delete(self::SHARED_SPACE_INVITES)
            ->where((new Predicate())->lessThan('created', $before->format(DbWrapper::TIME_FORMAT)));

        try {
            $result = $sql->prepareStatementForSqlObject($delete)->execute();
        } catch (InvalidQueryException $e) {
            throw $e;
        }

        return $result->getAffectedRows();
    }

    public function hasInvite(string $sharedSpaceId, string $email): bool
    {
        $result = $this->dbWrapper->select(self::SHARED_SPACE_INVITES, [
            'sharedSpaceId' => $sharedSpaceId,
            'email'         => $email,
        ], [
            'columns' => ['id'],
            'limit'   => 1,
        ]);

        if (!$result->isQueryResult() || $result->count() !== 1) {
            return false;
        }

        return true;
    }

    public function countMembers(string $sharedSpaceId): int
    {
        $result = $this->dbWrapper->select(self::SHARED_SPACE_MEMBERS, [
            'sharedSpaceId' => $sharedSpaceId,
        ], [
            'columns' => ['id'],
        ]);

        if (!$result->isQueryResult()) {
            return 0;
        }

        return $result->count();
    }

    public function hasOtherAdmin(string $sharedSpaceId, string $userId): bool
    {
        $sql = $this->dbWrapper->createSql();
        $select = $sql->select(self::SHARED_SPACE_MEMBERS)
            ->where((new Predicate())
                    ->notEqualTo('userId', $userId)
                    ->equalTo('sharedSpaceId', $sharedSpaceId)
                    ->equalTo('isAdmin', true))
            ->columns(['id'])
            ->limit(1);

        $result = $sql->prepareStatementForSqlObject($select)->execute();

        if (!$result->isQueryResult()) {
            return false;
        }

        return $result->count() > 0;
    }

    /**
     * @inheritDoc
     */
    public function deleteSharedSpace(string $sharedSpaceId): void
    {
        $sql = $this->dbWrapper->createSql();
        $delete = $sql
            ->delete(self::SHARED_SPACE)
            ->where(['id' => $sharedSpaceId]);

        try {
            $result = $sql->prepareStatementForSqlObject($delete)->execute();
        } catch (InvalidQueryException $e) {
            throw $e;
        }

        if ($result->getAffectedRows() !== 1) {
            throw new SharedSpaceNotFoundException();
        }
    }

    /**
     * @inheritDoc
     */
    public function matchSharedSpaces(string $fullOrPartialName, array $options = []): array
    {
        $offset = 0;
        $limit = 20;

        if (isset($options['offset'])) {
            $offset = intval($options['offset']);
        }

        if (isset($options['limit'])) {
            $limit = intval($options['limit']);
        }

        $sql = $this->dbWrapper->createSql();

        $select = $sql->select()
            ->from(['sharedSpace' => self::SHARED_SPACE])
            ->where([
                new Like('sharedSpace.name', '%' . $fullOrPartialName . '%')
            ])
            ->columns([
                'sharedSpaceId'   => 'id',
                'sharedSpaceName' => 'name',
                'created',
                'lpaCount' => new Expression(
                    '(SELECT COUNT(DISTINCT id) FROM ' . ApplicationData::APPLICATIONS_TABLE . ' WHERE "sharedSpaceId" = "sharedSpace"."id")'
                ),
                'memberCount' => new Expression(
                    '(SELECT COUNT(DISTINCT "userId") FROM ' . self::SHARED_SPACE_MEMBERS . ' WHERE "sharedSpaceId" = "sharedSpace"."id")'
                ),
                'total' => new Expression('COUNT(*) OVER()'),
            ])
            ->order('sharedSpace.name ASC')
            ->offset($offset)
            ->limit($limit);

        $rows = iterator_to_array($sql->prepareStatementForSqlObject($select)->execute(), false);

        return [
            'results' => array_map(fn ($value) => [
                'sharedSpaceId' => $value['sharedSpaceId'],
                'sharedSpaceName' => $value['sharedSpaceName'],
                'created' => new DateTime($value['created']),
                'lpaCount' => $value['lpaCount'],
                'memberCount' => $value['memberCount'],
            ], $rows),
            'total' => empty($rows) ? 0 : (int) reset($rows)['total'],
        ];
    }

    public function hasExactlyOneActiveAdmin(string $sharedSpaceId): bool
    {
        $result = $this->dbWrapper->select(self::SHARED_SPACE_MEMBERS, [
            'isAdmin' => true,
            'isActive' => true,
            'sharedSpaceId' => $sharedSpaceId,
        ], [
            'columns' => ['id'],
            'limit' => 2
        ]);

        return $result->isQueryResult() && $result->count() === 1;
    }

    /**
     * @inheritDoc
     */
    public function beginTransaction(): void
    {
        $this->dbWrapper->beginTransaction();
    }

    /**
     * @inheritDoc
     */
    public function commit(): void
    {
        $this->dbWrapper->commit();
    }

    /**
     * @inheritDoc
     */
    public function rollback(): void
    {
        $this->dbWrapper->rollback();
    }

    private static function normaliseSharedSpaceName(string $name): string
    {
        return str_replace(['‘', '’', '“', '”'], ['\'', '\'', '"', '"'], $name);
    }
}
