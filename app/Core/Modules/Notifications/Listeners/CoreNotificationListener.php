<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Notifications\Listeners;

use DateTimeImmutable;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserDevice;
use Flute\Core\Events\GrantExpiredEvent;
use Flute\Core\Events\GrantExpiringEvent;
use Flute\Core\Modules\Auth\Events\UserLoggedInEvent;
use Flute\Core\Modules\Auth\Events\UserRegisteredEvent;
use Flute\Core\Modules\Auth\Events\UserVerifiedEvent;
use Flute\Core\Modules\Payments\Events\PaymentSuccessEvent;
use Throwable;

class CoreNotificationListener
{
    public static function onUserRegistered(UserRegisteredEvent $event): void
    {
        try {
            $user = $event->getUser();

            notify('core.welcome', $user, [
                'name' => $user->name,
            ]);
        } catch (Throwable $e) {
            logs()->error('Notification [core.welcome] failed: ' . $e->getMessage());
        }
    }

    public static function onUserLoggedIn(UserLoggedInEvent $event): void
    {
        try {
            $user = $event->getUser();
            $request = app(\Flute\Core\Support\FluteRequest::class);

            $ip = $request->getClientIp();
            $userAgent = $request->headers->get('User-Agent', '');
            $deviceName = self::parseDeviceName($userAgent);

            $existing = UserDevice::findOne([
                'user_id' => $user->id,
                'deviceDetails' => $userAgent,
                'ip' => $ip,
            ]);

            if ($existing === null) {
                notify('core.new_device_login', $user, [
                    'ip' => $ip,
                    'device' => $deviceName,
                    'time' => date('d.m.Y H:i'),
                ]);
            }
        } catch (Throwable $e) {
            logs()->error('Notification [core.new_device_login] failed: ' . $e->getMessage());
        }
    }

    public static function onPaymentSuccess(PaymentSuccessEvent $event): void
    {
        try {
            $invoice = $event->getInvoice();
            $user = $event->getUser();

            notify('core.payment_success', $user, [
                'amount' => number_format($invoice->originalAmount, 2),
                'gateway' => $invoice->gateway,
                'transaction_id' => $invoice->transactionId,
            ]);
        } catch (Throwable $e) {
            logs()->error('Notification [core.payment_success] failed: ' . $e->getMessage());
        }
    }

    public static function onUserVerified(UserVerifiedEvent $event): void
    {
        try {
            notify('core.email_verified', $event->getUser());
        } catch (Throwable $e) {
            logs()->error('Notification [core.email_verified] failed: ' . $e->getMessage());
        }
    }

    public static function onGrantExpiring(GrantExpiringEvent $event): void
    {
        self::notifyGrant('core.grant_expiring', $event->user, $event->label, $event->expiresAt);
    }

    public static function onGrantExpired(GrantExpiredEvent $event): void
    {
        self::notifyGrant('core.grant_expired', $event->user, $event->label, $event->expiresAt);
    }

    protected static function notifyGrant(string $key, User $user, string $item, DateTimeImmutable $at): void
    {
        try {
            notify($key, $user, ['item' => $item, 'date' => $at->format('d.m.Y H:i')]);
        } catch (Throwable $e) {
            logs()->error("Notification [{$key}] failed: " . $e->getMessage());
        }
    }

    protected static function parseDeviceName(string $userAgent): string
    {
        $browser = 'Unknown';
        $os = 'Unknown';

        if (str_contains($userAgent, 'Firefox')) {
            $browser = 'Firefox';
        } elseif (str_contains($userAgent, 'Edg')) {
            $browser = 'Edge';
        } elseif (str_contains($userAgent, 'OPR') || str_contains($userAgent, 'Opera')) {
            $browser = 'Opera';
        } elseif (str_contains($userAgent, 'Chrome')) {
            $browser = 'Chrome';
        } elseif (str_contains($userAgent, 'Safari')) {
            $browser = 'Safari';
        }

        if (str_contains($userAgent, 'Windows')) {
            $os = 'Windows';
        } elseif (str_contains($userAgent, 'Mac OS')) {
            $os = 'macOS';
        } elseif (str_contains($userAgent, 'Linux')) {
            $os = 'Linux';
        } elseif (str_contains($userAgent, 'Android')) {
            $os = 'Android';
        } elseif (str_contains($userAgent, 'iPhone') || str_contains($userAgent, 'iPad')) {
            $os = 'iOS';
        }

        return "{$browser} / {$os}";
    }
}
