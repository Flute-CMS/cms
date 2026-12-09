<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Settings;

use Closure;
use Flute\Admin\UI\Schema\Component;

final class SettingsSection
{
    public string $id;

    public string $label = '';

    public string $description = '';

    public string $icon = '';

    public string $rail = '';

    public int $order = 0;

    /** Translation key of the heading this section sits under in the settings rail ('' = ungrouped). */
    public string $navGroup = '';

    /**
     * Permission that opens this section on its own; '' = the settings page's own.
     * A module section takes it from its provider's `#[AdminSettings(permission:)]`.
     */
    public string $permission = '';

    /**
     * Key of the module that registered this section ('' = the core). Such a section
     * lives on that module's settings page unless it names a `navGroup` of the site settings.
     */
    public string $owner = '';

    /** @var list<array{field: string, value: ?string, message: string, tone: string}> */
    public array $banners = [];

    /** @var list<Closure(): ?Component> */
    public array $notices = [];

    /** @var list<array{field: string, ok: string, off: string}> */
    public array $pills = [];

    /** @var array<string, SettingsAction> by id */
    public array $actions = [];

    /** @var array<string, string> group title key => documentation path, linked from that group's header */
    public array $docs = [];

    private function __construct(string $id)
    {
        $this->id = $id;
    }

    public static function make(string $id): self
    {
        return new self($id);
    }

    public function label(string $translationKey): self
    {
        $this->label = $translationKey;

        return $this;
    }

    public function description(string $translationKey): self
    {
        $this->description = $translationKey;

        return $this;
    }

    public function icon(string $iconPath): self
    {
        $this->icon = $iconPath;

        return $this;
    }

    public function rail(string $railType): self
    {
        $this->rail = $railType;

        return $this;
    }

    public function navGroup(string $translationKey): self
    {
        $this->navGroup = $translationKey;

        return $this;
    }

    public function permission(string $permission): self
    {
        $this->permission = $permission;

        return $this;
    }

    public function owner(string $moduleKey): self
    {
        $this->owner = $moduleKey;

        return $this;
    }

    /** True when the section belongs on its module's own settings page, not the site settings. */
    public function onModulePage(): bool
    {
        return $this->owner !== '' && $this->navGroup === '';
    }

    public function order(int $order): self
    {
        $this->order = $order;

        return $this;
    }

    /**
     * Contextual banner at the top of the section while the control named by field matches the value.
     */
    public function banner(string $field, ?string $value, string $messageKey, string $tone = 'warn'): self
    {
        $this->banners[] = [
            'field' => $field,
            'value' => $value,
            'message' => $messageKey,
            'tone' => $tone === 'danger' ? 'danger' : 'warn',
        ];

        return $this;
    }

    /**
     * A banner whose condition is checked on the server when the section is drawn: the closure returns an `alert`
     * or `hint` component (its children are the buttons), or null while there is nothing to say.
     *
     * @param Closure(): ?Component $build
     */
    public function notice(Closure $build): self
    {
        $this->notices[] = $build;

        return $this;
    }

    /**
     * Live status pill at the top of the section: the ok label while the switch named by field is on, the off label while it is off.
     */
    public function pill(string $field, string $okKey, string $offKey): self
    {
        $this->pills[] = ['field' => $field, 'ok' => $okKey, 'off' => $offKey];

        return $this;
    }

    public function docs(string $group, string $path): self
    {
        $this->docs[$group] = $path;

        return $this;
    }

    /** Buttons under the fields of the section that act instead of storing a value. */
    public function action(SettingsAction ...$actions): self
    {
        foreach ($actions as $action) {
            $this->actions[$action->id] = $action;
        }

        return $this;
    }
}
