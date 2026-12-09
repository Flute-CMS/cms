<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Players\Surfaces;

use Flute\Admin\Packages\Players\Support\PlayerExtensions;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Form\ActionFields;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Surfaces\Values\Field;

/**
 * Asks the input of a module's player quick action before it runs; an action without fields posts straight from the page.
 */
final class PlayerActionSurface implements AdminSurface
{
    public const ID = 'players.action';

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can('admin.users');
    }

    /** The linked account, when the player has one: a player known by the game alone has no record to guard. */
    public function resolveRecord(PageContext $context): ?object
    {
        $player = self::player($context);

        return $player === null ? null : PlayerService::linkedUser($player);
    }

    public function recordAbility(): ?string
    {
        return null;
    }

    public function recordFallbackPermission(): ?string
    {
        return null;
    }

    /** What the opener passes: `data-surface-params` of a button or a menu item. */
    public static function params(QuickAction $action): string
    {
        return (string) json_encode([
            'type' => 'modal',
            'action' => $action->id,
            // Shown over the skeleton while the form loads.
            'title' => __($action->label),
        ]);
    }

    public function actions(PageContext $context): ActionRegistry
    {
        $entry = self::entry($context);

        return ( new ActionRegistry() )->register(ActionDescriptor::make('run')
            ->authorize('admin.users')
            ->authorizeRecord(fn(PageContext $c): ?object => $this->resolveRecord($c), 'users.edit', 'admin.users')
            ->requiresElevation($entry !== null && $entry['action']->elevated)
            ->handler(static fn(PageContext $c): ActionResult => self::run($c)));
    }

    public function render(PageContext $context): ?string
    {
        $player = self::player($context);
        $entry = self::entry($context);
        $linked = $this->resolveRecord($context);
        if ($player === null || $entry === null || $linked instanceof User && !user()->canEditUser($linked)) {
            return null;
        }

        $action = $entry['action'];

        return AdminUI::renderer()->render(Schema::make([
            Component::make('page-header', self::ID . '-header')->props([
                'title' => __($action->label),
                'description' => $player->name ?: '#' . $player->id,
            ]),
            Form::make('player-action-form')
                ->action((string) url('/admin/ui/action?_surface=' . self::ID . '&_action=run&id=' . $player->id))
                ->method('post')
                ->dirtyGuard(false)
                ->fields([
                    ...ActionFields::map($action->fields, 'player-action', checkboxes: true),
                    Hidden::make('action')->value($action->id),
                    // One submission's key: a provider that issues something tells a double send from two.
                    Hidden::make('request_id')->value(bin2hex(random_bytes(16))),
                    Component::make('button', 'player-action-submit')->props([
                        'type' => 'submit',
                        'variant' => $action->variant === 'danger' ? 'danger' : 'primary',
                        'label' => $action->label,
                    ]),
                ]),
        ]));
    }

    private static function run(PageContext $ctx): ActionResult
    {
        $player = self::player($ctx);
        $entry = self::entry($ctx);
        if ($player === null || $entry === null) {
            return ActionResult::make()->toast(__('admin-players.not_found'), 'error');
        }

        [, $errors] = Field::check($entry['action']->fields, $ctx->all());
        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        $card = (string) url(route('admin.players.show', ['player' => $player->id]));
        $outcome = $entry['provider']->handle($player, request());
        if ($outcome instanceof ActionResult) {
            return $outcome->finishing(self::ID, $card);
        }

        $result = ActionResult::make()->closeSurface(self::ID)->location($card);

        return is_string($outcome) && $outcome !== '' ? $result->toast($outcome) : $result;
    }

    /** @return null|array{action: QuickAction, provider: \Flute\Core\Players\Contracts\PlayerQuickAction} */
    private static function entry(PageContext $context): ?array
    {
        $player = self::player($context);

        return $player === null ? null : PlayerExtensions::asked($context, $player, (string) $context->input('action'));
    }

    private static function player(PageContext $context): ?Player
    {
        $id = (int) $context->input('id');

        return $id > 0 ? Player::findByPK($id) : null;
    }
}
