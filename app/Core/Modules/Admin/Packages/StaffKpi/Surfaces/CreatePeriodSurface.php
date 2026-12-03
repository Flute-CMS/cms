<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\StaffKpi\Surfaces;

use Flute\Admin\Packages\StaffKpi\StaffKpiNav;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Form\Fields\DatePicker;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Moderation\Kpi\KpiDenied;
use Flute\Core\Moderation\Kpi\KpiPolicy;
use Flute\Core\Moderation\Kpi\Periods;
use Flute\Core\Servers\ServerGroups;

/** A draft for days already over, made by hand: the daily task makes only the regular ones. */
final class CreatePeriodSurface implements AdminSurface
{
    public const ID = 'staff_kpi.create';
    public const FORM = 'staff-kpi-create-form';

    private const T = 'staff_kpi.admin.create.';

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
        return ( new ActionRegistry() )->register(ActionDescriptor::make('create')
            ->authorize(KpiPolicy::MANAGE)
            ->handler(static fn(PageContext $c): ActionResult => self::create($c)));
    }

    public function resolveRecord(PageContext $context): ?object
    {
        return null;
    }

    public function recordAbility(): ?string
    {
        return null;
    }

    public function recordFallbackPermission(): ?string
    {
        return null;
    }

    public function render(PageContext $context): string
    {
        [$first, $last] = Periods::previous();
        $servers = ['0' => (string) __(self::T . 'all_servers')];
        foreach (Server::findAll() as $server) {
            $servers[(string) $server->id] = $server->name;
        }

        return AdminUI::renderer()->render(Schema::make([
            Component::make('page-header', self::ID . '-header')->props([
                'title' => self::T . 'title',
                'description' => self::T . 'hint',
            ]),
            Form::make(self::FORM)
                ->action((string) url(route('admin.ui.action', ['_surface' => self::ID, '_action' => 'create'])))
                ->method('post')
                ->dirtyGuard(false)
                ->fields([
                    DatePicker::make('from', __(self::T . 'from')),
                    DatePicker::make('to', __(self::T . 'to')),
                    Select::make('server', __(self::T . 'server'))
                        ->options($servers)
                        ->groups(app(ServerGroups::class)->sections(array_keys($servers), [0])),
                    Component::make('button', self::FORM . '-submit')->props([
                        'type' => 'submit',
                        'variant' => 'primary',
                        'label' => self::T . 'submit',
                    ]),
                ])
                ->bind(['from' => $first, 'to' => $last, 'server' => '0']),
        ]));
    }

    private static function create(PageContext $c): ActionResult
    {
        $day = static fn(string $key): string => substr(trim((string) $c->input($key, '')), 0, 10);
        try {
            $period = app(Periods::class)->create(
                $day('from'),
                $day('to'),
                max(0, (int) $c->input('server', 0)),
                user()->getCurrentUser()?->id,
            );
        } catch (KpiDenied $e) {
            return ActionResult::make()->validationErrors(['to' => $e->getMessage()]);
        }
        if ($period === null) {
            return ActionResult::make()->validationErrors(['from' => (string) __('staff_kpi.denied.no_staff')]);
        }

        return ActionResult::make()
            ->closeSurface(self::ID)
            ->redirect((string) url(StaffKpiNav::period($period->id)));
    }
}
