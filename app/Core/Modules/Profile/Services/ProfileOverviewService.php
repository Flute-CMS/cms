<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Services;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Support\ProfileOverviewCard;
use Flute\Core\Modules\Profile\Support\ProfileOverviewLayout;
use Flute\Core\Modules\Profile\Support\ProfileOverviewSection;
use Flute\Core\Support\Concerns\DefersRegistration;
use Illuminate\Support\Collection;

class ProfileOverviewService
{
    use DefersRegistration;

    public const DEFAULT_SECTION = 'general';

    protected Collection $cards;

    protected Collection $sections;

    /**
     * @param array<string, mixed>|null $settings a fixed arrangement instead of the stored one
     */
    public function __construct(
        private readonly ?array $settings = null,
    ) {
        $this->cards = collect();
        $this->sections = collect();
    }

    /** @param ProfileOverviewCard|class-string<ProfileOverviewCard> $card */
    public function registerCard(ProfileOverviewCard|string $card): void
    {
        $this->defer($card, $this->admit(...));
    }

    private function admit(ProfileOverviewCard $card): void
    {
        $this->cards->forget($card->getId());
        $this->cards->put($card->getId(), $card);
    }

    public function registerSection(ProfileOverviewSection $section): void
    {
        $this->sections->forget($section->id);
        $this->sections->put($section->id, $section);
    }

    /**
     * Every registered card, in display order, whoever may view it.
     *
     * @return Collection<int,ProfileOverviewCard>
     */
    public function allCards(): Collection
    {
        $this->settle($this->admit(...));

        return $this->cards->sortBy(static fn(ProfileOverviewCard $card) => $card->getOrder())->values();
    }

    /**
     * @return Collection<int,ProfileOverviewCard>
     */
    public function getCards(User $user, ?string $section = null): Collection
    {
        return $this
            ->visible($user)
            ->filter(static fn(ProfileOverviewCard $card) => $section === null || $card->getSection() === $section)
            ->values();
    }

    /** Cards drawn with the page; the rest of the overview loads as the visitor scrolls near it. */
    public const EAGER_TILES = 3;

    public function settings(): ProfileOverviewLayout
    {
        return ProfileOverviewLayout::parse($this->settings ?? config('profile.overview'));
    }

    /**
     * Every card the owner can arrange, hidden ones included, in the order the overview draws them.
     *
     * @return Collection<int,ProfileOverviewCard>
     */
    public function arrangeable(): Collection
    {
        return $this->ordered(null, $this->settings());
    }

    /**
     * One grid in the owner's order. Only the leading tiles are asked `canView` now; from the first wide block or the
     * fourth tile on, cards are `lazy` ids asked when they near the screen ({@see only()}).
     *
     * @return array{cards: Collection<int,ProfileOverviewCard>, lazy: list<string>, skeletons: list<int>, settings: ProfileOverviewLayout}
     */
    public function layout(User $user): array
    {
        $settings = $this->settings();
        $cards = [];
        $lazy = [];
        $skeletons = [];

        foreach ($this->ordered($user, $settings) as $card) {
            $id = $card->getId();
            if ($settings->isHidden($id)) {
                continue;
            }
            if ($lazy === [] && !$card->isWide() && count($cards) < self::EAGER_TILES) {
                if ($card->canView($user)) {
                    $cards[] = $card;
                }

                continue;
            }
            $lazy[] = $id;
            // One row of skeletons holds the lazy tiles' place.
            if (!$card->isWide() && count($skeletons) < 3) {
                $skeletons[] = $settings->span($id, false);
            }
        }

        return ['cards' => collect($cards), 'lazy' => $lazy, 'skeletons' => $skeletons, 'settings' => $settings];
    }

    /**
     * The cards among `$ids` this viewer may see, in the owner's order: the answer to the lazy placeholder.
     *
     * @param list<string> $ids
     * @return list<ProfileOverviewCard>
     */
    public function only(User $user, array $ids): array
    {
        $settings = $this->settings();
        $cards = [];
        foreach ($this->ordered($user, $settings) as $card) {
            $id = $card->getId();
            if (in_array($id, $ids, true) && !$settings->isHidden($id) && $card->canView($user)) {
                $cards[] = $card;
            }
        }

        return $cards;
    }

    /**
     * Cards the owner placed, in that order; then the rest in section → card order, tiles before wide blocks.
     * Without a user: every section, for the admin editor.
     *
     * @return Collection<int,ProfileOverviewCard>
     */
    private function ordered(?User $user, ProfileOverviewLayout $settings): Collection
    {
        $all = $this->allCards();
        $sections = $user === null
            ? $this->sections->sortBy(static fn(ProfileOverviewSection $section) => $section->order)->values()
            : $this->sectionsFor($user, $all);
        $base = $sections->isEmpty()
            ? $all
            : $sections->flatMap(static fn(ProfileOverviewSection $section) => $all->filter(
                static fn(ProfileOverviewCard $card) => $card->getSection() === $section->id,
            ));

        return $base
            ->values()
            ->sortBy(static fn(ProfileOverviewCard $card, int $index) => [
                $settings->position($card->getId()) ?? PHP_INT_MAX,
                $card->isWide(),
                $index,
            ])
            ->values();
    }

    /**
     * Sections that are visible AND actually have cards for this user.
     *
     * @return Collection<int,ProfileOverviewSection>
     */
    public function getSections(User $user): Collection
    {
        return $this->sectionsFor($user, $this->visible($user));
    }

    /**
     * Cards this user may see, in card order. `canView` of a card often loads the card's data,
     * so it runs once per card, not once per section asked.
     *
     * @return Collection<int,ProfileOverviewCard>
     */
    private function visible(User $user): Collection
    {
        $this->settle($this->admit(...));

        return $this->cards
            ->filter(static fn(ProfileOverviewCard $card) => $card->canView($user))
            ->sortBy(static fn(ProfileOverviewCard $card) => $card->getOrder())
            ->values();
    }

    /**
     * @param Collection<int,ProfileOverviewCard> $visible
     * @return Collection<int,ProfileOverviewSection>
     */
    private function sectionsFor(User $user, Collection $visible): Collection
    {
        $filled = $visible->map(static fn(ProfileOverviewCard $card) => $card->getSection())->unique();

        return $this->sections
            ->filter(static fn(ProfileOverviewSection $section) => $section->canView($user))
            ->filter(static fn(ProfileOverviewSection $section) => $filled->contains($section->id))
            ->sortBy(static fn(ProfileOverviewSection $section) => $section->order)
            ->values();
    }
}
