<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/**
 * Adds `remember_tokens.mfa_passed` for installs that never got it from the
 * removed SystemHealth ensure-path. Mirrors
 * {@see \Flute\Core\Database\Entities\RememberToken::$mfa_passed}.
 */
class AddMfaPassedToRememberTokens extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        if (!$this->database()->hasTable('remember_tokens')) {
            return;
        }

        $table = $this->table('remember_tokens');

        if ($table->getSchema()->hasColumn('mfa_passed')) {
            return;
        }

        $table
            ->addColumn('mfa_passed', 'boolean', ['nullable' => false, 'defaultValue' => false])
            ->update();
    }

    public function down(): void
    {
        if (!$this->database()->hasTable('remember_tokens')) {
            return;
        }

        $table = $this->table('remember_tokens');

        if ($table->getSchema()->hasColumn('mfa_passed')) {
            $table->dropColumn('mfa_passed')->update();
        }
    }
}
