<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Wire;

use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\GameLink\LinkAccounts;
use Flute\Core\Api\GameLink\LinkClaims;
use Flute\Core\Api\GameLink\ProfileLinkBlock;
use Flute\Core\Players\Exceptions\UnlinkRefused;
use Flute\Core\Players\PlayerAccountLinker;

/**
 * Game-account link block of the profile-edit surface: code, claim answers, unlink.
 *
 * Composed into {@see ProfileEditSurface}.
 */
trait HandlesGameLink
{
    /** Issue a fresh game link code; the block re-renders with it. */
    public function gameLinkCode(PageContext $context): ActionResult
    {
        app(LinkAccounts::class)->issueCode(user()->getCurrentUser());

        return ActionResult::make()->reload(ProfileLinkBlock::FRAGMENT);
    }

    /** "Merge": the owner accepts the claim made in game. */
    public function gameLinkConfirm(PageContext $context): ActionResult
    {
        return $this->answerGameLink($context, true);
    }

    /** "Not me": the claim is discarded. */
    public function gameLinkReject(PageContext $context): ActionResult
    {
        return $this->answerGameLink($context, false);
    }

    public function gameLinkUnlink(PageContext $context): ActionResult
    {
        $result = ActionResult::make()->reload(ProfileLinkBlock::FRAGMENT);

        try {
            app(PlayerAccountLinker::class)->unlink(user()->getCurrentUser(), (int) $context->input('identity'));
        } catch (UnlinkRefused $e) {
            return $result->toast(__('gamelink.profile.unlink_errors.' . $e->getMessage()), 'error');
        }

        return $result->toast(__('gamelink.profile.unlinked'))->withDedicatedAudit();
    }

    private function answerGameLink(PageContext $context, bool $confirm): ActionResult
    {
        $claims = app(LinkClaims::class);
        $user = user()->getCurrentUser();
        $claimId = (int) $context->input('claim');

        try {
            $confirm ? $claims->confirm($user, $claimId) : $claims->reject($user, $claimId);
        } catch (ApiException $e) {
            return ActionResult::make()
                ->toast(
                    __(
                        $e->errorCode === 'already_linked'
                            ? 'gamelink.profile.error_taken'
                            : 'gamelink.profile.error_gone',
                    ),
                    'error',
                )
                ->reload(ProfileLinkBlock::FRAGMENT);
        }

        $result = ActionResult::make()->reload(ProfileLinkBlock::FRAGMENT)->withDedicatedAudit();

        return $confirm ? $result : $result->toast(__('gamelink.profile.rejected'));
    }
}
