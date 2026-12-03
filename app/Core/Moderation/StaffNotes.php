<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation;

use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Presence\PresenceLedger;
use InvalidArgumentException;

/**
 * Notes staff leave for each other on a player or a moderation record. One right both
 * reads and writes them; the player never sees any.
 */
final class StaffNotes
{
    public const PERMISSION = 'moderation.notes';

    public const PLAYER = 'player';
    public const ITEM = 'item';

    public const MAX_LENGTH = 2000;

    private const TABLE = 'staff_notes';

    private const SHOWN = 100;

    public function __construct(
        private readonly InboxClaims $claims,
    ) {
    }

    public static function itemKey(string $source, string $id): string
    {
        return $source . ':' . $id;
    }

    /**
     * @throws InvalidArgumentException `empty` or `too_long`
     */
    public function add(string $type, string $key, int $authorId, string $text): int
    {
        $text = trim(str_replace("\r\n", "\n", $text));
        if ($text === '' || $key === '' || !in_array($type, [self::PLAYER, self::ITEM], true)) {
            throw new InvalidArgumentException('empty');
        }
        if (mb_strlen($text) > self::MAX_LENGTH) {
            throw new InvalidArgumentException('too_long');
        }

        return (int) db()
            ->insert(self::TABLE)
            ->values([
                'subject_type' => $type,
                'subject_key' => $key,
                'author_user_id' => $authorId,
                'text' => $text,
                'created_at' => new DateTimeImmutable(),
            ])
            ->run();
    }

    /**
     * Notes of several subjects in one read, newest first.
     *
     * @param array<string, string> $subjects type => key
     * @return array<string, list<array{id: int, author: int, text: string, at: DateTimeImmutable}>> by type
     */
    public function rows(array $subjects): array
    {
        $out = array_fill_keys(array_keys($subjects), []);
        if ($subjects === []) {
            return $out;
        }

        $select = db()
            ->select('id', 'subject_type', 'author_user_id', 'text', 'created_at')
            ->from(self::TABLE)
            ->orderBy('id', 'DESC')
            ->limit(self::SHOWN);
        $select->where(static function ($where) use ($subjects): void {
            foreach ($subjects as $type => $key) {
                $where->orWhere(static fn($one) => $one->where('subject_type', $type)->where('subject_key', $key));
            }
        });
        foreach ($select->fetchAll() as $row) {
            $out[(string) $row['subject_type']][] = [
                'id' => (int) $row['id'],
                'author' => (int) $row['author_user_id'],
                'text' => (string) $row['text'],
                'at' => ( new DateTimeImmutable('@' . PresenceLedger::ts($row['created_at'])) )->setTimezone(
                    PresenceLedger::siteZone(),
                ),
            ];
        }

        return $out;
    }

    /**
     * @param array<string, list<array{author: int}>> $rows
     * @return list<int>
     */
    public static function authors(array $rows): array
    {
        return array_values(array_unique(array_column(array_merge(...array_values($rows)), 'author')));
    }

    /**
     * The same notes with who wrote them, the authors read in one batch.
     *
     * @param array<string, string> $subjects type => key
     * @return array{rows: array<string, list<array{id: int, author: int, text: string, at: DateTimeImmutable}>>, people: array<int, array{name: string, src: string}>}
     */
    public function list(array $subjects): array
    {
        $rows = $this->rows($subjects);

        return ['rows' => $rows, 'people' => $this->claims->people(self::authors($rows))];
    }

    /**
     * How many notes each subject of a list has, in one read.
     *
     * @param list<string> $keys
     * @return array<string, int> only subjects that have notes
     */
    public function counts(string $type, array $keys): array
    {
        $keys = array_values(array_unique($keys));
        if ($keys === []) {
            return [];
        }

        $counts = [];
        $rows = db()
            ->select('subject_key', new \Cycle\Database\Injection\Fragment('COUNT(*) AS total'))
            ->from(self::TABLE)
            ->where('subject_type', $type)
            ->where('subject_key', 'IN', new Parameter($keys))
            ->groupBy('subject_key')
            ->fetchAll();
        foreach ($rows as $row) {
            $counts[(string) $row['subject_key']] = (int) $row['total'];
        }

        return $counts;
    }

    public static function deletable(int $authorId, Actor $actor): bool
    {
        return $actor->id() === $authorId || $actor->can(Inbox::TEAM_PERMISSION);
    }

    /**
     * Removes a note of its author, or any note for whoever oversees the team. False = not theirs or gone.
     *
     * @param ?array<string, string> $subjects type => key the note must belong to: the record or player the request may see
     */
    public function delete(int $id, Actor $actor, ?array $subjects = null): bool
    {
        $row =
            db()
                ->select('subject_type', 'subject_key', 'author_user_id')
                ->from(self::TABLE)
                ->where('id', $id)
                ->fetchAll()[0] ?? null;
        if (
            $row === null
            || $subjects !== null
            && ( $subjects[(string) $row['subject_type']] ?? null ) !== (string) $row['subject_key']
            || !self::deletable((int) $row['author_user_id'], $actor)
        ) {
            return false;
        }

        db()->delete(self::TABLE)->where('id', $id)->run();

        return true;
    }
}
