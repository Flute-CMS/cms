<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;
use RuntimeException;

/** An encrypted TOTP secret is 256 characters: it never fit the old varchar(255). */
class OrmDefaultUsersTwoFactorSecretText extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        $this->table('users')
        ->alterColumn('two_factor_secret', 'text', ['nullable' => true, 'defaultValue' => null, 'comment' => ''])
        ->update();
    }

    public function down(): void
    {
        $db = $this->database();
        $quote = $db->getDriver()->getQueryCompiler()->quoteIdentifier(...);
        $longest = (int) $db
            ->query(sprintf('SELECT MAX(LENGTH(%s)) AS m FROM %s', $quote('two_factor_secret'), $quote($db->getPrefix() . 'users')))
            ->fetchColumn();
        if ($longest > 255) {
            throw new RuntimeException(
                'users.two_factor_secret holds values longer than 255 characters (encrypted secrets); '
                . 'narrowing it would cut them and break two-factor sign-in. Nothing was changed.',
            );
        }

        $this->table('users')
        ->alterColumn('two_factor_secret', 'string', [
            'nullable' => true,
            'defaultValue' => null,
            'size' => 255,
            'comment' => '',
        ])
        ->update();
    }
}
