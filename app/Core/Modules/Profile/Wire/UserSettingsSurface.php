<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Wire;

use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Contracts\UserSettingsSection;
use Flute\Core\Modules\Profile\UserCard;
use Flute\Core\Players\Values\Audience;
use Flute\Core\Surfaces\Values\Field;
use Flute\Core\Wire\Contracts\WireSurface;

/**
 * Saves a module's settings section for the signed-in user — always their own.
 */
final class UserSettingsSurface implements WireSurface
{
    public const ID = 'profile.sections';

    /** @var null|callable(): ?User */
    private $viewer;

    /** @param null|callable(): ?User $viewer */
    public function __construct(
        private readonly UserCard $card,
        ?callable $viewer = null,
    ) {
        $this->viewer = $viewer;
    }

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $this->viewer() !== null;
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return ( new ActionRegistry() )->register(ActionDescriptor::make('save')->handler($this->save(...)));
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        return null;
    }

    /** Rendered sections of one settings tab: a form each, or plain markup for an informational one. */
    public function render(string $tab, User $user): string
    {
        $html = '';
        foreach ($this->card->settingsSections($tab, Audience::gate($user)) as $section) {
            $html .= (string) view('ui::partials.settings-section', [
                'section' => $section,
                'fields' => $section->fields($user),
                'user' => $user,
            ]);
        }

        return $html;
    }

    private function save(PageContext $context): ActionResult
    {
        $user = $this->viewer();
        $section = $user === null ? null : $this->section((string) $context->input('section', ''), $user);
        // An informational section (no fields) has nothing to save.
        if ($user === null || $section === null || $section->fields($user) === []) {
            return ActionResult::make()->validationErrors(['_form' => self::text('def.unknown_error')]);
        }

        [$values, $errors] = Field::check($section->fields($user), $context->all());
        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        $section->save($user, $values);

        return ActionResult::make()->toast(self::text('def.changes_saved'));
    }

    private function section(string $id, User $user): ?UserSettingsSection
    {
        foreach ($this->card->settingsSections(null, Audience::gate($user)) as $section) {
            if ($section->id() === $id) {
                return $section;
            }
        }

        return null;
    }

    private function viewer(): ?User
    {
        return $this->viewer !== null ? ( $this->viewer )() : user()->getCurrentUser();
    }

    private static function text(string $key): string
    {
        return function_exists('__') ? __($key) : $key;
    }
}
