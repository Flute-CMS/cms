<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Form\Fields;

use Flute\Admin\UI\Form\Field;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Servers\ServerGroups;

/**
 * Toggle-in-place options for a short closed set. Posts like a multiple Select: `name[]` plus the `name__present` sentinel.
 */
final class Chips extends Field
{
    /**
     * A checklist of game servers under the headings of the owner's server groups.
     *
     * @param array<int|string, string>|null $servers id => name; every server when null
     */
    public static function servers(string $name, string $label, ?array $servers = null): static
    {
        if ($servers === null) {
            $servers = [];
            foreach (Server::query()->orderBy('id')->fetchAll() as $server) {
                $servers[(string) $server->id] = (string) $server->name;
            }
        }

        return static::make($name, $label)
            ->options($servers)
            ->checklist(app(ServerGroups::class)->sections(array_keys($servers)));
    }

    public function fieldType(): string
    {
        return 'field-chips';
    }

    /**
     * @param array<int|string, string> $options value => label
     */
    public function options(array $options): static
    {
        return $this->prop('options', $options);
    }

    /**
     * Drawn as a column of checkboxes instead of chips.
     *
     * @param array<string, list<int|string>> $groups heading => option values, each heading ticking its options at once
     */
    public function checklist(array $groups = []): static
    {
        return $this->prop('checklist', true)->prop('groups', $groups);
    }

    /** @param array<int|string, string> $icons value => icon path */
    public function icons(array $icons): static
    {
        return $this->prop('icons', $icons);
    }

    /** Lets the admin type an emoji of their own; `$placeholder` is the hint in the box. */
    public function emoji(string $placeholder): static
    {
        return $this->prop('emoji', $placeholder);
    }
}
