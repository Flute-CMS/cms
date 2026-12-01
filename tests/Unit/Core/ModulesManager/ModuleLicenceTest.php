<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\ModulesManager;

use Composer\Autoload\ClassLoader;
use DateTimeImmutable;
use Flute\Core\ModulesManager\ModuleLicence;
use Flute\Tests\Support\FluteTestCase;
use RuntimeException;

final class ModuleLicenceTest extends FluteTestCase
{
    private const NOW = 1_800_000_000;

    public function test_a_module_in_a_live_grant_for_this_domain_loads(): void
    {
        self::assertTrue(self::allows(self::grant(), [], 'Alpha', 'example.com'));
        self::assertTrue(self::allows(self::grant(), [], 'Alpha', 'play.example.com'));
    }

    public function test_every_refusal_of_the_guard_withholds_the_module(): void
    {
        self::assertFalse(self::allows(null, [], 'Alpha', 'example.com'), 'no grant');
        self::assertFalse(self::allows(self::grant(['modules' => []]), [], 'Alpha', 'example.com'), 'not listed');
        self::assertFalse(
            self::allows(self::grant(['modules' => ['alpha' => 1]]), [], 'Alpha', 'example.com'),
            'not true',
        );
        self::assertFalse(self::allows(self::grant(), [], 'Alpha', 'other.com'), 'another domain');
        self::assertFalse(self::allows(self::grant(), [], 'Alpha', 'badexample.com'), 'a domain ending alike');
        self::assertFalse(self::allows(self::grant(['domain' => 'localhost']), [], 'Alpha', 'a.localhost'));
        self::assertFalse(self::allows(self::grant(['domain' => '10.0.0.1']), [], 'Alpha', 'x.10.0.0.1'));
    }

    public function test_the_grant_holds_until_the_second_its_grace_ends(): void
    {
        self::assertTrue(self::allows(self::grant(['grace_until' => self::NOW + 1]), [], 'Alpha', 'example.com'));
        self::assertFalse(self::allows(self::grant(['grace_until' => self::NOW]), [], 'Alpha', 'example.com'));
    }

    public function test_a_current_platform_answer_without_the_module_withholds_it_before_the_grant_refreshes(): void
    {
        $paid = self::entitlements([['slug' => 'alpha', 'status' => 'active']]);
        $lapsed = self::entitlements([['slug' => 'alpha', 'status' => 'expired']]);

        self::assertTrue(self::allows(self::grant(), $paid, 'Alpha', 'example.com'));
        self::assertFalse(self::allows(self::grant(), $lapsed, 'Alpha', 'example.com'));
        self::assertFalse(self::allows(self::grant(), self::entitlements([]), 'Alpha', 'example.com'));
    }

    public function test_an_expired_platform_answer_leaves_the_decision_to_the_grant(): void
    {
        $old = self::entitlements([], expires: self::NOW - 7200, grace: self::NOW - 3600);

        self::assertTrue(self::allows(self::grant(), $old, 'Alpha', 'example.com'));
    }

    public function test_a_grant_for_another_domain_is_named_as_the_cause(): void
    {
        $old = self::grant(['domain' => 'old.example']);

        self::assertNull(ModuleLicence::domainCause($old, 'old.example', 'old.example'), 'same domain');
        self::assertNull(ModuleLicence::domainCause($old, 'new.example', 'shop.old.example'), 'subdomain');
        self::assertNull(ModuleLicence::domainCause(null, 'new.example', 'new.example'), 'no grant, a plan matter');
        self::assertSame(
            ['moving' => true, 'domain' => 'new.example', 'host' => 'new.example'],
            ModuleLicence::domainCause($old, 'New.Example.:8088', 'new.example'),
            'app.url followed the platform',
        );
        self::assertSame(
            ['moving' => false, 'domain' => 'new.example', 'host' => 'other.example'],
            ModuleLicence::domainCause($old, 'new.example', 'other.example'),
            'app.url elsewhere',
        );
        self::assertSame(
            ['moving' => false, 'domain' => 'old.example', 'host' => 'other.example'],
            ModuleLicence::domainCause($old, '', 'other.example'),
            'no platform domain yet',
        );
    }

    public function test_only_code_folders_of_a_withheld_module_are_blocked(): void
    {
        $withheld = ['Alpha'];

        self::assertTrue(ModuleLicence::blocks('Flute\\Modules\\Alpha\\Services\\Cart', $withheld));
        self::assertTrue(ModuleLicence::blocks('\\Flute\\Modules\\Alpha\\Providers\\AlphaProvider', $withheld));
        self::assertFalse(ModuleLicence::blocks('Flute\\Modules\\Alpha\\Database\\Entities\\Order', $withheld));
        self::assertFalse(ModuleLicence::blocks('Flute\\Modules\\Alpha\\Contracts\\Priced', $withheld));
        self::assertFalse(ModuleLicence::blocks('Flute\\Modules\\Alpha\\Resources\\lang\\Keys', $withheld));
        self::assertFalse(ModuleLicence::blocks('Flute\\Modules\\Beta\\Services\\Open', $withheld));
        self::assertFalse(ModuleLicence::blocks('Flute\\Core\\Modules\\Alpha\\Thing', $withheld));
        self::assertFalse(ModuleLicence::blocks('Flute\\Modules\\alpha\\Services\\Cart', $withheld));
    }

    public function test_the_gate_keeps_the_composer_loader_from_including_a_withheld_class(): void
    {
        $root = sys_get_temp_dir() . '/flute-licence-gate-' . bin2hex(random_bytes(6));
        $module = 'LicGate' . bin2hex(random_bytes(4));
        mkdir($root . "/{$module}/Services", 0o775, true);
        mkdir($root . "/{$module}/Database/Entities", 0o775, true);
        file_put_contents($root . "/{$module}/Services/Boom.php", <<<PHP
            <?php
            namespace Flute\\Modules\\{$module}\\Services;
            throw new \\RuntimeException('FLUTE_LICENSE_ERROR module_not_licensed: test');
            PHP);
        file_put_contents($root . "/{$module}/Services/Fine.php", <<<PHP
            <?php
            namespace Flute\\Modules\\{$module}\\Services;
            final class Fine {}
            PHP);
        file_put_contents($root . "/{$module}/Database/Entities/Row.php", <<<PHP
            <?php
            namespace Flute\\Modules\\{$module}\\Database\\Entities;
            final class Row {}
            PHP);

        $loader = new ClassLoader();
        $loader->addPsr4('Flute\\Modules\\', $root . '/');
        $loader->register();
        $withheld = [$module];
        $gate = ModuleLicence::gate($loader, static function () use (&$withheld): array {
            return $withheld;
        });

        try {
            self::assertFalse(class_exists("Flute\\Modules\\{$module}\\Services\\Boom"));
            self::assertTrue(class_exists("Flute\\Modules\\{$module}\\Database\\Entities\\Row"));

            $withheld = [];
            self::assertTrue(class_exists("Flute\\Modules\\{$module}\\Services\\Fine"));
        } finally {
            spl_autoload_unregister($gate);
            $loader->unregister();
            exec('rm -rf ' . escapeshellarg($root));
        }
    }

    public function test_a_licence_error_is_found_anywhere_in_the_chain(): void
    {
        $guard = new RuntimeException('FLUTE_LICENSE_ERROR module_not_licensed: no licence');

        self::assertTrue(ModuleLicence::isLicenceError($guard));
        self::assertTrue(ModuleLicence::isLicenceError(new RuntimeException('View failed', 0, $guard)));
        self::assertFalse(ModuleLicence::isLicenceError(new RuntimeException('Mentions FLUTE_LICENSE_ERROR later')));
    }

    /**
     * @param array<array-key, mixed>|null $grant
     * @param array<array-key, mixed> $entitlements
     */
    private static function allows(?array $grant, array $entitlements, string $key, string $host): bool
    {
        return ModuleLicence::allows($grant, $entitlements, $key, $host, new DateTimeImmutable('@' . self::NOW));
    }

    /**
     * @param array<string, mixed> $override
     * @return array<string, mixed>
     */
    private static function grant(array $override = []): array
    {
        return $override
        + [
            'domain' => 'example.com',
            'modules' => ['alpha' => true],
            'issued_at' => self::NOW - 3600,
            'refresh_at' => self::NOW + 18000,
            'grace_until' => self::NOW + 169200,
        ];
    }

    /**
     * @param list<array<string, mixed>> $modules
     * @return array<string, mixed>
     */
    private static function entitlements(array $modules, int $expires = self::NOW + 3600, ?int $grace = null): array
    {
        return [
            'modules' => $modules,
            'expires_at' => date(DATE_ATOM, $expires),
            'grace_until' => date(DATE_ATOM, $grace ?? ( $expires + 86400 )),
        ];
    }
}
