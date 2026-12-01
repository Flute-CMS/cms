<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Support;

use Flute\Core\Database\Entities\User;
use Flute\Core\Runtime\RequestMark;

/**
 * A card inside the profile «Overview» tab.
 *
 * Modules register their own with:
 * app(ProfileOverviewService::class)->registerCard(new MyCard());
 *
 * Only the first tiles are drawn with the profile; the others (and every wide block) come in one
 * request as the visitor scrolls near them ({@see \Flute\Core\Modules\Profile\Services\ProfileOverviewService::layout()}). Keep `canView`
 * cheap — a flag or one lookup — and read the card's data in `getContent` through `once()`.
 */
abstract class ProfileOverviewCard
{
    /** @var array<string, mixed> */
    private array $once = [];

    private ?RequestMark $mark = null;

    abstract public function getId(): string;

    abstract public function getTitle(): string;

    /**
     * Rendered HTML of the card body: a summary — one to three figures or a state and at
     * most one action. The full widget belongs on the module's own page; link it via getUrl().
     */
    abstract public function getContent(User $user): string;

    /** Where the card leads — the core draws the arrow in the card's head. Null: no link. */
    public function getUrl(User $user): ?string
    {
        return null;
    }

    /** Sub-tab this card belongs to; see ProfileOverviewSection. */
    public function getSection(): string
    {
        return 'general';
    }

    /** Lower numbers sort first. */
    public function getOrder(): int
    {
        return 100;
    }

    public function getIcon(): ?string
    {
        return null;
    }

    public function getSubtitle(): ?string
    {
        return null;
    }

    public function canView(User $user): bool
    {
        return true;
    }

    /** A full-width block (long lists) that pads its own body, after the tiles until the owner places it. */
    public function isWide(): bool
    {
        return false;
    }

    /**
     * What `canView()` and `getContent()` both need for one profile and viewer, computed once per
     * request: a card whose visibility depends on its data reads it once, not twice.
     *
     * @template T
     * @param callable(): T $compute
     * @return T
     */
    protected function once(User $user, callable $compute): mixed
    {
        $this->mark ??= new RequestMark();
        if ($this->mark->changed()) {
            $this->once = [];
        }
        $key = $user->id . ':' . ( user()->getCurrentUser()->id ?? 0 );

        return array_key_exists($key, $this->once) ? $this->once[$key] : ( $this->once[$key] = $compute() );
    }
}
