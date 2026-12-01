<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Bots\Surfaces;

use Flute\Admin\Packages\Bots\Pages\BotCommandsPage;
use Flute\Admin\Packages\Bots\Support\BotCommandActions;
use Flute\Admin\Packages\Bots\Support\BotCommandSettings;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Bots\BotCommands;
use Flute\Core\Bots\Contracts\BotCommand;
use Flute\Core\Localization\LocaleText;

final class BotCommandEditSurface implements AdminSurface
{
    public const ID = 'bots.command.edit';

    private const FORM = 'bot-command-form';

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can(BotCommandsPage::PERMISSION);
    }

    public function actions(PageContext $context): ActionRegistry
    {
        $registry = new ActionRegistry();
        $registry->register(
            ActionDescriptor::make('save')
                ->authorize(BotCommandsPage::PERMISSION)
                ->handler(self::save(...)),
        );

        return $registry;
    }

    public function resolveRecord(PageContext $context): ?object
    {
        return self::command($context);
    }

    public function recordAbility(): ?string
    {
        return null;
    }

    public function recordFallbackPermission(): ?string
    {
        return BotCommandsPage::PERMISSION;
    }

    public function render(PageContext $context): ?string
    {
        $command = self::command($context);
        if ($command === null) {
            return null;
        }
        $key = $command->name();
        $commands = app(BotCommands::class);
        $custom = $commands->overrides($key);

        $form = Form::make(self::FORM)
            ->action((string) url('/admin/ui/action'))
            ->rules(['command_name' => ['max:32']])
            ->bind([
                '_surface' => self::ID,
                '_action' => 'save',
                'id' => $key,
                'command_name' => is_string($custom['name'] ?? null) ? $custom['name'] : '',
                'command_description' => is_array($custom['description'] ?? null) ? $custom['description'] : '',
            ])
            ->fields([
                Hidden::make('_surface'),
                Hidden::make('_action'),
                Hidden::make('id'),
                Input::make('command_name', __('admin-bots.edit.name'))
                    ->type('text')
                    ->placeholder($key)
                    ->ai(false)
                    ->help(__('admin-bots.edit.name_help', [':name' => $key])),
                Input::make('command_description', __('admin-bots.edit.description'))
                    ->type('text')
                    ->translatable()
                    ->placeholder(__($command->description()))
                    ->help(__('admin-bots.edit.description_help', [':text' => __($command->description())])),
                Component::make('button', 'bot-command-save')->props([
                    'type' => 'submit',
                    'variant' => 'primary',
                    'label' => __('def.save'),
                ]),
            ]);

        return AdminUI::renderer()->render(Schema::make([
            Component::make('page-header', self::ID . '-header')->props([
                'title' => __('admin-bots.edit.title', [':name' => $commands->nameOf($key)]),
            ]),
            $form,
        ]));
    }

    public static function save(PageContext $ctx): ActionResult
    {
        $command = self::command($ctx);
        if ($command === null) {
            return ActionResult::make()->toast(__('admin-bots.messages.not_found'), 'error');
        }
        $key = $command->name();
        $commands = app(BotCommands::class);

        $name = strtolower(trim((string) $ctx->input('command_name', '')));
        $name = $name === $key ? '' : $name;
        $description = LocaleText::merge(
            $commands->overrides($key)['description'] ?? [],
            $ctx->input('command_description', ''),
        );

        $errors = [];
        $refused = $name !== '' ? $commands->refusesName($key, $name) : null;
        if ($refused !== null) {
            $errors['command_name'] = __('admin-bots.edit.errors.' . $refused, [':name' => $name]);
        }
        foreach ($description as $text) {
            if (mb_strlen($text) > 100) {
                $errors['command_description'] = __('admin-bots.edit.errors.description');
            }
        }
        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        BotCommandSettings::change($key, ['name' => $name, 'description' => $description]);

        return BotCommandActions::done('admin-bots.messages.saved', app(BotCommands::class), $key)
            ->markClean(self::FORM)
            ->closeSurface(self::ID);
    }

    private static function command(PageContext $context): ?BotCommand
    {
        return app(BotCommands::class)->all()[(string) $context->input('id')] ?? null;
    }
}
