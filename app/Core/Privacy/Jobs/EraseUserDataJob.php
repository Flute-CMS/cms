<?php

declare(strict_types = 1);

namespace Flute\Core\Privacy\Jobs;

use Cycle\Database\DatabaseInterface;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\User;
use Flute\Core\Privacy\Contracts\PersonalDataContributor;
use Flute\Core\Privacy\Support\GdprPaths;
use Flute\Core\Queue\Contracts\JobInterface;
use Flute\Core\Services\AuditLogService;
use Flute\Core\Support\FileUploader;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Throwable;

/**
 * Hard-erase / anonymise a user's personal data (GDPR right-to-erasure).
 *
 * Bypasses the User SoftDelete behaviour with direct DELETE statements against
 * the real tables, so the personal rows are physically removed rather than just
 * flagged. Retention policy: the financial ledger (balance_histories) is NEVER
 * deleted — its actor reference is anonymised instead by pointing it at an
 * irreversibly-scrubbed user shell, satisfying accounting retention while
 * removing the PII.
 *
 * GUARDS (fail-closed):
 *  - runs only when the payload carries `confirmed === true` (an explicit,
 *    confirmed erasure request from {@see \Flute\Core\Privacy\PrivacyService});
 *  - never erases a privileged (admin.boss) account, re-checked at run time so
 *    a stale queued job cannot erase a since-promoted admin;
 *  - a missing/already-erased user is a silent no-op.
 */
final class EraseUserDataJob implements JobInterface
{
    /**
     * Child tables holding the user's PII, keyed by their `user_id` foreign
     * key. Every row is physically deleted. The financial ledger
     * (balance_histories) is intentionally absent — it is retained, anonymised.
     *
     * @var list<string>
     */
    private const PII_TABLES = [
        'user_social_networks',
        'user_devices',
        'remember_tokens',
        'notifications',
        'user_action_logs',
        'user_notification_settings',
        'user_consents',
        'user_roles',
        'password_reset_tokens',
        'verification_tokens',
        // Promo use is behavioural PII, not accounting: the discount stays on the retained invoice.
        'promo_code_usages',
        'telegram_chats',
        'reactions',
        'inbox_claims',
        // Restrictions laid on the erased account; the ones it issued to others stay in force.
        'user_write_restrictions',
        'personal_access_tokens',
        'oauth_auth_codes',
        'oauth_refresh_tokens',
        'link_codes',
        // Owned cosmetics are entitlements; what was paid for them stays in balance_purchases.
        'user_cosmetics',
        'announcement_dismissals',
    ];

    /**
     * Rows that are someone else's context — a thread others answered in, a moderation
     * record about another person — keep their text and lose the link to the account.
     * Site artefacts the account made as staff (a webhook, an OAuth app, a published version, a broadcast)
     * keep working without their author. `content_reports.reporter_id` and `staff_notes.author_user_id` are
     * NOT NULL, and `balance_purchases` and `payment_chargebacks` are ledgers: those stay on the scrubbed shell.
     *
     * @var array<string, list<string>> table => nullable columns naming the user
     */
    private const DETACHED = [
        'comments' => ['user_id'],
        'content_reports' => ['subject_owner_id', 'resolved_by'],
        'user_write_restrictions' => ['created_by', 'lifted_by'],
        'studio_comments' => ['author_id', 'resolved_by'],
        'payment_chargebacks' => ['resolvedBy_id'],
        'payment_reversals' => ['actor_id'],
        'webhook_subscriptions' => ['user_id'],
        'oauth_clients' => ['user_id'],
        'site_versions' => ['user_id'],
        'notification_broadcasts' => ['author_id'],
    ];

    public function __construct(
        private readonly DatabaseInterface $database,
        private readonly AuditLogService $audit,
        private readonly SurfaceRegistry $surfaces,
    ) {
    }

    public function handle(array $payload): void
    {
        $userId = (int) ( $payload['user_id'] ?? 0 );
        $confirmed = ( $payload['confirmed'] ?? false ) === true;

        if ($userId <= 0 || !$confirmed) {
            return;
        }

        $user = User::findByPK($userId);
        if (!$user instanceof User) {
            return;
        }

        // Re-check the protection guard at run time — never trust the payload
        // alone for so destructive an action.
        if ($user->hasPermission('admin.boss')) {
            $this->audit->record('privacy.erase_refused', 'user', $userId, ['reason' => 'protected_account']);

            return;
        }

        $this->audit->record('privacy.erase_requested', 'user', $userId, [
            'token' => is_string($payload['token'] ?? null) ? $payload['token'] : null,
        ]);

        // All-or-nothing: a mid-way failure must not strand the user row with
        // live PII (email/password/2FA) while the child rows are already gone.
        $this->database->begin();

        try {
            // Modules first: they may still need the rows the core is about to remove.
            foreach ($this->surfaces->providersAs(
                SurfaceKeys::PRIVACY_CONTRIBUTOR,
                PersonalDataContributor::class,
            ) as $contributor) {
                $contributor->erase($user);
            }

            $this->deletePiiRows($userId);
            $this->detachAuthorship($userId);
            $this->anonymizeLedgerAndAudit($userId);
            $this->anonymizeUserShell($userId);
            $this->database->commit();
        } catch (Throwable $e) {
            $this->database->rollback();
            logs('security')->error('GDPR erase failed for user ' . $userId . ': ' . $e->getMessage());

            throw $e;
        }

        // Files and the like go only after the rows did: a rolled-back erasure keeps them.
        $this->removeFiles($user);

        foreach ($this->surfaces->providersAs(
            SurfaceKeys::PRIVACY_CONTRIBUTOR,
            PersonalDataContributor::class,
        ) as $contributor) {
            if ($contributor instanceof \Flute\Core\Privacy\Contracts\ErasesAfterCommit) {
                try {
                    $contributor->afterErase($user);
                } catch (Throwable $e) {
                    logs('security')->error('GDPR after-erase step failed: ' . $e->getMessage(), [
                        'contributor' => $contributor::class,
                    ]);
                }
            }
        }

        // Recorded with a null actor on purpose: the erased account must never
        // be the audited actor of its own erasure.
        $this->audit->record('privacy.erase_completed', 'user', $userId, [
            'ledger_retained' => true,
        ]);
    }

    /** The archives made for the user and the pictures they uploaded outlive the rows otherwise. */
    private function removeFiles(User $user): void
    {
        try {
            GdprPaths::deleteExports($user->id);

            foreach ([$user->avatar, $user->banner] as $path) {
                if (is_string($path) && str_starts_with($path, 'assets/uploads/')) {
                    app(FileUploader::class)->removeUploadedFile($path);
                }
            }
        } catch (Throwable $e) {
            logs('security')->error('GDPR erase: files left behind for user ' . $user->id . ': ' . $e->getMessage());
        }
    }

    private function deletePiiRows(int $userId): void
    {
        // Blocks the account laid on others stay in force on the scrubbed shell, like its reports and restrictions.
        $this->database->delete('user_blocks', ['user_id' => $userId])->run();
        $this->detachPlayers($userId);

        foreach (self::PII_TABLES as $table) {
            $this->database->delete($table, ['user_id' => $userId])->run();
        }
    }

    /** The game profile keeps its play time but loses the account link and the name it may have taken from it. */
    private function detachPlayers(int $userId): void
    {
        $players = $this->database
            ->select('player_id')
            ->from('player_identities')
            ->where('type', PlayerIdentity::TYPE_USER)
            ->where('external_ref', (string) $userId);
        $this->database->update('players', ['name' => null])->where('id', 'IN', $players)->run();
        $this->database->delete('player_identities', [
            'type' => PlayerIdentity::TYPE_USER,
            'external_ref' => (string) $userId,
        ])->run();
    }

    private function detachAuthorship(int $userId): void
    {
        foreach (self::DETACHED as $table => $columns) {
            foreach ($columns as $column) {
                $this->database->update($table, [$column => null], [$column => $userId])->run();
            }
        }
    }

    /**
     * Keep the financial ledger rows for retention, but detach every PII
     * back-reference. Audit actor references are nulled so historical log rows
     * no longer point at the erased person.
     */
    private function anonymizeLedgerAndAudit(int $userId): void
    {
        // balance_histories.user_id is non-nullable: the rows stay on the PII-free user shell below.
        $this->database->update('audit_logs', ['actor_id' => null], ['actor_id' => $userId])->run();

        // Invoices are retained for accounting, but their freeform `additional` JSON can hold payer PII: scrub that column only.
        $this->database->update('payment_invoices', ['additional' => null], ['user_id' => $userId])->run();

        // The journal keeps the gateway's raw request for the same payments.
        $this->database
            ->update('payment_webhook_events', ['body' => null, 'headers' => null, 'ip' => null])
            ->where(
                'transaction_id',
                'IN',
                $this->database->select('transaction_id')->from('payment_invoices')->where('user_id', $userId),
            )
            ->run();
    }

    /**
     * Irreversibly scrub the user row itself: strip every identifying column
     * and tombstone it via the SoftDelete column so it disappears from normal
     * flows while the retained ledger still resolves a (non-personal) owner.
     */
    private function anonymizeUserShell(int $userId): void
    {
        $this->database->update(
            'users',
            [
                'name' => 'deleted_user_' . $userId,
                'login' => null,
                'uri' => null,
                'email' => null,
                'pending_email' => null,
                'password' => null,
                'avatar' => null,
                'banner' => null,
                'verified' => false,
                'approved' => false,
                'hidden' => true,
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'deleted_at' => ( new \DateTimeImmutable() )->format('Y-m-d H:i:s'),
            ],
            ['id' => $userId],
        )->run();
    }
}
