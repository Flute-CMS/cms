<?php

declare(strict_types = 1);

/*
 * ProfileEditSurface: auth gate, action allow-list, current password on savePassword, last-social safety,
 * delete confirm handshake, validation errors. Helpers are stubbed per namespace: no container.
 */

namespace Flute\Core\Modules\Profile\Wire {
    use Flute\Tests\Unit\CoreModules\Profile\ProfileSurfaceState;

    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array $args = []): string
        {
            return $key;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(string $key, mixed $default = null): mixed
        {
            return ProfileSurfaceState::config($key, $default);
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\user')) {
        function user(): object
        {
            return ProfileSurfaceState::userService();
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\app')) {
        function app(?string $id = null): object
        {
            return ProfileSurfaceState::app($id);
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\auth')) {
        function auth(): object
        {
            return ProfileSurfaceState::auth();
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\url')) {
        function url(string $path = ''): object
        {
            return new class($path) {
                public function __construct(
                    private string $path,
                ) {
                }

                public function __toString(): string
                {
                    return $this->path;
                }
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\transaction')) {
        function transaction(mixed $entity, string $op = 'save'): object
        {
            return new class() {
                public function run(): void
                {
                }
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\request')) {
        function request(): object
        {
            return new class() {
                public function getClientIp(): string
                {
                    return '203.0.113.7';
                }
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\session')) {
        function session(): object
        {
            return new class() {
                public function set(string $key, mixed $value): void
                {
                }

                public function getId(): string
                {
                    return 'unit-session';
                }
            };
        }
    }
}

namespace Flute\Core\Modules\Auth\Services {
    // passwordFingerprint() reads config('app.key'), so it is stubbed here too.
    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(string $key, mixed $default = null): mixed
        {
            return $key === 'app.key' ? 'unit-test-app-key' : $default;
        }
    }
}

namespace Flute\Core\Validator {
    // Container-less runtime lacks FluteValidator's template globals and __(): inert stubs, guarded so real ones are never shadowed.
    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array $args = []): string
        {
            return $key;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\template')) {
        function template(): object
        {
            return new class() {
                public function addGlobal(string $key, mixed $value): void
                {
                }
            };
        }
    }
}

namespace Flute\Tests\Unit\CoreModules\Profile {
    use Flute\Admin\UI\Action\ActionResult;
    use Flute\Admin\UI\PageContext;
    use Flute\Core\Modules\Profile\Wire\ProfileEditSurface;
    use Flute\Tests\Support\FluteTestCase;

    final class ProfileSurfaceState
    {
        public static array $config = [];

        public static ?object $currentUser = null;

        public static bool $loggedIn = true;

        public static bool $deleted = false;

        public static bool $loggedOut = false;

        public static int $passwordChecks = 0;

        public static bool $elevated = false;

        public static bool $changedElsewhere = false;

        public static function reset(): void
        {
            self::$config = [
                'auth.validation.name.min_length' => 1,
                'auth.validation.name.max_length' => 50,
                'auth.validation.login.min_length' => 1,
                'auth.validation.login.max_length' => 50,
                'auth.validation.password.min_length' => 6,
                'auth.validation.password.max_length' => 100,
                'auth.registration.confirm_email' => false,
            ];
            self::$currentUser = null;
            self::$loggedIn = true;
            self::$deleted = false;
            self::$loggedOut = false;
            self::$passwordChecks = 0;
            self::$elevated = false;
            self::$changedElsewhere = false;
        }

        public static function config(string $key, mixed $default = null): mixed
        {
            return self::$config[$key] ?? $default;
        }

        public static function userService(): object
        {
            return new class() {
                public function isLoggedIn(): bool
                {
                    return ProfileSurfaceState::$loggedIn;
                }

                public function getCurrentUser(): ?object
                {
                    return ProfileSurfaceState::$currentUser;
                }

                public function updateUser(object $user): void
                {
                }
            };
        }

        public static function auth(): object
        {
            return new class() {
                public function logout(): void
                {
                    ProfileSurfaceState::$loggedOut = true;
                }

                public function revokeSignIns(object $user, bool $keepThisSession = false): int
                {
                    return 0;
                }

                public function claimCredentialChange(object $user, callable $save): void
                {
                    if (ProfileSurfaceState::$changedElsewhere) {
                        throw new \Flute\Core\Exceptions\AccessChangedException();
                    }
                    $save();
                }

                public function revokeVerificationTokens(object $user): void
                {
                }
            };
        }

        public static function app(?string $id): object
        {
            // The surface resolves FluteValidator via app(); hand back the real one.
            if ($id === \Flute\Core\Validator\FluteValidator::class) {
                return new \Flute\Core\Validator\FluteValidator();
            }

            // Real PrivacyService over a recording queue: an erase job on the queue means the account was deleted.
            if ($id === \Flute\Core\Privacy\PrivacyService::class) {
                return new \Flute\Core\Privacy\PrivacyService(new class() implements
                    \Flute\Core\Privacy\Contracts\JobDispatcherInterface {
                    public function push(string $type, array $payload, int $delaySeconds = 0): int
                    {
                        if ($type === \Flute\Core\Privacy\Jobs\EraseUserDataJob::class) {
                            ProfileSurfaceState::$deleted = true;
                        }

                        return 1;
                    }
                }, new class() extends \Flute\Core\Services\AuditLogService {
                    public function record(
                        string $action,
                        string $entity,
                        string|int|null $entityId = null,
                        ?array $payload = null,
                        ?\Flute\Core\Database\Entities\User $actor = null,
                        ?string $ip = null,
                    ): ?\Flute\Core\Database\Entities\AuditLog {
                        return null;
                    }
                });
            }

            // The budget itself is pinned by CurrentPasswordGuardTest against the real throttler.
            if ($id === \Flute\Core\Modules\Auth\Services\Support\CurrentPasswordGuard::class) {
                return new class() {
                    public function verify(
                        int $userId,
                        ?string $hash,
                        string $password,
                        string $source,
                        string $ip,
                    ): bool {
                        if (++ProfileSurfaceState::$passwordChecks > 10) {
                            throw new \Flute\Core\Exceptions\TooManyRequestsException();
                        }

                        return $hash !== null && password_verify($password, $hash);
                    }
                };
            }

            // The player-name sync after a rename is pinned by PlayerAccountLinkerIntegrationTest.
            if ($id === \Flute\Core\Players\PlayerService::class) {
                return new class() {
                    public function accountRenamed(object $user, string $previous): void
                    {
                    }
                };
            }

            if ($id === \Flute\Core\Authorization\ElevationService::class) {
                return new class() {
                    public function passes(): bool
                    {
                        return ProfileSurfaceState::$elevated;
                    }
                };
            }

            return new class() {};
        }
    }

    class FakeProfileUser
    {
        public int $id = 1;

        public ?string $login = 'tester';

        public string $email = 'tester@example.com';

        public ?string $name = 'Tester';

        public ?string $uri = null;

        public mixed $password = '$2y$10$abcdefghijklmnopqrstuv'; // present by default

        public ?\DateTimeImmutable $password_updated_at = null;

        public bool $hidden = false;

        public array $socialNetworks = [];

        public function setPassword(string $value): void
        {
            $this->password = password_hash($value, PASSWORD_BCRYPT);
        }

        public function getSocialNetwork(string $key): ?object
        {
            return null;
        }

        public function removeSocialNetwork(string $key): void
        {
        }
    }

    final class ProfileEditSurfaceTest extends FluteTestCase
    {
        protected function setUp(): void
        {
            parent::setUp();
            ProfileSurfaceState::reset();
            ProfileSurfaceState::$currentUser = new FakeProfileUser();
        }

        private function surface(): ProfileEditSurface
        {
            return new ProfileEditSurface();
        }

        private function ctx(array $input): PageContext
        {
            return PageContext::permissive($input);
        }

        public function test_authorize_requires_logged_in_user(): void
        {
            ProfileSurfaceState::$loggedIn = true;
            self::assertTrue($this->surface()->authorize($this->ctx([])));

            ProfileSurfaceState::$loggedIn = false;
            self::assertFalse(
                $this->surface()->authorize($this->ctx([])),
                'An unauthenticated session must not be authorized for the profile-edit surface.',
            );
        }

        public function test_only_declared_actions_are_dispatchable(): void
        {
            $registry = $this->surface()->actions($this->ctx([]));

            $expected = [
                'saveProfile',
                'saveAccount',
                'savePassword',
                'savePrivacy',
                'changeVisibility',
                'removeSocial',
                'saveChannels',
                'saveTemplates',
                'requestDataExport',
                'deleteAccount',
            ];
            foreach ($expected as $name) {
                self::assertTrue($registry->has($name), "Action '{$name}' must be registered.");
            }

            // An arbitrary action string reaches no method: only registered actions are callable.
            self::assertFalse($registry->has('mount'));
            self::assertFalse($registry->has('render'));
            self::assertFalse($registry->has('__construct'));
            self::assertNull($registry->get('arbitraryMethod'));
        }

        public function test_no_fragment_is_exposed(): void
        {
            self::assertNull($this->surface()->renderFragment('anything', $this->ctx([])));
        }

        public function test_save_password_rejects_wrong_current_password(): void
        {
            $user = new FakeProfileUser();
            $user->setPassword('correct-horse');
            ProfileSurfaceState::$currentUser = $user;

            $result = $this->surface()->savePassword($this->ctx([
                'current_password' => 'wrong-password',
                'new_password' => 'new-secret-123',
                'new_password_confirmation' => 'new-secret-123',
            ]));

            self::assertFalse($result->isOk(), 'Wrong current password must fail.');
            self::assertSame('flute:form.errors', $result->operations()[0]['event']);
            self::assertArrayHasKey('current_password', $result->operations()[0]['payload']['errors']);
        }

        public function test_a_spent_current_password_budget_answers_with_a_toast(): void
        {
            ProfileSurfaceState::$currentUser->password = password_hash('correct-horse', PASSWORD_BCRYPT);
            $input = [
                'current_password' => 'wrong-password',
                'new_password' => 'brand-new-pass',
                'new_password_confirmation' => 'brand-new-pass',
            ];

            for ($i = 0; $i < 10; $i++) {
                $this->surface()->savePassword($this->ctx($input));
            }

            $input['current_password'] = 'correct-horse';
            $result = $this->surface()->savePassword($this->ctx($input));

            self::assertSame('flute:toast', $result->operations()[0]['event']);
            self::assertSame('auth.too_many_requests', $result->operations()[0]['payload']['message']);
        }

        public function test_save_password_accepts_correct_current_password(): void
        {
            $user = new FakeProfileUser();
            $user->setPassword('correct-horse');
            ProfileSurfaceState::$currentUser = $user;

            $result = $this->surface()->savePassword($this->ctx([
                'current_password' => 'correct-horse',
                'new_password' => 'new-secret-123',
                'new_password_confirmation' => 'new-secret-123',
            ]));

            self::assertTrue($result->isOk());
            self::assertSame('flute:toast', $result->operations()[0]['event']);
        }

        public function test_a_password_changed_meanwhile_from_another_session_refuses_the_second_change(): void
        {
            $user = new FakeProfileUser();
            $user->setPassword('correct-horse');
            ProfileSurfaceState::$currentUser = $user;
            ProfileSurfaceState::$changedElsewhere = true;

            $result = $this->surface()->savePassword($this->ctx([
                'current_password' => 'correct-horse',
                'new_password' => 'new-secret-123',
                'new_password_confirmation' => 'new-secret-123',
            ]));

            self::assertFalse($result->isOk());
            self::assertSame(
                'profile.edit.main.change_password.changed_elsewhere',
                $result->operations()[0]['payload']['errors']['new_password'] ?? null,
            );
            self::assertTrue(password_verify('correct-horse', (string) $user->password));
        }

        public function test_remove_social_blocks_last_social_for_passwordless_account(): void
        {
            ProfileSurfaceState::$currentUser = $this->passwordlessWith(['steam' => false]);

            $this->assertRefused($this->surface()->removeSocial($this->ctx(['socialKey' => 'steam'])));
        }

        public function test_remove_social_keeps_the_last_identity_that_confirms_a_passwordless_account(): void
        {
            // Registered through Steam, Discord linked later from the profile: Discord never confirms the owner.
            ProfileSurfaceState::$currentUser = $this->passwordlessWith(['steam' => false, 'discord' => true]);

            $this->assertRefused($this->surface()->removeSocial($this->ctx(['socialKey' => 'steam'])));
        }

        /** @param array<string, bool> $links network key => linked from a signed-in session */
        private function passwordlessWith(array $links): \Flute\Core\Database\Entities\User
        {
            $user = new \Flute\Core\Database\Entities\User();
            $user->id = 1;
            $user->password = null;

            foreach ($links as $key => $linkedSignedIn) {
                $network = new \Flute\Core\Database\Entities\SocialNetwork();
                $network->key = $key;
                $link = new \Flute\Core\Database\Entities\UserSocialNetwork();
                $link->id = count($user->socialNetworks) + 1;
                $link->socialNetwork = $network;
                $link->setAdditional(
                    $linkedSignedIn
                        ? [\Flute\Core\Database\Entities\UserSocialNetwork::LINKED_SIGNED_IN => true]
                        : null,
                );
                $user->socialNetworks[] = $link;
            }

            return $user;
        }

        private function assertRefused(\Flute\Admin\UI\Action\ActionResult $result): void
        {
            self::assertSame('flute:toast', $result->operations()[0]['event']);
            self::assertSame('error', $result->operations()[0]['payload']['type']);
            foreach ($result->operations() as $op) {
                self::assertNotSame('flute:component.reload', $op['event']);
            }
        }

        private function deletableUser(): \Flute\Core\Database\Entities\User
        {
            $user = new \Flute\Core\Database\Entities\User();
            $user->id = 1;
            $user->login = 'tester';
            $user->name = 'Tester';
            $user->password = password_hash('secret', PASSWORD_BCRYPT);

            return ProfileSurfaceState::$currentUser = $user;
        }

        public function test_delete_account_requires_confirmation_before_deleting(): void
        {
            $this->deletableUser();

            $result = $this->surface()->deleteAccount($this->ctx([
                'delete_confirmation' => 'tester', // matches login
                'current_password' => 'secret',
                // NOTE: no confirmed_action -> first pass, must NOT delete
            ]));

            self::assertFalse(ProfileSurfaceState::$deleted, 'Account must NOT be deleted before confirmation.');
            self::assertSame('flute:confirm', $result->operations()[0]['event']);
            self::assertSame('delete_account_confirmation', $result->operations()[0]['payload']['actionKey']);
        }

        public function test_delete_account_validates_typed_confirmation(): void
        {
            $this->deletableUser();

            $result = $this->surface()->deleteAccount($this->ctx([
                'delete_confirmation' => 'WRONG',
                'current_password' => 'secret',
                'confirmed_action' => 'delete_account_confirmation',
            ]));

            self::assertFalse(ProfileSurfaceState::$deleted, 'A mistyped confirmation must not delete.');
            self::assertFalse($result->isOk());
            self::assertSame('flute:form.errors', $result->operations()[0]['event']);
        }

        public function test_delete_account_deletes_only_after_confirmation_and_match(): void
        {
            $this->deletableUser();

            $result = $this->surface()->deleteAccount($this->ctx([
                'delete_confirmation' => 'tester',
                'current_password' => 'secret',
                'confirmed_action' => 'delete_account_confirmation',
            ]));

            self::assertTrue(ProfileSurfaceState::$deleted, 'Confirmed + matching typed login must queue the erasure.');
            self::assertTrue(ProfileSurfaceState::$loggedOut, 'Delete must log the session out.');
            self::assertTrue($result->isOk());
        }

        public function test_an_account_without_a_login_confirms_deletion_with_its_name(): void
        {
            $this->deletableUser();
            ProfileSurfaceState::$currentUser->login = null;
            $input = ['current_password' => 'secret', 'confirmed_action' => 'delete_account_confirmation'];

            $this->surface()->deleteAccount($this->ctx([...$input, 'delete_confirmation' => '']));
            self::assertFalse(ProfileSurfaceState::$deleted);

            $this->surface()->deleteAccount($this->ctx([...$input, 'delete_confirmation' => 'Tester']));
            self::assertTrue(ProfileSurfaceState::$deleted);
        }

        public function test_an_account_without_a_password_is_deleted_only_after_a_fresh_sign_in(): void
        {
            $this->deletableUser();
            ProfileSurfaceState::$currentUser->login = null;
            ProfileSurfaceState::$currentUser->password = null;
            $input = ['delete_confirmation' => 'Tester', 'confirmed_action' => 'delete_account_confirmation'];

            $result = $this->surface()->deleteAccount($this->ctx($input));
            self::assertFalse(ProfileSurfaceState::$deleted, 'The public name alone must not delete the account.');
            self::assertArrayHasKey('delete_confirmation', $result->operations()[0]['payload']['errors']);

            ProfileSurfaceState::$elevated = true;
            $this->surface()->deleteAccount($this->ctx($input));
            self::assertTrue(ProfileSurfaceState::$deleted);
        }

        public function test_delete_account_requires_the_current_password(): void
        {
            $this->deletableUser();

            foreach (['', 'wrong'] as $password) {
                $result = $this->surface()->deleteAccount($this->ctx([
                    'delete_confirmation' => 'tester',
                    'current_password' => $password,
                    'confirmed_action' => 'delete_account_confirmation',
                ]));

                self::assertFalse(ProfileSurfaceState::$deleted, 'A missing or wrong password must not delete.');
                self::assertFalse(ProfileSurfaceState::$loggedOut);
                self::assertSame('flute:form.errors', $result->operations()[0]['event']);
            }
        }

        public function test_save_profile_invalid_name_yields_form_errors(): void
        {
            $result = $this->surface()->saveProfile($this->ctx([
                'name' => '', // required
            ]));

            self::assertFalse($result->isOk());
            self::assertSame('flute:form.errors', $result->operations()[0]['event']);
            self::assertArrayHasKey('errors', $result->operations()[0]['payload']);
        }

        public function test_save_profile_valid_succeeds(): void
        {
            $result = $this->surface()->saveProfile($this->ctx([
                'name' => 'Valid Name',
            ]));

            self::assertTrue($result->isOk());
            self::assertSame('flute:toast', $result->operations()[0]['event']);
        }

        public function test_save_profile_merges_privacy_and_clears_uri(): void
        {
            $user = ProfileSurfaceState::$currentUser;
            self::assertInstanceOf(FakeProfileUser::class, $user);
            $user->uri = 'old-slug';
            $user->hidden = false;

            $result = $this->surface()->saveProfile($this->ctx([
                'name' => 'Valid Name',
                'uri' => '',
                'privacy' => 'hidden',
            ]));

            self::assertTrue($result->isOk());
            self::assertNull($user->uri);
            self::assertTrue($user->hidden);
            self::assertSame('Valid Name', $user->name);
        }

        public function test_wire_config_has_no_public_native_gate(): void
        {
            $config = self::loadConfigWithoutEnv('config/wire.php', 'WIRE_PUBLIC_NATIVE');

            self::assertIsArray($config);
            self::assertArrayNotHasKey(
                'public_native',
                $config,
                'wire.public_native gate was removed — the profile-edit surface is always registered.',
            );
        }

        public function test_action_result_is_the_shared_engine_type(): void
        {
            // Same ActionResult as the admin engine, serialized by the shared EventSerializer.
            $result = $this->surface()->savePrivacy($this->ctx(['privacy' => 'hidden']));
            self::assertInstanceOf(ActionResult::class, $result);
            self::assertTrue($result->isOk());
        }
    }
}
