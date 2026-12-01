<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Database;

use Flute\Core\Exceptions\DuplicateEmailException;
use Flute\Core\Exceptions\DuplicateLoginException;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\InMemoryUserLookupRepository;

/**
 * Temporary users count as taken for uniqueness, but are never login candidates.
 */
final class DuplicateAccountLookupTest extends FluteTestCase
{
    public function test_temporary_user_login_is_reported_as_taken(): void
    {
        $repository = $this->repository();

        $this->expectException(DuplicateLoginException::class);

        $repository->checkDuplicity('ghost');
    }

    public function test_temporary_user_email_is_reported_as_taken(): void
    {
        $repository = $this->repository();

        $this->expectException(DuplicateEmailException::class);

        $repository->checkDuplicity('ghost@example.com');
    }

    public function test_regular_user_login_is_still_reported_as_taken(): void
    {
        $this->expectException(DuplicateLoginException::class);

        $this->repository()->checkDuplicity('alice');
    }

    public function test_regular_user_email_is_still_reported_as_taken(): void
    {
        $this->expectException(DuplicateEmailException::class);

        $this->repository()->checkDuplicity('alice@example.com');
    }

    public function test_free_login_and_email_pass(): void
    {
        $repository = $this->repository();

        $repository->checkDuplicity('newcomer');
        $repository->checkDuplicity('newcomer@example.com');

        self::assertTrue(true);
    }

    public function test_login_lookups_stay_blind_to_temporary_users(): void
    {
        $repository = $this->repository();

        self::assertNull($repository->findByLogin('ghost'), 'a temporary user must not be a login candidate');
        self::assertNull($repository->findByEmail('ghost@example.com'));
        self::assertNull($repository->getByEmailOrLogin('ghost'));
        self::assertNull($repository->getByEmailOrLogin('ghost@example.com'));
    }

    public function test_login_lookups_still_resolve_regular_users(): void
    {
        $repository = $this->repository();

        self::assertNotNull($repository->findByLogin('alice'));
        self::assertNotNull($repository->findByEmail('alice@example.com'));
        self::assertNotNull($repository->getByEmailOrLogin('alice@example.com'));
    }

    private function repository(): InMemoryUserLookupRepository
    {
        return new InMemoryUserLookupRepository([
            InMemoryUserLookupRepository::user('alice', 'alice@example.com'),
            InMemoryUserLookupRepository::user('ghost', 'ghost@example.com', temporary: true),
        ]);
    }
}
