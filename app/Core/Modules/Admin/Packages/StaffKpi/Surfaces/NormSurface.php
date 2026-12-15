<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\StaffKpi\Surfaces;

use Flute\Admin\Packages\StaffKpi\Pages\NormListPage;
use Flute\Admin\Packages\StaffKpi\Pages\TeamPage;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Repeater;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\StaffNorm;
use Flute\Core\Moderation\Kpi\KpiDenied;
use Flute\Core\Moderation\Kpi\KpiPolicy;
use Flute\Core\Moderation\Kpi\Norms;
use Flute\Core\Moderation\Kpi\Roster;
use Flute\Core\Moderation\Kpi\StaffMetrics;
use Flute\Core\Servers\ServerGroups;

/** A norm: for whom and where, its conditions (all must hold), the bonus and the warning. */
final class NormSurface implements AdminSurface
{
    public const ID = 'staff_kpi.norm';
    public const FORM = 'staff-kpi-norm-form';

    private const T = 'staff_kpi.admin.norms.';

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return KpiPolicy::holds(user()->getCurrentUser(), KpiPolicy::MANAGE);
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return ( new ActionRegistry() )->register(ActionDescriptor::make('save')
            ->authorize(KpiPolicy::MANAGE)
            ->handler(static fn(PageContext $c): ActionResult => self::save($c)));
    }

    public function resolveRecord(PageContext $context): ?object
    {
        return app(Norms::class)->find((int) $context->input('id'));
    }

    public function recordAbility(): ?string
    {
        return null;
    }

    public function recordFallbackPermission(): ?string
    {
        return null;
    }

    public function render(PageContext $context): ?string
    {
        $id = (int) $context->input('id');
        $found = app(Norms::class)->find($id);
        if ($id > 0 && $found === null) {
            return null;
        }
        $norm = $found ?? new StaffNorm();
        if ($found === null) {
            $norm->conditions = self::templates()[(string) $context->input('template', '')]['conditions'] ?? [];
        }
        $servers = self::servers();

        return AdminUI::renderer()->render(Schema::make([
            Component::make('page-header', self::ID . '-header')->props([
                'title' => self::T . ( $id > 0 ? 'edit' : 'add' ),
                'description' => self::T . 'form_hint',
            ]),
            Form::make(self::FORM)
                ->action((string) url(route('admin.ui.action', [
                    '_surface' => self::ID,
                    '_action' => 'save',
                    'id' => $id,
                ])))
                ->method('post')
                ->dirtyGuard(false)
                ->fields([
                    Select::make('group', __(self::T . 'fields.group'))->options(['' => __(self::T . 'any_group')]
                    + app(Roster::class)->groups()),
                    Select::make('server', __(self::T . 'fields.server'))
                        ->options($servers)
                        ->groups(app(ServerGroups::class)->sections(array_keys($servers), [0])),
                    Repeater::make('conditions', __(self::T . 'fields.conditions'))
                        ->props(self::conditionProps())
                        ->help(__(self::T . 'fields.conditions_help'))
                        ->value(self::toForm($norm->conditions)),
                    Input::make('reward', __(self::T . 'fields.reward'))
                        ->type('number')
                        ->prop('min', 0)
                        ->suffix((string) config('lk.currency_view', ''))
                        ->placeholder(__(self::T . 'fields.reward_placeholder'))
                        ->help(__(self::T . 'fields.reward_help')),
                    SwitchField::make('warn', __(self::T . 'fields.warn')),
                    SwitchField::make('active', __(self::T . 'fields.active')),
                    Component::make('button', self::FORM . '-submit')->props([
                        'type' => 'submit',
                        'variant' => 'primary',
                        'label' => 'def.save',
                    ]),
                ])
                ->bind([
                    'group' => $norm->groupKey,
                    'server' => (string) $norm->serverId,
                    'reward' => $norm->reward ?? '',
                    'warn' => $norm->warnOnFail,
                    'active' => $norm->isActive,
                ]),
        ]));
    }

    /**
     * Starter norms of a first run, sized to the period; one whose metric this site lacks is left out.
     *
     * @return array<string, array{icon: string, text: string, conditions: list<array{metric: string, op: string, value: float}>}>
     */
    public static function templates(): array
    {
        $metrics = app(StaffMetrics::class);
        $times = \Flute\Core\Moderation\Kpi\Settings::monthly() ? 4 : 1;
        $out = [];
        foreach ([
            'online' => ['sl.linear.gamepad', [[StaffMetrics::PLAY, 8 * 3600], [StaffMetrics::ACTIVE_DAYS, 4]]],
            'queues' => ['sl.linear.inbox', [[StaffMetrics::HANDLED, 20]]],
            'both' => ['sl.linear.shield-check', [[StaffMetrics::PLAY, 5 * 3600], [StaffMetrics::HANDLED, 10]]],
        ] as $key => [$icon, $pairs]) {
            $conditions = [];
            foreach ($pairs as [$metric, $value]) {
                if ($metrics->get($metric) === null) {
                    continue 2;
                }
                $conditions[] = ['metric' => $metric, 'op' => '>=', 'value' => (float) ( $value * $times )];
            }
            $out[$key] = [
                'icon' => $icon,
                'text' => implode(' · ', array_map(static fn(array $c): string => RowSurface::condition(
                    $c + ['per' => null],
                ), $conditions)),
                'conditions' => $conditions,
            ];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public static function conditionProps(): array
    {
        $metrics = app(StaffMetrics::class);
        $options = [];
        $shares = ['' => (string) __(self::T . 'no_share')];
        foreach ($metrics->all() as $key => $metric) {
            $options[$key] = $metrics->label($key);
            if ($metric->unit() === 'count') {
                $shares[$key] = $metrics->label($key);
            }
        }

        return [
            'maxRows' => Norms::MAX_CONDITIONS,
            'spare' => 1,
            'columns' => [
                [
                    'key' => 'metric',
                    'label' => self::T . 'cols.metric',
                    'type' => 'select',
                    'options' => $options,
                    'required' => true,
                    'width' => 3,
                ],
                [
                    'key' => 'op',
                    'label' => self::T . 'cols.op',
                    'type' => 'select',
                    'options' => ['>=' => '≥', '<=' => '≤'],
                    'default' => '>=',
                    'width' => 1,
                ],
                [
                    'key' => 'value',
                    'label' => self::T . 'cols.value',
                    'type' => 'number',
                    'min' => 0,
                    'required' => true,
                    'width' => 1,
                ],
                [
                    'key' => 'per',
                    'label' => self::T . 'cols.per',
                    'type' => 'select',
                    'options' => $shares,
                    'width' => 2,
                ],
            ],
        ];
    }

    /** @return array<int|string, string> */
    private static function servers(): array
    {
        $out = ['0' => (string) __(self::T . 'all_servers')];
        foreach (Server::findAll() as $server) {
            $out[(string) $server->id] = $server->name;
        }

        return $out;
    }

    /**
     * Time is stored in seconds and edited in hours.
     *
     * @param list<array<string, mixed>> $conditions
     * @return list<array<string, mixed>>
     */
    private static function toForm(array $conditions): array
    {
        $metrics = app(StaffMetrics::class);

        return array_map(static fn(array $c): array => [
            'metric' => $c['metric'],
            'op' => $c['op'],
            'value' => !isset($c['per']) && $metrics->unit((string) $c['metric']) === 'seconds'
                ? round($c['value'] / 3600, 2)
                : $c['value'],
            'per' => $c['per'] ?? '',
        ], $conditions);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function fromForm(array $rows): array
    {
        $metrics = app(StaffMetrics::class);

        return array_map(static fn(array $c): array => [
            'metric' => (string) ( $c['metric'] ?? '' ),
            'op' => (string) ( $c['op'] ?? '>=' ),
            'value' =>
                ( $c['per'] ?? '' ) === ''
                && is_numeric($c['value'] ?? null)
                && $metrics->unit((string) ( $c['metric'] ?? '' )) === 'seconds'
                    ? (float) $c['value'] * 3600
                    : $c['value'] ?? null,
            'per' => (string) ( $c['per'] ?? '' ),
        ], $rows);
    }

    private static function save(PageContext $c): ActionResult
    {
        $norms = app(Norms::class);
        $id = (int) $c->input('id');
        $norm = $norms->find($id);
        if ($id > 0 && $norm === null) {
            return ActionResult::make()->toast((string) __('staff_kpi.denied.gone'), 'error');
        }
        [$rows, $refused] = Repeater::parse($c->input('conditions', []), self::conditionProps());
        if ($refused !== null) {
            return ActionResult::make()->validationErrors(['conditions' => $refused]);
        }
        try {
            $norms->save($norm, [
                'group' => (string) $c->input('group', ''),
                'server' => (int) $c->input('server', 0),
                'conditions' => self::fromForm($rows),
                'reward' => $c->input('reward'),
                'warn' => filter_var($c->input('warn'), FILTER_VALIDATE_BOOLEAN),
                'active' => filter_var($c->input('active'), FILTER_VALIDATE_BOOLEAN),
            ]);
        } catch (KpiDenied $e) {
            $errors = [];
            foreach ($e->errors as $field => $message) {
                $errors[str_starts_with($field, 'conditions') ? 'conditions' : $field] ??= $message;
            }

            return ActionResult::make()->validationErrors($errors);
        }
        \Flute\Core\Moderation\Kpi\Live::forget();

        return ActionResult::make()
            ->toast((string) __(self::T . 'saved'))
            ->reload(NormListPage::TABLE)
            ->reload(TeamPage::BODY)
            ->closeSurface(self::ID);
    }
}
