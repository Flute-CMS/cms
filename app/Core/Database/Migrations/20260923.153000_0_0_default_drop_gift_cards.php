<?php

declare(strict_types=1);

namespace Migration;

use Cycle\Migrations\Migration;

/**
 * Gift cards moved out of core (they belong in a module). Drops the voucher tables a
 * pre-release draft of 0_default_create_gift_cards_and_chargebacks created; a no-op
 * where they never existed. Nothing to restore on rollback.
 */
class OrmDefaultDropGiftCards extends Migration
{
    protected const DATABASE = 'default';

    public function up(): void
    {
        foreach (['gift_card_redemptions', 'gift_cards'] as $table) {
            if ($this->database()->hasTable($table)) {
                $this->table($table)->drop();
            }
        }
    }

    public function down(): void
    {
    }
}
