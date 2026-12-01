<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Repositories;

use Cycle\ORM\Select;
use Cycle\ORM\Select\Repository;
use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\DuplicateEmailException;
use Flute\Core\Exceptions\DuplicateLoginException;
use LogicException;
use Nette\Utils\Validators;

/**
 * @extends Repository<User>
 */
class UserRepository extends Repository
{
    public static function instance(): self
    {
        $repository = orm()->getRepository(User::class);
        if (!$repository instanceof self) {
            throw new LogicException(User::class . ' is not mapped to ' . self::class);
        }

        return $repository;
    }

    /**
     * @param string $login The login to search for.
     * @return User|null The found user or null if not found.
     */
    public function findByLogin(string $login): ?User
    {
        return $this->fetchOneBy('login', $login, includeTemporary: false);
    }

    /**
     * @param string $email The email to search for.
     * @return User|null The found user or null if not found.
     */
    public function findByEmail(string $email): ?User
    {
        return $this->fetchOneBy('email', $email, includeTemporary: false);
    }

    /**
     * Includes temporary users: a temporary account already owns its login and e-mail. Login paths stay temporary-blind.
     *
     * @param string $param The login or email to check.
     * @throws DuplicateEmailException|DuplicateLoginException If the login or email is duplicated.
     */
    public function checkDuplicity(string $param): void
    {
        $validate = $this->isEmail($param);

        $user = $this->fetchOneBy($validate ? 'email' : 'login', $param, includeTemporary: true);

        if ($user) {
            throw $validate ? new DuplicateEmailException($param) : new DuplicateLoginException($param);
        }
    }

    /**
     * Uniqueness lookup that sees temporary users (see {@see checkDuplicity()}).
     * Never use it on a login path.
     */
    public function isTaken(string $field, string $value): bool
    {
        return $this->fetchOneBy($field, $value, includeTemporary: true) !== null;
    }

    /**
     * @param string $loginOrEmail The login or email to search for.
     * @return User|null The found user or null if not found.
     */
    public function getByEmailOrLogin(string $loginOrEmail): ?User
    {
        return $this->isEmail($loginOrEmail) ? $this->findByEmail($loginOrEmail) : $this->findByLogin($loginOrEmail);
    }

    /**
     * @param string $field            'login' or 'email'
     * @param bool   $includeTemporary true only for uniqueness checks; the login
     *                                 paths must stay blind to temporary users
     */
    protected function fetchOneBy(string $field, string $value, bool $includeTemporary): ?User
    {
        $select = $includeTemporary ? $this->applySoftDeleteScope(parent::select()) : $this->select();

        return $select->where($field, $value)->fetchOne();
    }

    /** @return Select<User> */
    public function select(): Select
    {
        return $this->applySoftDeleteScope(parent::select())->where('isTemporary', false);
    }

    /**
     * Repository select including soft-deleted users, for admin restore and audit flows; bypasses the isTemporary filter.
     *
     * @return Select<User>
     */
    public function withTrashed(): Select
    {
        return parent::select()->scope(null);
    }

    /**
     * Cycle does not mount the source scope on the root loader, so the role's soft-delete read scope is wired here.
     *
     * @param Select<User> $select
     * @return Select<User>
     */
    private function applySoftDeleteScope(Select $select): Select
    {
        $scope = \Cycle\ActiveRecord\Facade::getOrm()->getSource(User::class)->getScope();

        if ($scope !== null) {
            $select->scope($scope);
        }

        return $select;
    }

    /**
     * @param string $email The string to check.
     * @return bool Returns true if the string is a valid email format, false otherwise.
     */
    protected function isEmail(string $email): bool
    {
        return Validators::isEmail($email);
    }
}
