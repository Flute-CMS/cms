<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Footer\Handlers;

use Flute\Admin\Packages\Footer\Support\BustsFooterCache;
use Flute\Admin\Packages\Footer\Surfaces\FooterSocialFormSurface;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\FooterSocial;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Support\UrlSupport;

/**
 * Creates or updates a footer social link. Edit checks the per-record write gate (IDOR).
 */
final class SaveFooterSocialAction
{
    use BustsFooterCache;

    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $existing = $id > 0 ? FooterSocial::findByPK($id) : null;
        $name = LocaleText::encode(LocaleText::merge($existing->name ?? '', $ctx->input('social_name', '')));
        $icon = trim((string) $ctx->input('icon', ''));
        $url = trim((string) $ctx->input('url', ''));

        $errors = [];
        if ($name === '') {
            $errors['social_name'] = __('admin-footer.modal.social.fields.name.label');
        }
        if ($icon === '') {
            $errors['icon'] = __('admin-footer.modal.social.fields.icon.label');
        }
        if (!UrlSupport::isLink($url)) {
            $errors['url'] = __(
                $url === '' ? 'admin-footer.messages.url_required' : 'admin-footer.messages.url_invalid',
            );
        }
        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        if ($id > 0) {
            $social = $existing;
            if ($social === null) {
                return ActionResult::make()->toast(__('admin-footer.messages.social_not_found'), 'error');
            }

            app(AdminAuthorization::class)->authorizeRecord($social, 'footer.update', 'admin.footer');

            $social->name = $name;
            $social->icon = $icon;
            $social->url = $url;
            $social->saveOrFail();

            $auditAction = 'admin.footer_social.updated';
            $message = __('admin-footer.messages.social_updated');
        } else {
            $social = new FooterSocial();
            $social->name = $name;
            $social->icon = $icon;
            $social->url = $url;
            $social->position = FooterSocial::query()->count();

            app(AdminAuthorization::class)->authorizeRecord($social, 'footer.create', 'admin.footer');

            $social->saveOrFail();

            $auditAction = 'admin.footer_social.created';
            $message = __('admin-footer.messages.social_created');
        }

        $this->bustFooterCache();

        ( new ContentAuditRecorder() )->footerSocial($auditAction, $social);

        return ActionResult::make()
            ->toast($message, 'success')
            ->closeSurface(FooterSocialFormSurface::ID)
            ->reload('footer-socials-table')
            ->withDedicatedAudit();
    }
}
