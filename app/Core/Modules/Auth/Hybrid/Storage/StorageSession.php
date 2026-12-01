<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Hybrid\Storage;

use Hybridauth\Storage\StorageInterface;
use Throwable;

class StorageSession implements StorageInterface
{
    public function get($key)
    {
        $storage = session()->get('HYBRIDAUTH::STORAGE', []);

        $value = $storage[$key] ?? null;

        if (is_array($value) && isset($value['__lateObject'])) {
            try {
                return unserialize($value['__lateObject'], ['allowed_classes' => [
                    \Hybridauth\Adapter\OAuth2::class,
                    \Hybridauth\Adapter\OAuth1::class,
                    \Hybridauth\Adapter\OpenID::class,
                    \Hybridauth\Provider\Discord::class,
                    \Hybridauth\Provider\Steam::class,
                    \Hybridauth\Provider\Google::class,
                    \Hybridauth\Provider\GitHub::class,
                    \Hybridauth\Provider\Facebook::class,
                    \Hybridauth\Provider\Twitter::class,
                    \Hybridauth\Provider\Telegram::class,
                    \Hybridauth\Data\Collection::class,
                    \Hybridauth\User\Profile::class,
                    \Hybridauth\User\Contact::class,
                    \Hybridauth\User\Activity::class,
                    \Hybridauth\HttpClient\Util::class,
                ]]);
            } catch (Throwable $e) {
                logs()->warning('Failed to unserialize Hybridauth stored object: ' . $e->getMessage());

                return $value;
            }
        }

        return $value;
    }

    public function set($key, $value): void
    {
        $storage = session()->get('HYBRIDAUTH::STORAGE', []);

        if (is_object($value)) {
            $value = ['__lateObject' => serialize($value)];
        }

        $storage[$key] = $value;

        session()->set('HYBRIDAUTH::STORAGE', $storage);
    }

    public function delete($key = null): void
    {
        if ($key === null) {
            session()->remove('HYBRIDAUTH::STORAGE');

            return;
        }

        $storage = session()->get('HYBRIDAUTH::STORAGE', []);

        if (isset($storage[$key])) {
            unset($storage[$key]);
            session()->set('HYBRIDAUTH::STORAGE', $storage);
        }
    }

    public function deleteMatch($key): void
    {
        $storage = session()->get('HYBRIDAUTH::STORAGE', []);

        foreach (array_keys($storage) as $k) {
            if (str_contains((string) $k, $key)) {
                unset($storage[$k]);
            }
        }

        session()->set('HYBRIDAUTH::STORAGE', $storage);
    }

    public function clear(): void
    {
        session()->remove('HYBRIDAUTH::STORAGE');
    }
}
