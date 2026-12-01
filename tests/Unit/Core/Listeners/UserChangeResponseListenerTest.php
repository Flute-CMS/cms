<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Concerns {
    // Guarded: namespaced functions are process-global and other files declare this stub too.
    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(?string $key = null, mixed $default = null): mixed
        {
            return $default;
        }
    }
}

namespace Flute\Tests\Unit\Core\Listeners {
    use Flute\Core\Database\Entities\User;
    use Flute\Core\Events\ResponseEvent;
    use Flute\Core\Events\UserChangedEvent;
    use Flute\Core\Listeners\UserChangeResponseListener;
    use Flute\Tests\Support\FluteTestCase;
    use Symfony\Component\HttpFoundation\Response;

    final class UserChangeResponseListenerTest extends FluteTestCase
    {
        public static function setUpBeforeClass(): void
        {
            parent::setUpBeforeClass();
            require_once dirname(__DIR__, 3) . '/Support/logs_stub.php';
            require_once dirname(__DIR__, 3) . '/Support/services_config_stub.php';
        }

        public function test_user_change_trigger_merges_existing_hx_trigger_and_is_one_shot(): void
        {
            $user = new User();
            $user->id = 7;
            $user->name = 'Ada';
            $user->email = 'ada@example.test';
            $user->balance = 42;
            $user->last_logged = new \DateTimeImmutable();
            UserChangeResponseListener::onUserChanged(new UserChangedEvent($user));

            $response = new Response('', 200, [
                'HX-Trigger' => '{"saved":{"id":99}}',
            ]);
            UserChangeResponseListener::onResponse(new ResponseEvent($response));

            $trigger = json_decode((string) $response->headers->get('HX-Trigger'), true);
            self::assertSame(['id' => 99], $trigger['saved']);
            self::assertSame(7, $trigger['user-change']['id']);
            self::assertSame('Ada', $trigger['user-change']['name']);
            self::assertTrue($trigger['user-change']['online']);

            $nextResponse = new Response();
            UserChangeResponseListener::onResponse(new ResponseEvent($nextResponse));

            self::assertFalse($nextResponse->headers->has('HX-Trigger'));
        }

        public function test_invalid_existing_hx_trigger_is_replaced_with_user_change_payload(): void
        {
            $user = new User();
            $user->id = 8;
            $user->name = 'Grace';
            UserChangeResponseListener::onUserChanged(new UserChangedEvent($user));
            $response = new Response('', 200, [
                'HX-Trigger' => 'not-json',
            ]);

            UserChangeResponseListener::onResponse(new ResponseEvent($response));

            $trigger = json_decode((string) $response->headers->get('HX-Trigger'), true);
            self::assertSame(['user-change'], array_keys($trigger));
            self::assertSame(8, $trigger['user-change']['id']);
        }
    }
}
