<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Notification;
use Flute\Core\Database\Entities\User;
use Flute\Core\Privacy\Jobs\EraseUserDataJob;
use Flute\Core\Privacy\Jobs\ExportUserDataJob;
use Flute\Core\Privacy\Support\GdprPaths;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * GDPR export and erase against the real MySQL: export yields the personal sections; erase hard-deletes PII and anonymises the user, keeping the ledger.
 * Run inside the flute-app container:
 *   docker exec -e APP_ENV=test -e FLUTE_TESTING=1 flute-app sh -lc \
 *     'cd /var/www/html && vendor/bin/phpunit --filter PrivacyEraseIntegrationTest'
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PrivacyEraseIntegrationTest extends IntegrationTestCase
{
    public function test_export_job_writes_archive_with_expected_sections(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        $email = 'phpunit_gdpr_exp_' . bin2hex(random_bytes(8)) . '@example.test';
        $token = 'tok' . bin2hex(random_bytes(6));
        $userId = $this->seedUser($email);
        $path = GdprPaths::exportFile($userId, $token);

        try {
            $this->seedNotification($userId);
            $this->seedInvoiceWithPromo($app->get(DatabaseInterface::class), $userId);

            /** @var ExportUserDataJob $job */
            $job = $app->get(ExportUserDataJob::class);
            $job->handle(['user_id' => $userId, 'token' => $token]);

            self::assertFileExists($path);

            $archive = json_decode((string) file_get_contents($path), true);
            self::assertIsArray($archive);
            self::assertSame($userId, $archive['user_id']);

            $sections = $archive['data'];
            foreach ([
                'profile',
                'roles',
                'social_networks',
                'balance_history',
                'payments',
                'notifications',
                'devices',
            ] as $key) {
                self::assertArrayHasKey($key, $sections, "Export must contain the {$key} section.");
            }

            self::assertSame($email, $sections['profile']['email']);
            self::assertNotEmpty($sections['notifications'], 'Seeded notification must appear in the export.');
            self::assertNotEmpty($sections['payments'], 'Seeded invoice must appear in the export.');
        } finally {
            @unlink($path);
            $this->purgeUser($app->get(DatabaseInterface::class), $userId, $email);
        }
    }

    public function test_erase_job_hard_deletes_pii_but_keeps_ledger(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        /** @var DatabaseInterface $db */
        $db = $app->get(DatabaseInterface::class);
        $prefix = (string) $db->getPrefix();

        $email = 'phpunit_gdpr_era_' . bin2hex(random_bytes(8)) . '@example.test';
        $userId = $this->seedUser($email, withBalance: true);

        try {
            $this->seedNotification($userId);
            $this->seedInvoiceWithPromo($db, $userId);

            $ledgerBefore = (int) $db->query(
                "SELECT COUNT(*) AS c FROM `{$prefix}balance_histories` WHERE `user_id` = ?",
                [$userId],
            )->fetch()['c'];
            self::assertGreaterThanOrEqual(1, $ledgerBefore, 'Ledger must be seeded before erase.');

            /** @var EraseUserDataJob $job */
            $job = $app->get(EraseUserDataJob::class);
            $job->handle(['user_id' => $userId, 'confirmed' => true, 'token' => 'tok']);

            $notifLeft = (int) $db->query(
                "SELECT COUNT(*) AS c FROM `{$prefix}notifications` WHERE `user_id` = ?",
                [$userId],
            )->fetch()['c'];
            self::assertSame(0, $notifLeft, 'Notifications (PII) must be hard-deleted.');

            $promoUsageLeft = (int) $db->query(
                "SELECT COUNT(*) AS c FROM `{$prefix}promo_code_usages` WHERE `user_id` = ?",
                [$userId],
            )->fetch()['c'];
            self::assertSame(0, $promoUsageLeft, 'Promo redemptions (PII) must be hard-deleted.');

            $ledgerAfter = (int) $db->query(
                "SELECT COUNT(*) AS c FROM `{$prefix}balance_histories` WHERE `user_id` = ?",
                [$userId],
            )->fetch()['c'];
            self::assertSame($ledgerBefore, $ledgerAfter, 'Financial ledger must be retained.');

            // Payment invoices retained (accounting), but their freeform PSP JSON scrubbed.
            $invoiceRow = $db->query(
                "SELECT `additional` FROM `{$prefix}payment_invoices` WHERE `user_id` = ?",
                [$userId],
            )->fetch();
            self::assertIsArray($invoiceRow, 'Payment invoice must be retained (accounting record).');
            self::assertNull($invoiceRow['additional'], 'Invoice PSP payload (possible PII) must be scrubbed.');

            // User row anonymised + tombstoned (raw read bypasses SoftDelete scope).
            $row = $db->query(
                "SELECT `name`, `email`, `login`, `password`, `deleted_at` FROM `{$prefix}users` WHERE `id` = ?",
                [$userId],
            )->fetch();
            self::assertIsArray($row);
            self::assertNull($row['email'], 'Email PII must be cleared.');
            self::assertNull($row['login']);
            self::assertNull($row['password']);
            self::assertNotNull($row['deleted_at'], 'User row must be tombstoned.');
            self::assertSame('deleted_user_' . $userId, $row['name']);
        } finally {
            $this->purgeUser($db, $userId, $email);
        }
    }

    public function test_erase_keeps_the_blocks_the_account_issued_and_unlinks_its_player(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        /** @var DatabaseInterface $db */
        $db = $app->get(DatabaseInterface::class);
        $prefix = (string) $db->getPrefix();

        $email = 'phpunit_gdpr_blk_' . bin2hex(random_bytes(8)) . '@example.test';
        $otherEmail = 'phpunit_gdpr_oth_' . bin2hex(random_bytes(8)) . '@example.test';
        $userId = $this->seedUser($email);
        $otherId = $this->seedUser($otherEmail);
        $playerId = 0;

        try {
            $now = date('Y-m-d H:i:s');
            $db->execute(
                "INSERT INTO `{$prefix}user_blocks` (`user_id`, `blockedBy_id`, `reason`, `blocked_from`, `is_active`) VALUES (?, ?, 'phpunit', ?, 1), (?, ?, 'phpunit', ?, 1)",
                [$otherId, $userId, $now, $userId, $otherId, $now],
            );
            $db->execute("INSERT INTO `{$prefix}players` (`name`, `created_at`) VALUES ('PHPUnit GDPR', ?)", [$now]);
            $playerId = (int) $db->query("SELECT MAX(`id`) AS id FROM `{$prefix}players`")->fetch()['id'];
            $db->execute(
                "INSERT INTO `{$prefix}player_identities` (`player_id`, `type`, `external_ref`, `created_at`) VALUES (?, 'user', ?, ?)",
                [$playerId, (string) $userId, $now],
            );

            $app->get(EraseUserDataJob::class)->handle(['user_id' => $userId, 'confirmed' => true]);

            $blocks = $db->query(
                "SELECT `user_id` FROM `{$prefix}user_blocks` WHERE `user_id` IN (?, ?)",
                [$userId, $otherId],
            )->fetchAll();
            self::assertSame([$otherId], array_map(static fn(array $r): int => (int) $r['user_id'], $blocks));
            self::assertNull(
                $db->query("SELECT `name` FROM `{$prefix}players` WHERE `id` = ?", [$playerId])->fetch()['name'],
            );
            self::assertSame(
                0,
                (int) $db->query(
                    "SELECT COUNT(*) AS c FROM `{$prefix}player_identities` WHERE `player_id` = ?",
                    [$playerId],
                )->fetch()['c'],
            );
        } finally {
            $db->execute("DELETE FROM `{$prefix}user_blocks` WHERE `user_id` IN (?, ?)", [$userId, $otherId]);
            $db->execute("DELETE FROM `{$prefix}player_identities` WHERE `player_id` = ?", [$playerId]);
            $db->execute("DELETE FROM `{$prefix}players` WHERE `id` = ?", [$playerId]);
            $this->purgeUser($db, $userId, $email);
            $this->purgeUser($db, $otherId, $otherEmail);
        }
    }

    public function test_erase_job_is_noop_without_confirmation(): void
    {
        $app = $this->bootApp();
        $app->get(DatabaseConnection::class)->getOrm();

        /** @var DatabaseInterface $db */
        $db = $app->get(DatabaseInterface::class);
        $prefix = (string) $db->getPrefix();

        $email = 'phpunit_gdpr_noc_' . bin2hex(random_bytes(8)) . '@example.test';
        $userId = $this->seedUser($email);

        try {
            /** @var EraseUserDataJob $job */
            $job = $app->get(EraseUserDataJob::class);
            $job->handle(['user_id' => $userId]); // no `confirmed`

            $row = $db->query("SELECT `email`, `deleted_at` FROM `{$prefix}users` WHERE `id` = ?", [$userId])->fetch();
            self::assertSame($email, $row['email'], 'Unconfirmed erase must not touch the user.');
            self::assertNull($row['deleted_at']);
        } finally {
            $this->purgeUser($db, $userId, $email);
        }
    }

    private function seedUser(string $email, bool $withBalance = false): int
    {
        $user = new User();
        $user->name = 'PHPUnit GDPR';
        $user->email = $email;
        $user->login = $email;
        $user->verified = true;
        $user->approved = true;
        $user->balance = 0.0;
        $user->save();

        $stored = User::query()->where('email', $email)->fetchOne();
        self::assertInstanceOf(User::class, $stored);

        if ($withBalance) {
            user()->topup(50.0, $stored, 'phpunit', 'topup');
        }

        return $stored->id;
    }

    private function seedNotification(int $userId): void
    {
        $user = User::findByPK($userId);
        self::assertInstanceOf(User::class, $user);

        $notification = new Notification();
        $notification->title = 'PHPUnit GDPR';
        $notification->content = 'personal';
        $notification->type = 'text';
        $notification->user = $user;
        $notification->save();
    }

    /**
     * Raw SQL on purpose: the `additional` column carries a `json_valid` CHECK
     * constraint and the ActiveRecord write path does not encode a PHP array into
     * it, and the AR primary key is not refreshed onto the instance after save —
     * direct inserts give a valid JSON payload and reliable lastInsertId FKs.
     */
    private function seedInvoiceWithPromo(DatabaseInterface $db, int $userId): void
    {
        $prefix = (string) $db->getPrefix();
        $now = ( new \DateTimeImmutable() )->format('Y-m-d H:i:s');
        $additional = json_encode(['payer_email' => 'pii@example.test', 'payer_name' => 'John PII']);

        $db->execute(
            "INSERT INTO `{$prefix}payment_invoices`
                (gateway, transaction_id, amount, original_amount, is_paid, additional, user_id, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            ['phpunit', 'tx_' . bin2hex(random_bytes(5)), 10.0, 10.0, 1, $additional, $userId, $now],
        );
        $invoiceId = (int) $db->query(
            "SELECT MAX(`id`) AS m FROM `{$prefix}payment_invoices` WHERE `user_id` = ?",
            [$userId],
        )->fetch()['m'];

        $db->execute("INSERT INTO `{$prefix}promo_codes` (code, type, value, created_at) VALUES (?, ?, ?, ?)", [
            'PHP' . bin2hex(random_bytes(4)),
            'amount',
            5.0,
            $now,
        ]);
        $promoId = (int) $db->query("SELECT MAX(`id`) AS m FROM `{$prefix}promo_codes`")->fetch()['m'];

        $db->execute(
            "INSERT INTO `{$prefix}promo_code_usages` (used_at, promoCode_id, user_id, invoice_id) VALUES (?, ?, ?, ?)",
            [$now, $promoId, $userId, $invoiceId],
        );
    }

    private function purgeUser(DatabaseInterface $db, int $userId, string $email): void
    {
        $prefix = (string) $db->getPrefix();

        // promo_code_usages first (FK → payment_invoices), then the invoices/promos.
        $db->execute("DELETE FROM `{$prefix}promo_code_usages` WHERE `user_id` = ?", [$userId]);
        $db->execute("DELETE FROM `{$prefix}payment_invoices` WHERE `user_id` = ?", [$userId]);
        // The seeded promo codes are not user-scoped — clear the test-prefixed rows.
        $db->execute("DELETE FROM `{$prefix}promo_codes` WHERE `code` LIKE 'PHP%'");

        foreach ([
            'notifications',
            'balance_histories',
            'user_social_networks',
            'user_devices',
            'user_roles',
        ] as $table) {
            $db->execute("DELETE FROM `{$prefix}{$table}` WHERE `user_id` = ?", [$userId]);
        }

        $db->execute("UPDATE `{$prefix}audit_logs` SET `actor_id` = NULL WHERE `actor_id` = ?", [$userId]);
        $db->execute(
            "DELETE FROM `{$prefix}audit_logs` WHERE `entity` = 'user' AND `entity_id` = ?",
            [(string) $userId],
        );
        $db->execute("DELETE FROM `{$prefix}users` WHERE `id` = ?", [$userId]);

        // Defensive: also nuke any stray row by the unique email.
        $db->execute("DELETE FROM `{$prefix}users` WHERE `email` = ?", [$email]);
    }
}
