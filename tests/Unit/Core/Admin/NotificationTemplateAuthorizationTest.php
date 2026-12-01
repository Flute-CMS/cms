<?php

declare(strict_types = 1);

/* Record-level gate for NotificationTemplates: lower-privileged actors get 403, permitted actors pass, bulk loops skip. */

namespace Flute\Admin\Platform\Concerns {
    use Flute\Tests\Unit\Core\Admin\NotificationTemplateAuthorizationTest as AuthTest;

    if (!function_exists(__NAMESPACE__ . '\\app')) {
        function app(?string $id = null): object
        {
            return AuthTest::resolveGate();
        }
    }
}

namespace Flute\Tests\Unit\Core\Admin {
    use Flute\Admin\Platform\Concerns\AuthorizesRecords;
    use Flute\Core\Authorization\AdminAuthorization;
    use Flute\Core\Authorization\Contracts\GateSession;
    use Flute\Core\Authorization\PolicyRegistry;
    use Flute\Core\Database\Entities\Notification;
    use Flute\Core\Database\Entities\NotificationTemplate;
    use Flute\Tests\Support\FluteTestCase;
    use ReflectionMethod;
    use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

    final class NotificationTemplateAuthorizationTest extends FluteTestCase
    {
        /** Gate the stubbed app() hands back to the trait for the current test. */
        private static ?AdminAuthorization $gate = null;

        public static function resolveGate(): AdminAuthorization
        {
            if (self::$gate === null) {
                throw new \LogicException('Gate not configured for this test.');
            }

            return self::$gate;
        }

        protected function tearDown(): void
        {
            self::$gate = null;
            parent::tearDown();
        }

        public function test_delete_blocks_lower_privileged_actor_at_record_level(): void
        {
            // Actor lacks 'admin.notifications'; no NotificationTemplate policy exists,
            // so the gate falls back to the string permission and DENIES.
            self::$gate = $this->gate(loggedIn: true, can: false);

            $this->expectException(AccessDeniedHttpException::class);
            $this->authorizeRecord([new NotificationTemplate(), 'notificationTemplate.delete', 'admin.notifications']);
        }

        public function test_delete_allows_permitted_actor(): void
        {
            self::$gate = $this->gate(loggedIn: true, can: true);

            $this->authorizeRecord([new NotificationTemplate(), 'notificationTemplate.delete', 'admin.notifications']);

            self::assertTrue(true);
        }

        public function test_save_and_reset_block_lower_privileged_actor(): void
        {
            self::$gate = $this->gate(loggedIn: true, can: false);

            foreach (['notificationTemplate.update', 'notificationTemplate.reset'] as $ability) {
                $threw = false;

                try {
                    $this->authorizeRecord([new NotificationTemplate(), $ability, 'admin.notifications']);
                } catch (AccessDeniedHttpException) {
                    $threw = true;
                }

                self::assertTrue($threw, "ability {$ability} must deny a lower-privileged actor");
            }
        }

        public function test_bulk_loop_skips_denied_records_without_aborting(): void
        {
            // The bulk loops use the non-throwing canMutateRecord() to skip denied ids.
            self::$gate = $this->gate(loggedIn: true, can: false);

            self::assertFalse($this->canMutateRecord([
                new NotificationTemplate(),
                'notificationTemplate.delete',
                'admin.notifications',
            ]));

            self::$gate = $this->gate(loggedIn: true, can: true);

            self::assertTrue($this->canMutateRecord([
                new NotificationTemplate(),
                'notificationTemplate.delete',
                'admin.notifications',
            ]));
        }

        public function test_broadcast_send_blocks_lower_privileged_actor(): void
        {
            self::$gate = $this->gate(loggedIn: true, can: false);

            $this->expectException(AccessDeniedHttpException::class);
            $this->authorizeRecord([new Notification(), 'notification.create', 'admin.notifications']);
        }

        private function gate(bool $loggedIn, bool $can): AdminAuthorization
        {
            $users = new class($loggedIn, $can) implements GateSession {
                public function __construct(
                    private bool $loggedIn,
                    private bool $can,
                ) {
                }

                public function isLoggedIn(): bool
                {
                    return $this->loggedIn;
                }

                public function can(string $permission): bool
                {
                    return $this->can;
                }

                public function canOn(string $ability, object $record): bool
                {
                    return $this->can;
                }
            };

            // Empty registry → no policy for these entities → string fallback path,
            // which is exactly the conservative contract the screens rely on.
            return new AdminAuthorization($users, new PolicyRegistry());
        }

        /**
         * @param array{0: object, 1: string, 2: string} $arguments
         */
        private function authorizeRecord(array $arguments): void
        {
            $consumer = $this->traitConsumer();
            ( new ReflectionMethod($consumer, 'authorizeRecord') )->invokeArgs($consumer, $arguments);
        }

        /**
         * @param array{0: object, 1: string, 2: string} $arguments
         */
        private function canMutateRecord(array $arguments): bool
        {
            $consumer = $this->traitConsumer();

            return ( new ReflectionMethod($consumer, 'canMutateRecord') )->invokeArgs($consumer, $arguments);
        }

        private function traitConsumer(): object
        {
            return new class() {
                use AuthorizesRecords;
            };
        }
    }
}
