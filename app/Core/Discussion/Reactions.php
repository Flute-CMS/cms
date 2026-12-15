<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion;

use Cycle\Database\Exception\StatementException\ConstrainException;
use Cycle\Database\Injection\Fragment;
use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Core\Database\Entities\Comment;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\WriteRestriction;
use Flute\Core\Discussion\Emoji\EmojiCatalog;
use Flute\Core\Discussion\Emoji\EmojiKeys;
use Flute\Core\Discussion\Events\ReactionChanged;
use Flute\Core\Discussion\Exceptions\DiscussionDenied;
use Flute\Core\Discussion\Stickers\StickerCatalog;
use Flute\Core\Moderation\Exceptions\WriteRestrictedException;
use Flute\Core\Moderation\WriteRestrictions;
use InvalidArgumentException;

/**
 * Reactions on any object whose type declared a set of keys; canReact() decides who may react. Beyond the set,
 * an open type takes any emoji of the site's set and any sticker the user may use (accepts()).
 */
final class Reactions
{
    public const TABLE = 'reactions';

    /** Type of a reaction on a comment; the subject id is the comment's id. */
    public const COMMENT = 'comment';

    /** Different keys one object may carry: a free choice of emoji must not turn a row into a wall. */
    public const MAX_KINDS = 20;

    /** Offered to the admin first; any other emoji of the set may be added. */
    public const SUGGESTED_EMOJI = EmojiKeys::SUGGESTED;

    private const KEY_PATTERN = '/\A[a-z0-9_]{1,32}\z/';

    private const TYPE_PATTERN = '/\A[a-z][a-z0-9_.-]{0,47}\z/';

    /** @var array<string, array{keys: list<string>, canReact: ?callable, exclusive: bool, scope: string, label: ?string, poll: bool, free: bool}> */
    private array $sets = [];

    /** @var array<string, array{icon: string, label: string, emoji: ?string}> */
    private array $looks = [];

    public function __construct(
        private readonly CommentableRegistry $registry,
        private readonly WriteRestrictions $restrictions,
        private readonly ReactionRules $rules,
        private readonly StickerCatalog $stickers,
    ) {
    }

    /**
     * @param list<string> $keys lowercase letters, digits and `_`
     * @param ?callable(User, string): bool $canReact required for a type that is not commentable;
     *     for a commentable one it narrows the default "may read the object"
     * @param bool $exclusive one reaction of a user per object: a new key replaces the previous one
     * @param string $scope the write restriction that also stops reacting; one of the whole site always does
     * @param ?string $label what the admin reads in the per-type settings (a translation key); else the type's report label
     * @param bool $poll every key shows from the start, with its label and a zero, as answers to a question
     * @param bool $free false: only the set's own keys, no emoji picker even while the site allows free reactions
     * @throws InvalidArgumentException
     */
    public function registerSet(
        string $type,
        array $keys,
        ?callable $canReact = null,
        bool $exclusive = false,
        string $scope = WriteRestriction::ANY_SCOPE,
        ?string $label = null,
        bool $poll = false,
        bool $free = true,
    ): void {
        $keys = array_values(array_unique($keys));
        $bad = array_filter(
            $keys,
            static fn($key): bool => !is_string($key) || preg_match(self::KEY_PATTERN, $key) !== 1,
        );
        if (preg_match(self::TYPE_PATTERN, $type) !== 1 || $keys === [] || $bad !== []) {
            throw new InvalidArgumentException(sprintf('Reaction set of "%s" is malformed.', $type));
        }

        $this->sets[$type] = [
            'keys' => $keys,
            'canReact' => $canReact,
            'exclusive' => $exclusive,
            'scope' => $scope,
            'label' => $label,
            'poll' => $poll,
            'free' => $free,
        ];
    }

    public function isPoll(string $type): bool
    {
        return $this->sets[$type]['poll'] ?? false;
    }

    /**
     * How a module's own key looks; the core's keys come from `config('discussion.reactions.catalog')`.
     *
     * @param ?string $emoji drawn as this emoji of the site's set instead of the icon
     */
    public function describe(string $key, string $icon, string $label, ?string $emoji = null): void
    {
        $this->looks[$key] = ['icon' => $icon, 'label' => $label, 'emoji' => $emoji];
    }

    /** Whether the key has a look of its own: described by a module or in the core's catalogue. */
    public function describes(string $key): bool
    {
        return isset($this->looks[$key]) || is_array(config('discussion.reactions.catalog.' . $key));
    }

    /**
     * @return array{icon: string, label: string, emoji: ?string, sticker: ?int} `emoji` = drawn as that emoji of the set,
     *     `sticker` = drawn as that sticker, else the icon
     */
    public function look(string $key): array
    {
        $look = $this->looks[$key] ?? config('discussion.reactions.catalog.' . $key);
        $emoji = is_array($look) ? ( is_string($look['emoji'] ?? null) ? $look['emoji'] : null ) : self::emojiOf($key);
        $sticker = $look === null ? StickerCatalog::idOfKey($key) : null;

        return [
            'icon' => is_string($look['icon'] ?? null) ? $look['icon'] : 'sl.linear.smile-circle',
            'label' => is_string($look['label'] ?? null) ? $look['label'] : $emoji ?? $key,
            'emoji' => $emoji,
            'sticker' => $sticker,
        ];
    }

    /**
     * Every type that takes reactions, with the label its module gave (null = none given).
     *
     * @return array<string, ?string>
     */
    public function types(): array
    {
        $types = [self::COMMENT => 'discussion.comment'];
        foreach (array_keys($this->registry->all()) as $type) {
            $types[(string) $type] = null;
        }
        foreach ($this->sets as $type => $set) {
            $types[$type] = $set['label'];
        }

        return $types;
    }

    /** The key an emoji is stored under (`u1f602`, `u2764_fe0f`), or null when the text is not one emoji. */
    public static function emojiKey(string $emoji): ?string
    {
        return EmojiKeys::key($emoji);
    }

    public static function emojiOf(string $key): ?string
    {
        return EmojiKeys::emojiOf($key);
    }

    /**
     * Keys offered for a type: its own set, else the default one when the type is commentable.
     *
     * @return list<string> empty = the type takes no reactions
     */
    public function keys(string $type): array
    {
        if (!config('discussion.reactions.enabled', true) || !$this->rules->enabled($type)) {
            return [];
        }
        $own = $this->rules->keys($type);
        if ($own !== null) {
            return $own;
        }

        if (isset($this->sets[$type])) {
            return $this->sets[$type]['keys'];
        }

        return $type === self::COMMENT || $this->registry->has($type) ? self::defaults() : [];
    }

    /** Whether the viewer may see the object at all; a kind the core cannot judge answers yes. */
    public function visible(?User $viewer, string $type, string $subjectId): bool
    {
        if ($type === self::COMMENT) {
            $comment = ctype_digit($subjectId) ? Comment::findByPK((int) $subjectId) : null;

            return $comment instanceof Comment
            && $comment->isPublic()
            && $this->registry
                ->access($viewer, $comment->subjectType, $comment->subjectId)
                ->allows(CommentAccess::Read);
        }

        return (
            !$this->registry->has($type)
            || $this->registry->access($viewer, $type, $subjectId)->allows(CommentAccess::Read)
        );
    }

    public function canReact(?User $user, string $type, string $subjectId): bool
    {
        if ($user === null || $this->keys($type) === [] || $subjectId === '' || strlen($subjectId) > 64) {
            return false;
        }

        if ($type === self::COMMENT) {
            return $this->onComment($user, $subjectId);
        }

        $own = $this->sets[$type]['canReact'] ?? null;
        if ($this->registry->has($type)) {
            return (
                $this->registry->access($user, $type, $subjectId)->allows(CommentAccess::Read)
                && ( $own === null || $own($user, $subjectId) === true )
            );
        }

        return $own !== null && $own($user, $subjectId) === true;
    }

    /**
     * Sets the reaction or takes it back.
     *
     * @return bool whether it stands now
     * @throws DiscussionDenied `key` or `access`
     * @throws WriteRestrictedException
     */
    public function toggle(User $user, string $type, string $subjectId, string $key): bool
    {
        $key = $this->normalized($type, $key);
        $accepted = $this->accepts($user, $type, $key);
        // A reaction set before a key left the list is still taken back.
        if (!$accepted && !$this->stands($user, $type, $subjectId, $key)) {
            throw new DiscussionDenied('key');
        }
        if (!$this->canReact($user, $type, $subjectId)) {
            throw new DiscussionDenied('access');
        }
        foreach ($this->scopes($type, $subjectId) as $scope) {
            $this->restrictions->assertCanWrite($user, $scope);
        }

        $mine = static fn() => db()
            ->delete(self::TABLE)
            ->where('subject_type', $type)
            ->where('subject_id', $subjectId)
            ->where('user_id', $user->id);
        $added = $mine()->where('key', $key)->run() === 0;
        if ($added) {
            if (!in_array($key, $this->keys($type), true) && $this->kinds($type, $subjectId, $key) >= self::MAX_KINDS) {
                throw new DiscussionDenied('full');
            }
            if (( $this->sets[$type]['exclusive'] ?? false ) || $this->rules->exclusive($type)) {
                $mine()->run();
            }
            try {
                db()
                    ->insert(self::TABLE)
                    ->values([
                        'subject_type' => $type,
                        'subject_id' => $subjectId,
                        'user_id' => $user->id,
                        'key' => $key,
                        'created_at' => new DateTimeImmutable(),
                    ])
                    ->run();
            } catch (ConstrainException) {
                // a second click that raced this one already stored the row
                return true;
            }
        }

        events()->dispatch(new ReactionChanged($type, $subjectId, $user->id, $key, $added), ReactionChanged::NAME);

        return $added;
    }

    /** Whether a type takes keys beyond its set: not a module's set of its own keys, which is a vote, not a reaction. */
    public function open(string $type): bool
    {
        if (
            !config('discussion.reactions.free', true)
            || !( $this->sets[$type]['free'] ?? true )
            || $this->keys($type) === []
        ) {
            return false;
        }
        foreach ($this->sets[$type]['keys'] ?? [] as $key) {
            if (isset($this->looks[$key])) {
                return false;
            }
        }

        return true;
    }

    /** Whether the user may put this key on an object of the type (who may react to the object is canReact()). */
    public function accepts(User $user, string $type, string $key): bool
    {
        if (in_array($key, $this->keys($type), true)) {
            return true;
        }
        if (!$this->open($type)) {
            return false;
        }
        $sticker = StickerCatalog::idOfKey($key);
        if ($sticker !== null) {
            return (bool) config('discussion.reactions.stickers', true) && $this->stickers->usable($user, $sticker);
        }
        $emoji = self::emojiOf($key);

        return $emoji !== null && EmojiCatalog::has($emoji);
    }

    /**
     * @param list<int|string> $subjectIds
     * @return array<string, array<string, int>> subject id => key => number, only what has reactions
     */
    public function counts(string $type, array $subjectIds): array
    {
        $ids = array_values(array_unique(array_map(strval(...), $subjectIds)));
        if ($ids === []) {
            return [];
        }

        $counts = [];
        $rows = db()
            ->select('subject_id', 'key', new Fragment('COUNT(*) AS total'))
            ->from(self::TABLE)
            ->where('subject_type', $type)
            ->where('subject_id', 'IN', new Parameter($ids))
            ->groupBy('subject_id')
            ->groupBy('key')
            ->fetchAll();
        foreach ($rows as $row) {
            $counts[(string) $row['subject_id']][(string) $row['key']] = (int) $row['total'];
        }

        return $counts;
    }

    /**
     * @param list<int|string> $subjectIds
     * @return array<string, list<string>> subject id => keys this user set
     */
    public function mine(User $user, string $type, array $subjectIds): array
    {
        $ids = array_values(array_unique(array_map(strval(...), $subjectIds)));
        if ($ids === []) {
            return [];
        }

        $mine = [];
        $rows = db()
            ->select('subject_id', 'key')
            ->from(self::TABLE)
            ->where('subject_type', $type)
            ->where('subject_id', 'IN', new Parameter($ids))
            ->where('user_id', $user->id)
            ->fetchAll();
        foreach ($rows as $row) {
            $mine[(string) $row['subject_id']][] = (string) $row['key'];
        }

        return $mine;
    }

    /**
     * Subjects of a type this user reacted to, with any key or with one, newest first — a "liked by me" list.
     *
     * @return list<string>
     */
    public function subjectsOf(User $user, string $type, ?string $key = null, int $limit = 1000): array
    {
        $query = db()
            ->select('subject_id')
            ->from(self::TABLE)
            ->where('subject_type', $type)
            ->where('user_id', $user->id)
            ->groupBy('subject_id')
            ->orderBy(new Fragment('MAX(created_at)'), 'DESC')
            ->limit(max(1, $limit));
        if ($key !== null) {
            $query->where('key', $key);
        }

        return array_values(array_map(
            static fn(array $row): string => (string) $row['subject_id'],
            $query->fetchAll(),
        ));
    }

    public function purge(string $type, string $subjectId): void
    {
        db()->delete(self::TABLE)->where('subject_type', $type)->where('subject_id', $subjectId)->run();
    }

    /** One emoji is one key: the spelling of the type's set when it has the emoji, else the catalogue's. */
    private function normalized(string $type, string $key): string
    {
        $emoji = self::emojiOf($key);
        if ($emoji === null) {
            return $key;
        }
        $file = EmojiCatalog::fileKey($emoji);
        foreach ($this->keys($type) as $own) {
            $glyph = self::emojiOf($own) ?? $this->look($own)['emoji'];
            if ($glyph !== null && EmojiCatalog::fileKey($glyph) === $file) {
                return $own;
            }
        }
        $canonical = EmojiCatalog::canonical($emoji);

        return $canonical === null ? $key : self::emojiKey($canonical) ?? $key;
    }

    private function stands(User $user, string $type, string $subjectId, string $key): bool
    {
        return (
            db()
                ->select('key')
                ->from(self::TABLE)
                ->where('subject_type', $type)
                ->where('subject_id', $subjectId)
                ->where('user_id', $user->id)
                ->where('key', $key)
                ->limit(1)
                ->fetchAll() !== []
        );
    }

    /** Different keys on the object besides this one. */
    private function kinds(string $type, string $subjectId, string $key): int
    {
        $row = db()
            ->select(new Fragment('COUNT(DISTINCT `key`) AS total'))
            ->from(self::TABLE)
            ->where('subject_type', $type)
            ->where('subject_id', $subjectId)
            ->where('key', '!=', $key)
            ->fetchAll();

        return (int) ( $row[0]['total'] ?? 0 );
    }

    private function onComment(User $user, string $commentId): bool
    {
        return $this->visible($user, self::COMMENT, $commentId);
    }

    /** @return list<string> the write restrictions a reaction answers to, as a comment on the same object would */
    private function scopes(string $type, string $subjectId): array
    {
        if ($type === self::COMMENT) {
            $comment = Comment::findByPK((int) $subjectId);
            $subject = $comment instanceof Comment ? $this->registry->get($comment->subjectType) : null;

            return [CommentWriter::SCOPE, $subject?->scope() ?? WriteRestriction::ANY_SCOPE];
        }

        $own = $this->sets[$type]['scope'] ?? WriteRestriction::ANY_SCOPE;

        return [$own !== WriteRestriction::ANY_SCOPE ? $own : $this->registry->get($type)?->scope() ?? $own];
    }

    /** @return list<string> */
    private static function defaults(): array
    {
        $keys = config('discussion.reactions.default');

        return (
            is_array($keys)
                ? array_values(array_filter(
                    $keys,
                    static fn($key): bool => is_string($key) && preg_match(self::KEY_PATTERN, $key) === 1,
                ))
                : []
        );
    }
}
