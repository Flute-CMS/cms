<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Redirects\Surfaces;

use Flute\Admin\Packages\Redirects\Handlers\SaveRedirectAction;
use Flute\Admin\Packages\Redirects\Support\ConditionCatalog;
use Flute\Admin\Packages\Redirects\Support\RedirectDiagnostics;
use Flute\Admin\Packages\Redirects\Support\RedirectTargetCheck;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\ButtonGroup;
use Flute\Admin\UI\Form\Fields\Hidden;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Picker;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\Redirect;

/**
 * Create / edit drawer for a redirect; edit mode is IDOR-gated, create mode is not.
 *
 * Conditions post as `conditions[group][row][field]`: the browser's form encoding is the transport, no JSON.
 */
final class RedirectFormSurface implements AdminSurface
{
    public const ID = 'redirect.form';

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can('admin.redirects');
    }

    public function actions(PageContext $context): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('save')->authorize('admin.redirects')->handler(SaveRedirectAction::class),
        );

        return $registry;
    }

    public function resolveRecord(PageContext $context): ?object
    {
        $id = (int) $context->input('id');

        if ($id <= 0) {
            return null;
        }

        return Redirect::findByPK($id);
    }

    public function recordAbility(): ?string
    {
        return $this->hasId() ? 'redirects.update' : null;
    }

    public function recordFallbackPermission(): ?string
    {
        return 'admin.redirects';
    }

    public function render(PageContext $context): ?string
    {
        $id = (int) $context->input('id');

        /** @var Redirect|null $redirect */
        $redirect = $id > 0
            ? rep(Redirect::class)
                ->select()
                ->load('conditionGroups')
                ->load('conditionGroups.conditions')
                ->wherePK($id)
                ->fetchOne()
            : null;

        if ($id > 0 && $redirect === null) {
            return null;
        }

        $isEdit = $redirect !== null;

        $fields = [
            Hidden::make('_surface'),
            Hidden::make('_action'),
            Hidden::make('id'),

            Input::make('from_url', __('admin-redirects.fields.from_url.label'))
                ->type('text')
                ->required()
                ->placeholder(__('admin-redirects.fields.from_url.placeholder'))
                ->help(__('admin-redirects.fields.from_url.help')),

            Picker::make('to_url', __('admin-redirects.fields.to_url.label'))
                ->source('site-pages')
                ->single()
                ->allowCustom()
                ->required()
                ->placeholder(__('admin-redirects.fields.to_url.placeholder'))
                ->help(__('admin-redirects.fields.to_url.help')),

            ButtonGroup::make('status_code', __('admin-redirects.fields.status_code.label'))
                ->options([
                    '301' => __('admin-redirects.fields.status_code.permanent'),
                    '302' => __('admin-redirects.fields.status_code.temporary'),
                ])
                ->help(__('admin-redirects.fields.status_code.help')),
        ];

        foreach ($this->issueAlerts($redirect) as $alert) {
            $fields[] = $alert;
        }

        $groupCount = count($redirect->conditionGroups ?? []);
        $fields[] = Component::make('disclosure', 'redirect-conditions-more')
            ->props([
                'label' => 'admin-redirects.fields.conditions_toggle',
                'hint' => $groupCount > 0 ? (string) $groupCount : '',
                'open' => $groupCount > 0,
            ])
            ->child(Component::make('raw', 'redirect-conditions')->prop('html', $this->conditionsHtml($redirect)));

        $fields[] = Component::make('button', 'redirect-save')->props([
            'type' => 'submit',
            'variant' => 'primary',
            'icon' => 'sl.linear.diskette',
            'label' => $isEdit ? __('def.save') : __('admin-redirects.buttons.add'),
        ]);

        $form = Form::make('redirect-form')
            ->action((string) url('/admin/ui/action'))
            ->rules([
                'from_url' => ['required', 'max:255'],
                'to_url' => ['required', 'max:255'],
            ])
            ->bind([
                '_surface' => self::ID,
                '_action' => 'save',
                'id' => $isEdit ? (string) $redirect->id : '',
                'from_url' => $isEdit ? $redirect->fromUrl : $this->initial($context, 'from_url'),
                'to_url' => $isEdit ? $redirect->toUrl : $this->initial($context, 'to_url'),
                'status_code' => $isEdit ? (string) $redirect->statusCode : '301',
            ])
            ->fields($fields);

        $heading = Component::make('page-header', 'redirect-form-header')->props([
            'title' => $isEdit ? __('admin-redirects.modal.edit_title') : __('admin-redirects.buttons.add'),
            'icon' => 'sl.linear.arrow-right-down',
        ]);

        return AdminUI::renderer()->render(Schema::make([$heading, $form]));
    }

    /**
     * @return list<Component>
     */
    private function issueAlerts(?Redirect $redirect): array
    {
        if ($redirect === null) {
            return [];
        }

        $issues = RedirectDiagnostics::overAll(true)->issuesFor($redirect->id);
        $target = ( new RedirectTargetCheck() )->issueFor($redirect->toUrl);
        if ($target !== null) {
            $issues[] = $target;
        }

        $alerts = [];
        foreach ($issues as $issue) {
            $alerts[] = Component::make('alert', 'redirect-issue-' . $issue)->props([
                'variant' => $issue === RedirectDiagnostics::SHADOW ? 'info' : 'warning',
                'title' => __('admin-redirects.status.' . $issue),
                'text' => __('admin-redirects.status.' . $issue . '_help'),
            ]);
        }

        return $alerts;
    }

    private function conditionsHtml(?Redirect $redirect): string
    {
        $groups = [];

        foreach ($redirect->conditionGroups ?? [] as $group) {
            $rows = [];
            foreach ($group->conditions ?? [] as $condition) {
                [$kind, $name] = ConditionCatalog::split($condition->type);

                $rows[] = [
                    'kind' => $kind,
                    'name' => $name,
                    'operator' => $condition->operator,
                    'value' => $condition->value,
                ];
            }

            if ($rows !== []) {
                $groups[] = $rows;
            }
        }

        return (string) view('admin-redirects::conditions.builder', [
            'groups' => $groups,
            'kinds' => ConditionCatalog::kinds(),
            'operators' => ConditionCatalog::operators(),
            'namedKinds' => ConditionCatalog::namedKinds(),
        ])->toHtml();
    }

    private function hasId(): bool
    {
        $context = AdminUI::context();

        return (int) $context->input('id') > 0;
    }

    /** A value the opener suggests for a new redirect (a page whose address changed). */
    private function initial(PageContext $context, string $name): string
    {
        $value = $context->input($name, '');

        return is_string($value) ? mb_substr(trim($value), 0, 255) : '';
    }
}
