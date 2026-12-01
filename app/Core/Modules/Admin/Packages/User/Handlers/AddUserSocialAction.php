<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\User\Handlers;

use DomainException;
use Flute\Admin\Packages\User\Services\AdminUsersService;
use Flute\Admin\Packages\User\Support\SocialLinkParser;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Database\Entities\User;
use Throwable;

final class AddUserSocialAction
{
    public function __invoke(PageContext $ctx): ActionResult
    {
        $id = (int) $ctx->input('id');
        $user = $id > 0 ? User::findByPK($id) : null;

        if ($user === null) {
            return ActionResult::make()->toast(__('admin-users.messages.user_not_found'), 'error');
        }

        $networkId = (int) $ctx->input('socialNetwork');
        $value = trim((string) $ctx->input('value'));
        $url = trim((string) $ctx->input('url'));
        $name = trim((string) $ctx->input('name'));

        // Link or bare nickname. Without a picked network, the link must name a site the parser knows.
        if ($value === '') {
            $typed = $url;

            if ($networkId > 0) {
                $split = SocialLinkParser::split($typed);
                $value = $split['value'];
                $url = (string) ( $split['url'] ?? '' );
            } else {
                $parsed = SocialLinkParser::parse($typed);

                if ($parsed === null) {
                    return ActionResult::make()->validationErrors([
                        'socialNetwork' => __('admin-users.edit.social_network_required'),
                        'url' => __('admin-users.edit.social_link_unknown', [
                            'list' => implode(', ', SocialLinkParser::supported()),
                        ]),
                    ]);
                }

                $networkId = $parsed['network']->id;
                $value = $parsed['value'];
                $url = $parsed['url'];
            }

            $name = $name !== '' ? $name : $value;
        }

        $errors = [];
        if ($networkId <= 0 || SocialNetwork::findByPK($networkId) === null) {
            $errors['socialNetwork'] = __('admin-users.messages.social_not_found');
        }
        if ($value === '' || mb_strlen($value) > 255) {
            $errors['value'] = __('admin-users.edit.social_value_required');
        }
        // The link is rendered as an href: anything but http(s) (`javascript:`) is refused.
        if ($url !== '' && ( !filter_var($url, FILTER_VALIDATE_URL) || preg_match('~^https?://~i', $url) !== 1 )) {
            $errors['url'] = __('admin-users.edit.social_url_invalid');
        }

        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        try {
            app(AdminUsersService::class)->addSocialNetwork($user, [
                'socialNetwork' => $networkId,
                'value' => $value,
                'url' => $url !== '' ? $url : null,
                'name' => $name !== '' ? $name : null,
            ]);
        } catch (Throwable $e) {
            logs()->warning($e);

            return ActionResult::make()->toast(
                $e instanceof DomainException ? $e->getMessage() : __('def.unknown_error'),
                'error',
            );
        }

        return ActionResult::make()
            ->toast(__('admin-users.messages.social_added'), 'success')
            ->event('flute:surface.refresh')
            ->reload('user-socials-card')
            ->withDedicatedAudit();
    }
}
