<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Tabs\Edit;

use Flute\Core\Api\GameLink\ProfileLinkBlock;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Support\ProfileEditData;
use Flute\Core\Modules\Profile\Support\ProfileTab;

class SocialTab extends ProfileTab
{
    public function getId(): string
    {
        return 'social';
    }

    public function getPath(): string
    {
        return 'social';
    }

    public function getIcon(): string
    {
        return 'sl.linear.plug-circle';
    }

    public function getDescription(): ?string
    {
        return __('profile.edit.social.description');
    }

    public function getGroup(): ?string
    {
        return 'account';
    }

    public function getTitle(): string
    {
        return __('profile.edit.social.title');
    }

    public function getContent(User $user): string
    {
        return (
            ProfileLinkBlock::render($user)
            . view('flute::partials.profile-tabs.edit.social', [
                'user' => $user,
                'socials' => ProfileEditData::socials($user),
            ])->render()
        );
    }
}
