<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation;

use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use DateTimeInterface;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\WriteRestriction;
use Flute\Core\Moderation\Events\WriteRestrictionApplied;
use Flute\Core\Moderation\Events\WriteRestrictionLifted;
use Flute\Core\Moderation\Exceptions\ModerationDenied;
use Flute\Core\Moderation\Exceptions\WriteRestrictedException;
use Flute\Core\Moderation\Values\Evidence;
use Flute\Core\Players\Presence\PresenceLedger;
use Flute\Core\Runtime\RequestMark;
use Flute\Core\Services\AuditLogService;
use Throwable;

/**
 * "May read, may not write": the one place that issues, lifts and checks a write restriction. Account blocks (UserBlock) are separate.
 */
final class WriteRestrictions
{
    public const PERMISSION = 'admin.moderation';
    public const VIEW_PERMISSION = 'admin.moderation.view';

    public const MAX_REASON = 1000;

    private const SCOPE_PATTERN = '/\A(?:\*|[a-z][a-z0-9_.-]{0,47})\z/';

    /** @var array<string, string> scope => label key */
    private array $scopes = [];

    /** @var array<int, list<WriteRestriction>> what a card shows, read once a request; never what {@see active()} checks */
    private array $shown = [];

    private readonly RequestMark $request;

    public function __construct(
        private readonly AuditLogService $audit,
    ) {
        $this->request = new RequestMark();
    }

    /** Declares a scope so the form can offer it; an undeclared scope still works when a caller passes it. */
    public function registerScope(string $scope, string $labelKey): void
    {
        if ($scope !== WriteRestriction::ANY_SCOPE && preg_match(self::SCOPE_PATTERN, $scope) === 1) {
            $this->scopes[$scope] = $labelKey;
        }
    }

    /** @return array<string, string> scope => label key, the whole site first */
    public function scopes(): array
    {
        return [WriteRestriction::ANY_SCOPE => 'moderation.scope.any'] + $this->scopes;
    }

    public function scopeLabel(string $scope): string
    {
        return __($this->scopes()[$scope] ?? $scope);
    }

    /**
     * Whether `$by` may restrict `$target` or lift what `$target` has: never oneself, and only
     * someone of a strictly lower role priority unless `$by` is a superuser.
     */
    public static function outranks(User $by, User $target): bool
    {
        if (!isset($by->id, $target->id) || $by->id === $target->id) {
            return false;
        }

        return (
            $by->hasPermission('admin.boss')
            || user()->getHighestPriority($by) > user()->getHighestPriority($target)
        );
    }

    /**
     * @param ?DateTimeInterface $until null = until lifted
     * @param ?User $by null = the system; a moderator must outrank the target
     * @param ?string $origin what caused it (`report:15`), for {@see liftByOrigin()}
     * @throws ModerationDenied `scope`, `reason`, `until` or `rank`
     */
    public function restrict(
        User $target,
        string $scope,
        ?DateTimeInterface $until,
        string $reason,
        ?User $by = null,
        ?string $origin = null,
        ?string $reasonUrl = null,
    ): WriteRestriction {
        $reason = trim($reason);
        $now = new DateTimeImmutable();
        $until = $until === null ? null : DateTimeImmutable::createFromInterface($until);
        if (preg_match(self::SCOPE_PATTERN, $scope) !== 1) {
            throw new ModerationDenied('scope');
        }
        if ($reason === '' || mb_strlen($reason) > self::MAX_REASON) {
            throw new ModerationDenied('reason');
        }
        if ($until !== null && $until <= $now) {
            throw new ModerationDenied('until');
        }
        if ($by !== null && !self::outranks($by, $target)) {
            throw new ModerationDenied('rank');
        }

        $row = new WriteRestriction();
        $row->userId = $target->id;
        $row->scope = $scope;
        $row->reason = $reason;
        $row->reasonUrl = $reasonUrl === null ? null : Evidence::safeUrl(mb_substr($reasonUrl, 0, 255));
        $row->until = $until;
        $row->createdBy = $by?->id;
        $row->origin = $origin === null || $origin === '' ? null : mb_substr($origin, 0, 64);
        $row->createdAt = $now;
        $row->saveOrFail();
        unset($this->shown[$row->userId]);

        $this->audit->record(
            'moderation.restriction.created',
            'write_restriction',
            $row->id,
            [
                'user' => $row->userId,
                'scope' => $scope,
                'until' => $until?->format(DATE_ATOM),
                'origin' => $row->origin,
            ],
            $by,
        );
        self::after(static fn() => events()->dispatch(
            new WriteRestrictionApplied($row->id, $row->userId, $scope, $row->kind, $until, $row->origin, $by?->id),
            WriteRestrictionApplied::NAME,
        ));
        self::after(fn() => $this->notify($target, $row));

        return $row;
    }

    /**
     * False when it was not in force any more.
     *
     * @throws ModerationDenied `rank` when `$by` does not outrank the restricted user
     */
    public function lift(WriteRestriction $restriction, ?User $by = null, string $reason = ''): bool
    {
        if (!$restriction->isActive()) {
            return false;
        }
        if ($by !== null) {
            $target = User::findByPK($restriction->userId);
            if ($target instanceof User && !self::outranks($by, $target)) {
                throw new ModerationDenied('rank');
            }
        }

        $restriction->liftedAt = new DateTimeImmutable();
        $restriction->liftedBy = $by?->id;
        $restriction->liftReason = trim($reason) === '' ? null : mb_substr(trim($reason), 0, 255);
        $restriction->saveOrFail();
        unset($this->shown[$restriction->userId]);

        $this->audit->record(
            'moderation.restriction.lifted',
            'write_restriction',
            $restriction->id,
            [
                'user' => $restriction->userId,
                'scope' => $restriction->scope,
                'origin' => $restriction->origin,
            ],
            $by,
        );
        self::after(static fn() => events()->dispatch(
            new WriteRestrictionLifted(
                $restriction->id,
                $restriction->userId,
                $restriction->scope,
                $restriction->origin,
                $by?->id,
            ),
            WriteRestrictionLifted::NAME,
        ));

        return true;
    }

    /** Lifts everything in force that this origin caused, e.g. when its punishment is revoked. */
    public function liftByOrigin(string $origin, ?User $by = null): int
    {
        if ($origin === '') {
            return 0;
        }

        $lifted = 0;
        foreach ($this->inForce()->where('origin', $origin)->fetchAll() as $restriction) {
            $lifted += (int) $this->lift($restriction, $by);
        }

        return $lifted;
    }

    /** @throws WriteRestrictedException with a translated message naming the term and the reason */
    public function assertCanWrite(User $user, string $scope): void
    {
        $restriction = $this->active($user, $scope);
        if ($restriction !== null) {
            throw new WriteRestrictedException($restriction);
        }
    }

    public function isRestricted(User $user, string $scope): bool
    {
        return $this->active($user, $scope) !== null;
    }

    /** The restriction of this scope or of the whole site that ends last, or null. */
    public function active(User $user, string $scope = WriteRestriction::ANY_SCOPE): ?WriteRestriction
    {
        if (!isset($user->id)) {
            return null;
        }

        $last = null;
        $rows = $this
            ->inForce()
            ->where('userId', $user->id)
            ->where('scope', 'IN', new Parameter(array_values(array_unique([$scope, WriteRestriction::ANY_SCOPE]))))
            ->fetchAll();
        foreach ($rows as $row) {
            if ($last === null || $row->until === null || $last->until !== null && $row->until > $last->until) {
                $last = $row;
            }
        }

        return $last;
    }

    /**
     * A list of user cards calls this with its user ids before drawing them: one read for all.
     *
     * @param iterable<int|string> $userIds
     */
    public function preload(iterable $userIds): void
    {
        if ($this->request->changed()) {
            $this->shown = [];
        }

        $ids = [];
        foreach ($userIds as $id) {
            if ((int) $id > 0 && !isset($this->shown[(int) $id])) {
                $ids[(int) $id] = (int) $id;
            }
        }
        if ($ids === []) {
            return;
        }

        $this->shown += array_fill_keys($ids, []);
        foreach ($this
            ->inForce()
            ->where('userId', 'IN', new Parameter(array_values($ids)))
            ->fetchAll() as $row) {
            $this->shown[$row->userId][] = $row;
        }
    }

    /**
     * Everything in force for the user, whatever the scope; the one ending last first.
     *
     * @return list<WriteRestriction>
     */
    public function activeAll(User $user): array
    {
        if (!isset($user->id)) {
            return [];
        }

        $this->preload([$user->id]);
        $rows = $this->shown[$user->id] ?? [];
        usort(
            $rows,
            static fn(WriteRestriction $a, WriteRestriction $b): int => (
                [$b->until === null, $b->until] <=> [
                    $a->until === null,
                    $a->until,
                ]
            ),
        );

        return $rows;
    }

    /** @return list<WriteRestriction> newest first, lifted and expired included */
    public function history(User $user, int $limit = 50): array
    {
        return WriteRestriction::query()
            ->where('userId', $user->id)
            ->orderBy('id', 'DESC')
            ->limit(max(1, min(200, $limit)))
            ->fetchAll();
    }

    /**
     * Restrictions in force right now, as a query to narrow further.
     *
     * @return \Cycle\ORM\Select<WriteRestriction>
     */
    public function inForce(): \Cycle\ORM\Select
    {
        $now = new DateTimeImmutable();

        return WriteRestriction::query()
            ->where('kind', WriteRestriction::KIND_RESTRICTION)
            ->where('liftedAt', null)
            ->where(static fn($where) => $where->where('until', null)->orWhere('until', '>', $now));
    }

    /** "Forever" or the moment in the site's time zone. */
    public static function untilText(?DateTimeImmutable $until, ?string $locale = null): string
    {
        return (
            $until === null
                ? __('moderation.term.forever', [], $locale)
                : $until->setTimezone(PresenceLedger::siteZone())->format('d.m.Y H:i')
        );
    }

    private function notify(User $target, WriteRestriction $row): void
    {
        $locale = is_string($target->locale ?? null) && $target->locale !== '' ? $target->locale : null;
        $locale ??= is_string(config('lang.locale')) ? config('lang.locale') : null;
        notification()->createTextNotificationsForUserIds(
            [$target->id],
            __(
                'moderation.notify.restricted_title',
                ['scope' => __($this->scopes()[$row->scope] ?? $row->scope, [], $locale)],
                $locale,
            ),
            __(
                'moderation.notify.restricted_' . ( $row->until === null ? 'forever' : 'until' ),
                [
                    'until' => self::untilText($row->until, $locale),
                    'reason' => $row->reason,
                ],
                $locale,
            ),
            'tb.outline.message-off',
            $row->reasonUrl,
        );
    }

    /** A listener or a notification must never undo what is already stored. */
    private static function after(callable $step): void
    {
        try {
            $step();
        } catch (Throwable $e) {
            logs()->warning('Write restriction follow-up failed: ' . $e->getMessage());
        }
    }
}
