<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Values;

use Flute\Core\Players\PlayerCard;
use Flute\Core\Surfaces\Values\Field;
use Flute\Core\Surfaces\Values\FragmentTarget;

final class QuickAction
{
    /** Where a quick action is offered: the admin card of the record, the screens outside the admin, both. */
    public const PLACE_ANY = 'any';
    public const PLACE_ADMIN = 'admin';
    public const PLACE_STAFF = 'staff';

    /**
     * @param ?string $url navigate instead of running the provider's handle()
     * @param ?FragmentTarget $fragment open this fragment in a modal instead of running handle(); wins over $url
     * @param list<Field> $fields input asked in a modal before handle() runs, validated by the core
     * @param bool $elevated the viewer re-confirms the login before handle() runs
     * @param string $visibility who gets the action outside the admin card; staff-only unless said otherwise
     * @param bool $bulk a list may run it over several selected records at once
     * @param ?string $confirmText what the action leads to, under the question `$confirm` asks
     * @param bool $secondary a row of buttons keeps it out of sight, under its «…»; a menu lists it as any other
     * @param string $place one of the `PLACE_*`: an action whose result only the admin can show (an admin surface) stays there
     * @param string $group the section of the admin card's action menu, one of `PlayerTab::GROUP_*`; any other value lands in "Other"
     * @param ?array{id: string, ...} $adminSurface the admin card opens this admin surface (id plus its query params) without running handle() first
     */
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly string $icon = '',
        public readonly string $variant = 'default',
        public readonly ?string $confirm = null,
        public readonly int $order = 100,
        public readonly ?string $url = null,
        public readonly ?FragmentTarget $fragment = null,
        public readonly array $fields = [],
        public readonly bool $elevated = false,
        public readonly string $visibility = Audience::STAFF,
        public readonly bool $bulk = false,
        public readonly ?string $confirmText = null,
        public readonly bool $secondary = false,
        public readonly string $place = self::PLACE_ANY,
        public readonly string $group = '',
        public readonly ?array $adminSurface = null,
    ) {
    }

    /**
     * Fills `{server_id}`, `{message_id}` and `{match_id}` in `$url` from the place; empty where it has none.
     *
     * @param array<string, mixed> $context the params of the place, anything else in them is ignored
     */
    public function href(array $context = []): ?string
    {
        if ($this->url === null || !str_contains($this->url, '{')) {
            return $this->url;
        }

        $filled = [];
        foreach (PlayerCard::CONTEXT_KEYS as $key) {
            $value = $context[$key] ?? '';
            $filled['{' . $key . '}'] = is_scalar($value) ? rawurlencode((string) $value) : '';
        }

        return strtr($this->url, $filled);
    }

    /** The whole question, for a window that has no place for `$confirmText` of its own. */
    public function prompt(): ?string
    {
        return $this->confirm === null || $this->confirmText === null
            ? $this->confirm
            : __($this->confirm) . ' ' . __($this->confirmText);
    }

    /** False for a link or a fragment: there is nothing to post. */
    public function runs(): bool
    {
        return $this->url === null && $this->fragment === null;
    }
}
