<?php

declare(strict_types = 1);

namespace Flute\Core\Privacy\Support;

use Cycle\Database\DatabaseInterface;
use Throwable;

/**
 * Sections of the export archive read straight from tables: only the columns the
 * person is entitled to — never who moderated them, nor another person's text.
 */
final class TableSections
{
    /** section => [table, column holding the user id, exported columns] */
    private const ACTIVITY = [
        'purchases' => [
            'balance_purchases',
            'user_id',
            ['source', 'reference', 'amount', 'refunded_amount', 'refunded_at', 'created_at'],
        ],
        'comments' => [
            'comments',
            'user_id',
            ['subject_type', 'subject_id', 'body', 'status', 'edited_at', 'deleted_at', 'created_at'],
        ],
        'reactions' => ['reactions', 'user_id', ['subject_type', 'subject_id', 'key', 'created_at']],
        'reports_filed' => [
            'content_reports',
            'reporter_id',
            ['subject_type', 'subject_id', 'reason_code', 'comment', 'status', 'resolved_at', 'created_at'],
        ],
        'write_restrictions' => [
            'user_write_restrictions',
            'user_id',
            ['scope', 'kind', 'reason', 'reason_url', 'until', 'lifted_at', 'lift_reason', 'created_at'],
        ],
        'telegram' => ['telegram_chats', 'user_id', ['chat_id', 'username', 'created_at']],
        'api_tokens' => [
            'personal_access_tokens',
            'user_id',
            [
                'name',
                'abilities',
                'last_used_at',
                'expires_at',
                'created_ip',
                'last_used_ip',
                'user_agent',
                'created_at',
            ],
        ],
        'game_link_codes' => [
            'link_codes',
            'user_id',
            ['identity_type', 'identity_value', 'identity_name', 'used_at', 'rejected_at', 'created_at'],
        ],
        'cosmetics' => [
            'user_cosmetics',
            'user_id',
            ['kind', 'item_id', 'source', 'price_paid', 'expires_at', 'created_at'],
        ],
        'chargebacks' => [
            'payment_chargebacks',
            'user_id',
            ['amount', 'reason', 'status', 'resolved_at', 'created_at'],
        ],
        'studio_comments' => ['studio_comments', 'author_id', ['page', 'page_title', 'body', 'created_at']],
    ];

    public function __construct(
        private readonly DatabaseInterface $database,
    ) {
    }

    /**
     * Readers, one per section, each throwing when its table cannot be read.
     *
     * @return array<string, \Closure(): list<array<string, mixed>>>
     */
    public function activity(int $userId): array
    {
        $sections = [];
        foreach (self::ACTIVITY as $section => [$table, $owner, $columns]) {
            $sections[$section] = fn(): array => $this->rows($table, $owner, $columns, $userId);
        }

        return $sections;
    }

    /**
     * The freeform `additional` PSP payload is omitted: it can carry third-party
     * data, and a non-null value does not round-trip through the entity typecast.
     *
     * @return list<array<string, mixed>>
     */
    public function payments(int $userId): array
    {
        $rows = $this->database
            ->select([
                'i.gateway',
                'i.transaction_id',
                'i.amount',
                'i.original_amount',
                'i.is_paid',
                'i.paid_at',
                'i.created_at',
                'c.code AS currency',
            ])
            ->from('payment_invoices AS i')
            ->leftJoin('currencies', 'c')
            ->on('c.id', 'i.currency_id')
            ->where('i.user_id', $userId)
            ->fetchAll();

        return array_map(static fn(array $row): array => [
            'gateway' => $row['gateway'],
            'transaction_id' => $row['transaction_id'],
            'amount' => (float) $row['amount'],
            'original_amount' => (float) $row['original_amount'],
            'currency' => $row['currency'],
            'is_paid' => (bool) $row['is_paid'],
            'paid_at' => self::date($row['paid_at']),
            'created_at' => self::date($row['created_at']),
        ], array_values($rows));
    }

    /**
     * @param list<string> $columns
     * @return list<array<string, mixed>>
     */
    private function rows(string $table, string $owner, array $columns, int $userId): array
    {
        $rows = $this->database
            ->select($columns)
            ->from($table)
            ->where($owner, $userId)
            ->orderBy('id')
            ->fetchAll();

        return array_map(static function (array $row): array {
            foreach ($row as $column => $value) {
                if ($column === 'until' || str_ends_with((string) $column, '_at')) {
                    $row[$column] = self::date($value === null ? null : (string) $value);
                }
            }

            return $row;
        }, array_values($rows));
    }

    private static function date(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return ( new \DateTimeImmutable($value) )->format(DATE_ATOM);
        } catch (Throwable) {
            return $value;
        }
    }
}
