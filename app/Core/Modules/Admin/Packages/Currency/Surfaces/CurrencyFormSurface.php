<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Currency\Surfaces;

use Flute\Admin\Packages\Currency\Forms\CurrencyForm;
use Flute\Admin\Packages\Currency\Handlers\SaveCurrencyAction;
use Flute\Admin\Packages\Currency\Handlers\UpdateCurrencyAction;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\Currency;

/**
 * Server-side host for the currency create/edit drawer body (`currency.form`).
 *
 * One surface for create and edit: with a trusted id it binds the record, without one it renders an empty form.
 * The read gate is applied in render(), not via recordAbility(), so create (no id) is not turned into a 404.
 */
final class CurrencyFormSurface implements \Flute\Admin\UI\Surface\Contracts\AdminSurface
{
    public const ID = 'currency.form';

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can('admin.currency');
    }

    public function actions(PageContext $context): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('saveCurrency')->authorize('admin.currency')->handler(SaveCurrencyAction::class),
        );

        $registry->register(
            ActionDescriptor::make('updateCurrency')
                ->authorize('admin.currency')
                ->authorizeRecord(
                    static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0
                        ? Currency::findByPK($id)
                        : null,
                    'currency.update',
                    'admin.currency',
                )
                ->handler(UpdateCurrencyAction::class),
        );

        return $registry;
    }

    public function resolveRecord(PageContext $context): ?Currency
    {
        $id = (int) $context->input('id');

        return $id > 0 ? Currency::findByPK($id) : null;
    }

    public function recordAbility(): ?string
    {
        // Null on purpose: this surface serves BOTH create (no id) and edit. The
        // controller would map a null record to 404 if an ability were declared,
        // breaking create. The edit read-gate is applied in render() instead.
        return null;
    }

    public function recordFallbackPermission(): ?string
    {
        return 'admin.currency';
    }

    public function render(PageContext $context): ?string
    {
        $currency = $this->resolveRecord($context);

        if ($currency !== null) {
            // Edit read-gate (IDOR): policy where present, else admin.currency.
            app(AdminAuthorization::class)->authorizeRecord($currency, 'currency.update', 'admin.currency');
        }

        $form = CurrencyForm::build($currency);

        $heading = Component::make('page-header', self::ID . '-header')->props([
            'title' => $currency !== null ? __('admin-currency.title.edit') : __('admin-currency.title.create'),
            'icon' => 'sl.linear.banknote-2',
        ]);

        return AdminUI::renderer()->render(Schema::make([$heading, $form]));
    }
}
