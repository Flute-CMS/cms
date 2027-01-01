<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Services;

use Flute\Core\Database\Entities\RememberToken;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserBlock;
use Flute\Core\Database\Entities\UserDevice;
use Flute\Core\Exceptions\AccessChangedException;
use Flute\Core\Support\ElapsedTime;
use Throwable;

/**
 * Binds each authenticated session to its own UserDevice row; ending a session deletes that row, which is the revocation list.
 */
class SessionDeviceService
{
    public const SESSION_KEY = 'auth_device_id';

    private const TOUCH_KEY = 'auth_device_touched_at';

    private const TOUCH_INTERVAL = 300;

    /** Versions are left out: an updated browser is the same browser. */
    public static function sameBrowser(string $agent, string $other): bool
    {
        $name = static fn(string $value): string => (string) preg_replace('~(?<=/|rv:| OS )\d[\d._]*~', '', $value);

        return $name($agent) === $name($other);
    }

    /**
     * Bind the session to its own row: the row this session already holds for the user, else a new one.
     * Two sessions of one browser on one address are two rows, so «end the others» ends exactly the others.
     *
     * @throws AccessChangedException when a new row would outlive a revocation that ran after `$user` was loaded
     */
    public function bindCurrentSession(User $user): ?UserDevice
    {
        $request = request();
        $agent = mb_substr((string) $request->headers->get('User-Agent', ''), 0, 255);
        $ip = (string) $request->getClientIp();

        try {
            $held = $this->currentDeviceId();
            $device = $held === null
                ? null
                : UserDevice::query()->where('id', $held)->where('user_id', $user->id)->fetchOne();

            $save = static function (UserDevice $device) use ($agent, $ip): UserDevice {
                $device->deviceDetails = $agent;
                $device->ip = $ip;
                transaction($device)->run();

                return $device;
            };

            if ($device instanceof UserDevice) {
                $device->touch();
                $save($device);
            } else {
                $device = AccessVersion::guard($user, function () use ($user, $save): UserDevice {
                    $this->pruneStale($user);
                    $device = new UserDevice();
                    $device->user = $user;

                    return $save($device);
                });
            }
        } catch (AccessChangedException $e) {
            throw $e;
        } catch (Throwable $e) {
            logs()->warning('auth.device.bind_failed', ['reason' => $e->getMessage()]);

            return null;
        }

        session()->set(self::SESSION_KEY, $device->id);
        session()->set(self::TOUCH_KEY, time());

        return $device;
    }

    public static function lastKnownIp(int $userId): ?string
    {
        $ip = db()
            ->select('ip')
            ->from('user_devices')
            ->where('user_id', $userId)
            ->orderBy('last_used_at', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit(1)
            ->run()
            ->fetchColumn();

        return is_string($ip) && $ip !== '' ? $ip : null;
    }

    public function currentDeviceId(): ?int
    {
        $id = session()->get(self::SESSION_KEY);

        return is_int($id) && $id > 0 ? $id : null;
    }

    /**
     * False when the session's device was ended from another session. Sessions from
     * before device binding (no key yet) are bound on the spot instead.
     */
    public function isBoundDeviceAlive(User $user): bool
    {
        $deviceId = $this->currentDeviceId();

        if ($deviceId === null) {
            try {
                $this->bindCurrentSession($user);
            } catch (AccessChangedException) {
                return false;
            }

            return true;
        }

        $alive = (int) UserDevice::query()->where('id', $deviceId)->where('user_id', $user->id)->count() > 0;

        if ($alive && ( time() - (int) session()->get(self::TOUCH_KEY, 0) ) > self::TOUCH_INTERVAL) {
            $this->touch($deviceId);
        }

        return $alive;
    }

    /**
     * @return bool false when the device is not the user's (or is already gone)
     */
    public function revoke(User $user, int $deviceId): bool
    {
        $device = UserDevice::query()->where('id', $deviceId)->where('user_id', $user->id)->fetchOne();

        if (!$device instanceof UserDevice) {
            return false;
        }

        $this->deleteDevice($device);

        return true;
    }

    /**
     * «End the other sessions»: everything else that acts as the user ends with them.
     *
     * @return int number of ended devices
     */
    public function revokeOthers(User $user): int
    {
        return auth()->revokeSignIns($user, keepThisSession: true);
    }

    /**
     * Sessions only, with their remembered devices; ending access as a whole is {@see AuthService::revokeSignIns()}.
     * The kept session goes on but forgets its remember-me: a cookie from before would start a session that knows
     * nothing of this change. While the account is blocked an unbound row stays per ended one: a ban by address reads them.
     *
     * @return int number of ended devices
     */
    public function endAll(User $user, ?int $keepDeviceId = null): int
    {
        $count = 0;
        $keepAddresses = UserBlock::inForce()->where('user_id', $user->id)->count() > 0;

        foreach (UserDevice::query()->where('user_id', $user->id)->fetchAll() as $device) {
            if ($device->id === $keepDeviceId) {
                $this->forgetRemembered($device);

                continue;
            }

            $this->deleteDevice($device);
            $count++;

            if ($keepAddresses) {
                $address = new UserDevice();
                $address->user = $user;
                $address->deviceDetails = $device->deviceDetails;
                $address->ip = $device->ip;
                transaction($address)->run();
            }
        }

        return $count;
    }

    /**
     * Rows of sessions nobody can be using any more: not seen for longer than a remembered login lives.
     * Every login now opens a row, so without this the list would only grow.
     */
    private function pruneStale(User $user): void
    {
        $ttl = max(86400, (int) config('auth.remember_me_duration', 2592000));
        $before = ElapsedTime::shift(new \DateTimeImmutable(), -$ttl);

        foreach (UserDevice::query()->where('user_id', $user->id)->fetchAll() as $device) {
            $seen = $device->lastUsedAt ?? $device->createdAt;
            if ($seen !== null && $seen < $before) {
                $this->deleteDevice($device);
            }
        }
    }

    private function deleteDevice(UserDevice $device): void
    {
        $this->forgetRemembered($device);
        transaction($device, 'delete')->run();
    }

    private function forgetRemembered(UserDevice $device): void
    {
        foreach (RememberToken::query()->where('userDevice_id', $device->id)->fetchAll() as $token) {
            transaction($token, 'delete')->run();
        }
    }

    private function touch(int $deviceId): void
    {
        try {
            $device = UserDevice::findByPK($deviceId);
            if ($device instanceof UserDevice) {
                $device->touch();
                transaction($device)->run();
            }
            session()->set(self::TOUCH_KEY, time());
        } catch (Throwable $e) {
            logs()->warning('auth.device.touch_failed', ['reason' => $e->getMessage()]);
        }
    }
}
