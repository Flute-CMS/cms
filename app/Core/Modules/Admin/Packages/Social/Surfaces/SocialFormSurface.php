<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Social\Surfaces;

use Flute\Admin\Packages\Social\Forms\SocialForm;
use Flute\Admin\Packages\Social\Handlers\SaveSocialAction;
use Flute\Admin\Packages\Social\Handlers\UpdateSocialAction;
use Flute\Admin\Packages\Social\Support\SocialDriverCatalog;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\SocialNetwork;

/**
 * Host for the social network create/edit drawer body (social.form); without an id it renders the create form.
 *
 * The edit read gate is applied in render(), not via recordAbility(), so a missing id (create) is not a 404.
 */
final class SocialFormSurface implements AdminSurface
{
    public function id(): string
    {
        return 'social.form';
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can('admin.socials');
    }

    public function actions(PageContext $context): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('saveSocial')->authorize('admin.socials')->handler(SaveSocialAction::class),
        );

        $registry->register(
            ActionDescriptor::make('updateSocial')
                ->authorize('admin.socials')
                ->authorizeRecord(
                    static fn(PageContext $c): ?object => ( $id = (int) $c->input('id') ) > 0
                        ? SocialNetwork::findByPK($id)
                        : null,
                    'socials.update',
                    'admin.socials',
                )
                ->handler(UpdateSocialAction::class),
        );

        return $registry;
    }

    public function resolveRecord(PageContext $context): ?SocialNetwork
    {
        $id = (int) $context->input('id');

        return $id > 0 ? SocialNetwork::findByPK($id) : null;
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
        return 'admin.socials';
    }

    public function render(PageContext $context): ?string
    {
        $social = $this->resolveRecord($context);

        if ($social !== null) {
            // Edit read-gate (IDOR): policy where present, else admin.socials.
            app(AdminAuthorization::class)->authorizeRecord($social, 'socials.update', 'admin.socials');
        }

        $form = SocialForm::build($social, new SocialDriverCatalog());

        $heading = Component::make('page-header', 'social-form-header')->props([
            'title' => $social !== null
                ? __('admin-social.title.edit', ['name' => $social->key])
                : __('admin-social.title.create'),
            'icon' => 'sl.linear.global',
        ]);

        return AdminUI::renderer()->render(Schema::make([$heading, $form]));
    }
}
