<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Controllers;

use Flute\Core\Exceptions\AccountNotVerifiedException;
use Flute\Core\Mail\EmailTemplateCatalog;
use Flute\Core\Router\Annotations\Middleware;
use Flute\Core\Router\Annotations\Post;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Throwable;

#[Route('/profile/')]
#[Middleware(['auth', 'site_mode:profile'])]
class ProfileVerificationController extends BaseController
{
    #[Post('verify-email', middleware: ['throttle', 'csrf'])]
    public function verifyEmail(): JsonResponse
    {
        try {
            throttler()->throttle(['action' => 'verify_email', 'user' => user()->id], 3, 300, 1);

            $user = user()->getCurrentUser();

            // Its token would be accepted by /confirm-email and apply the unconfirmed new address.
            if (!empty($user->pendingEmail)) {
                throw new AccountNotVerifiedException('An email change is awaiting confirmation.');
            }

            $verificationToken = auth()->createVerificationToken($user)->rawToken;

            email()->sendTemplate(
                $user->email,
                EmailTemplateCatalog::EMAIL_CONFIRMATION,
                [
                    'url' => url('confirm/' . $verificationToken),
                    'name' => $user->name,
                ],
                $user->locale,
            );

            toast()->success(__('auth.verification_token_sent'))->push();

            return response()->json(['success' => true]);
        } catch (AccountNotVerifiedException $e) {
            toast()->error(__('auth.verification_token_already_exists'))->push();
        } catch (Throwable $e) {
            // SMTP/transport exception texts carry hosts/ports/config — log the
            // real reason, show the user a generic message.
            logs()->error("Verification email send failed: {$e->getMessage()}");
            toast()->error(__('def.unknown_error'))->push();
        }

        return response()->json(['success' => false]);
    }
}
