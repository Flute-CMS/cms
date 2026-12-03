<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/** Data only: servers linked before the key id existed sign without their token at once. Safe to run twice. */
class OrmDefaultFillServersConnectKeyId extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $rows = $this->database()->select(['id', 'connect_token'])->from('servers')
            ->where('connect_token', '!=', null)
            ->where('connect_key_id', null)
            ->fetchAll();

        foreach ($rows as $row) {
            // Same derivation as LinkSignature::keyId(): the stored hash is the key K.
            $keyId = substr(hash('sha256', (string) $row['connect_token']), 0, 32);
            $this->database()->update('servers', ['connect_key_id' => $keyId], ['id' => $row['id']])->run();
        }
    }

    public function down(): void
    {
    }
}
