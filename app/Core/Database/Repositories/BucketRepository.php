<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Repositories;

use Cycle\Database\Exception\StatementException\ConstrainException;
use Cycle\ORM\Select\Repository;
use Flute\Core\Database\Entities\Bucket;

/** @extends Repository<Bucket> */
class BucketRepository extends Repository
{
    public function findById(string $id): ?Bucket
    {
        return $this->select()->where(['id' => $id])->fetchOne();
    }

    /**
     * Locking read (FOR UPDATE): concurrent throttle checks on one key serialize on the row. Must run inside a transaction.
     */
    public function findByIdForUpdate(string $id): ?Bucket
    {
        return $this->select()->where(['id' => $id])->forUpdate()->fetchOne();
    }

    /**
     * Inserts a full bucket unless the row exists; call it outside the transaction that found the row missing.
     */
    public function create(string $id, int $tokens, int $replenishedAt): bool
    {
        try {
            db()
                ->insert('buckets')
                ->values([
                    'id' => $id,
                    'tokens' => $tokens,
                    'replenished_at' => $replenishedAt,
                    'expires_at' => $replenishedAt + 60,
                ])
                ->run();

            return true;
        } catch (ConstrainException) {
            return false;
        }
    }

    public function save(Bucket $bucket): void
    {
        transaction($bucket)->run();
    }
}
