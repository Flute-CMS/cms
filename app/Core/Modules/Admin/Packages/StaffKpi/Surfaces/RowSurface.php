<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\StaffKpi\Surfaces;

use Flute\Admin\Packages\Players\Pages\PlayerCardPage;
use Flute\Admin\Packages\StaffKpi\Pages\PeriodPage;
use Flute\Admin\Packages\StaffKpi\Support\RowsTable;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Form\Fields\Textarea;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\StaffPeriodRow;
use Flute\Core\Moderation\Kpi\KpiDenied;
use Flute\Core\Moderation\Kpi\KpiPolicy;
use Flute\Core\Moderation\Kpi\Periods;
use Flute\Core\Moderation\Kpi\StaffMetrics;

/** One admin's row of a period: the numbers against the norm, and the decision on the bonus and the warning. */
final class RowSurface implements AdminSurface
{
    public const ID = 'staff_kpi.row';
    public const FORM = 'staff-kpi-row-form';

    private const T = 'staff_kpi.admin.row.';

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return KpiPolicy::holds(user()->getCurrentUser(), KpiPolicy::VIEW);
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return ( new ActionRegistry() )->register(ActionDescriptor::make('decide')
            ->authorize(KpiPolicy::MANAGE)
            ->authorizeRecord(fn(PageContext $c): ?object => $this->resolveRecord($c), 'decide', KpiPolicy::MANAGE)
            ->handler(fn(PageContext $c): ActionResult => $this->save($c)));
    }

    public function resolveRecord(PageContext $context): ?object
    {
        $id = (int) $context->input('id');

        return $id > 0 ? StaffPeriodRow::findByPK($id) : null;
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
        $row = $this->resolveRecord($context);
        if (!$row instanceof StaffPeriodRow) {
            return null;
        }
        $viewer = user()->getCurrentUser();
        $metrics = app(StaffMetrics::class);
        $facts = [];
        foreach ($row->values as $key => $value) {
            $facts[] = ['label' => $metrics->label((string) $key), 'value' => $metrics->format((string) $key, $value)];
        }
        $checks = [];
        foreach (\Flute\Core\Moderation\Kpi\Norms::evaluate(
            $row->norm['conditions'] ?? [],
            $row->values,
        )['checks'] as $check) {
            $checks[] = [
                'label' => self::condition($check),
                'value' => (string) __('staff_kpi.check.' . match ($check['ok']) {
                    true => 'ok',
                    false => 'fail',
                    null => 'unknown',
                }),
                'dot' => match ($check['ok']) {
                    true => 'success',
                    false => 'danger',
                    null => 'muted',
                },
            ];
        }
        $ceiling = (float) ( $row->norm['reward'] ?? 0 );
        $name = RowsTable::names([$row->userId])[$row->userId] ?? '#' . $row->userId;
        $children = [
            Component::make('page-header', self::ID . '-header')->props([
                'title' => $name,
                'description' => strip_tags(RowsTable::state(RowsTable::fromStored($row))),
            ]),
            Component::make('fact-list', self::ID . '-values')->props(['items' => $facts, 'columns' => 2]),
        ];
        if ($checks !== []) {
            $children[] = Component::make('fact-list', self::ID . '-checks')->props(['items' => $checks]);
        }
        if (!app(KpiPolicy::class)->decide($viewer, $row)) {
            $children[] = Component::make('alert', self::ID . '-readonly')->props([
                'variant' => 'info',
                'text' => (string) __(
                    $row->userId === $viewer?->id ? 'staff_kpi.denied.own_row' : self::T . 'readonly',
                ),
            ]);

            return AdminUI::renderer()->render(Schema::make($children));
        }

        $fields = [
            Select::make('decision', __(self::T . 'decision'))->options([
                StaffPeriodRow::APPROVED => __('staff_kpi.decision.approved'),
                StaffPeriodRow::SKIPPED => __('staff_kpi.decision.skipped'),
                StaffPeriodRow::PENDING => __('staff_kpi.decision.pending'),
            ]),
        ];
        if ($ceiling > 0) {
            $fields[] = Input::make('reward', __(self::T . 'reward'))
                ->type('number')
                ->help(__(self::T . 'reward_help', ['max' => number_format($ceiling, 2, '.', '')]));
        }
        $fields[] = SwitchField::make('warn', __(self::T . 'warn'));
        $fields[] = Textarea::make('comment', __(self::T . 'comment'));
        $fields[] = Component::make('button', self::FORM . '-submit')->props([
            'type' => 'submit',
            'variant' => 'primary',
            'label' => 'def.save',
        ]);
        $children[] = Form::make(self::FORM)
            ->action((string) url(route('admin.ui.action', [
                '_surface' => self::ID,
                '_action' => 'decide',
                'id' => $row->id,
            ])))
            ->method('post')
            ->dirtyGuard(false)
            ->fields($fields)
            ->bind([
                'decision' => $row->decision === StaffPeriodRow::PENDING ? StaffPeriodRow::APPROVED : $row->decision,
                'reward' => $row->reward ?? '',
                'warn' => $row->warn,
                'comment' => (string) $row->comment,
            ]);

        return AdminUI::renderer()->render(Schema::make($children));
    }

    /** "Time on servers ≥ 7 h", "Overturned / issued ≤ 20 %". */
    public static function condition(array $check): string
    {
        $metrics = app(StaffMetrics::class);
        $label = $metrics->label($check['metric']);
        if ($check['per'] !== null) {
            return (
                $label
                . ' / '
                . $metrics->label($check['per'])
                . ' '
                . ( $check['op'] === '<=' ? '≤' : '≥' )
                . ' '
                . $check['value']
                . ' %'
            );
        }
        $value = $metrics->unit($check['metric']) === 'seconds'
            ? StaffMetrics::hours((int) $check['value'])
            : (string) $check['value'];

        return $label . ' ' . ( $check['op'] === '<=' ? '≤' : '≥' ) . ' ' . $value;
    }

    private function save(PageContext $c): ActionResult
    {
        $row = $this->resolveRecord($c);
        $by = user()->getCurrentUser();
        if (!$row instanceof StaffPeriodRow || !app(KpiPolicy::class)->decide($by, $row)) {
            return ActionResult::make()->toast((string) __('staff_kpi.denied.decide'), 'error');
        }
        try {
            app(Periods::class)->decide(
                $row,
                (string) $c->input('decision'),
                $c->has('reward') ? (string) $c->input('reward') : null,
                filter_var($c->input('warn'), FILTER_VALIDATE_BOOLEAN),
                (string) $c->input('comment', ''),
                (int) $by?->id,
            );
        } catch (KpiDenied $e) {
            return $e->errors !== []
                ? ActionResult::make()->validationErrors($e->errors)
                : ActionResult::make()->toast($e->getMessage(), 'error');
        }

        return ActionResult::make()
            ->toast((string) __(self::T . 'saved'))
            ->reload(PeriodPage::BODY)
            ->reload(PlayerCardPage::BODY)
            ->closeSurface(self::ID);
    }
}
