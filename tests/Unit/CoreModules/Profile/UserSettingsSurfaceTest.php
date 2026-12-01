<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Profile;

use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Contracts\UserSettingsBody;
use Flute\Core\Modules\Profile\Contracts\UserSettingsSection;
use Flute\Core\Modules\Profile\UserCard;
use Flute\Core\Modules\Profile\Wire\UserSettingsSurface;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Core\Surfaces\Values\Field;
use PHPUnit\Framework\TestCase;

final class UserSettingsSurfaceTest extends TestCase
{
    /** @param \ArrayObject<int, array<string, mixed>> $saved */
    private static function surface(\ArrayObject $saved, ?User $viewer): UserSettingsSurface
    {
        $registry = new SurfaceRegistry();
        $registry->add(SurfaceKeys::USER_SETTINGS_SECTION, new class($saved) implements UserSettingsSection {
            public function __construct(
                private readonly \ArrayObject $saved,
            ) {
            }

            public function id(): string
            {
                return 'stats.privacy';
            }

            public function tab(): string
            {
                return 'main';
            }

            public function title(): string
            {
                return 'Statistics';
            }

            public function fields(User $user): array
            {
                return [
                    new Field('show_stats', 'Show my statistics', Field::TOGGLE, value: true),
                    new Field('motto', 'Motto', max: 10),
                    new Field('side', 'Side', Field::SELECT, required: true, options: ['t' => 'T', 'ct' => 'CT']),
                ];
            }

            public function save(User $user, array $values): void
            {
                $this->saved[] = ['user' => $user->id] + $values;
            }
        });

        return new UserSettingsSurface(new UserCard($registry), static fn(): ?User => $viewer);
    }

    private static function user(): User
    {
        $user = new User();
        $user->id = 4;

        return $user;
    }

    public function test_a_guest_cannot_reach_the_surface(): void
    {
        self::assertFalse(self::surface(new \ArrayObject(), null)->authorize(PageContext::permissive()));
        self::assertTrue(self::surface(new \ArrayObject(), self::user())->authorize(PageContext::permissive()));
    }

    public function test_only_declared_and_valid_values_reach_the_section(): void
    {
        $saved = new \ArrayObject();
        $surface = self::surface($saved, self::user());
        $save = static function (array $input) use ($surface) {
            $ctx = PageContext::permissive($input);

            return $surface->actions($ctx)->get('save')->run($ctx, static fn(string $class): callable => new $class());
        };

        $bad = $save(['section' => 'stats.privacy', 'motto' => 'far too long a motto', 'side' => 'spectator']);
        self::assertFalse($bad->isOk());
        self::assertSame(['motto', 'side'], array_keys($bad->operations()[0]['payload']['errors']));

        self::assertFalse($save(['section' => 'someone.else', 'side' => 't'])->isOk());
        self::assertSame([], $saved->getArrayCopy());

        $ok = $save([
            'section' => 'stats.privacy',
            'side' => 'ct',
            'motto' => ' gl hf ',
            'user' => 99,
            'role' => 'admin',
        ]);
        self::assertTrue($ok->isOk());
        self::assertSame(
            [['user' => 4, 'show_stats' => false, 'motto' => 'gl hf', 'side' => 'ct']],
            $saved->getArrayCopy(),
        );
    }

    public function test_an_informational_section_is_never_saved(): void
    {
        $registry = new SurfaceRegistry();
        $section = new class implements UserSettingsSection, UserSettingsBody {
            public bool $saved = false;

            public function id(): string
            {
                return 'sync.state';
            }

            public function tab(): string
            {
                return 'account';
            }

            public function title(): string
            {
                return 'Roles';
            }

            public function fields(User $user): array
            {
                return [];
            }

            public function save(User $user, array $values): void
            {
                $this->saved = true;
            }

            public function body(User $user): string
            {
                return '<p>Linked</p>';
            }
        };
        $registry->add(SurfaceKeys::USER_SETTINGS_SECTION, $section);
        $surface = new UserSettingsSurface(new UserCard($registry), static fn(): ?User => self::user());
        $ctx = PageContext::permissive(['section' => 'sync.state']);

        $result = $surface->actions($ctx)->get('save')->run($ctx, static fn(string $class): callable => new $class());

        self::assertFalse($result->isOk());
        self::assertFalse($section->saved);
    }
}
