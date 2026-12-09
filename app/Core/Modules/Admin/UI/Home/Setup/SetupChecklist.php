<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Home\Setup;

use Flute\Admin\Packages\MainSettings\Surfaces\FluteKeySurface;
use Flute\Core\Database\Entities\Currency;
use Flute\Core\Database\Entities\NavbarItem;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\SocialNetwork;
use Flute\Core\Delivery\DeliveryCheck;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Platform\Storage\PlatformInstallationStore;

/**
 * Extension point for the setup checklist. Core seeds the common steps; modules add theirs via register().
 * One instance per container. The owner dismisses it project-wide (config flag); other admins hide it for themselves.
 */
final class SetupChecklist
{
    public const DISMISSED_KEY = 'admin.setup_checklist_dismissed';

    private const DONE_CACHE = 'admin.setup_checklist.done';

    // A step that reads live state (a worker's heartbeat, a speed check) must not move the progress back and forth within one visit.
    private const DONE_SECONDS = 86400;

    private const PENDING_CACHE = 'admin.setup_checklist.pending';

    private const PENDING_SECONDS = 60;

    /** @var array<string, SetupStep> */
    private array $steps = [];

    public static function withCore(): self
    {
        $list = new self();

        foreach (self::coreSteps() as $step) {
            $list->register($step);
        }

        return $list;
    }

    /** Re-registering a key replaces the step: package initialize() may re-run. */
    public function register(SetupStep $step): self
    {
        $this->steps[$step->key] = $step;

        return $this;
    }

    /**
     * @param callable(string):bool $can
     * @return list<array{step: SetupStep, done: bool}>
     */
    public function evaluate(callable $can): array
    {
        $steps = array_values(array_filter($this->steps, static function (SetupStep $s) use ($can): bool {
            try {
                return (bool) $can($s->permission);
            } catch (\Throwable) {
                return false;
            }
        }));
        usort($steps, static fn(SetupStep $a, SetupStep $b): int => $a->order <=> $b->order);

        // Done is cached for a day, not done for a minute; any admin save or settings write forgets the not-done part.
        $known = cache()->get(self::DONE_CACHE, []);
        $known = is_array($known) ? $known : [];
        $pending = cache()->get(self::PENDING_CACHE, []);
        $pending = is_array($pending) ? $pending : [];
        $now = time();
        $found = [];
        $missing = [];
        $rows = [];
        foreach ($steps as $s) {
            if (isset($known[$s->key])) {
                $done = true;
            } elseif (is_int($pending[$s->key] ?? null) && ( $now - $pending[$s->key] ) < self::PENDING_SECONDS) {
                $done = false;
            } else {
                $done = $s->isDone();
                if ($done) {
                    $found[$s->key] = true;
                } else {
                    $missing[$s->key] = $now;
                }
            }

            $rows[] = ['step' => $s, 'done' => $done];
        }
        if ($found !== []) {
            cache()->set(self::DONE_CACHE, $known + $found, self::DONE_SECONDS);
        }
        if ($missing !== []) {
            cache()->set(self::PENDING_CACHE, $missing + $pending, self::PENDING_SECONDS);
        }

        return $rows;
    }

    /** Steps not done yet are probed again on the next page. */
    public static function forgetPending(): void
    {
        if (function_exists('cache')) {
            cache()->delete(self::PENDING_CACHE);
        }
    }

    /** @return array<string, SetupStep> */
    public function all(): array
    {
        return $this->steps;
    }

    public function isDismissed(): bool
    {
        return (bool) config(self::DISMISSED_KEY, false);
    }

    public function dismiss(): void
    {
        config()->set(self::DISMISSED_KEY, true);
        config()->saveOne('admin');
    }

    /** @return list<SetupStep> */
    private static function coreSteps(): array
    {
        $hasName = (string) config('app.name', 'Flute') !== 'Flute';
        $hasLogo = !str_ends_with((string) config('app.logo', ''), 'assets/img/logo.svg');
        $brand = match (true) {
            $hasName && !$hasLogo => 'brand_logo',
            !$hasName && $hasLogo => 'brand_name',
            default => 'brand',
        };

        return [
            new SetupStep(
                'brand',
                "admin-home.setup.steps.{$brand}.title",
                "admin-home.setup.steps.{$brand}.desc",
                '/admin/main-settings',
                'admin.system',
                static fn(): bool => $hasName && $hasLogo,
                2,
                10,
                'sl.linear.pallete-2',
                'appearance/studio',
            ),
            new SetupStep(
                'key',
                'admin-home.setup.steps.key.title',
                'admin-home.setup.steps.key.desc',
                'surface:' . FluteKeySurface::ID,
                'admin.boss',
                self::keyConnected(...),
                1,
                15,
                'sl.linear.key',
            ),
            new SetupStep(
                'server',
                'admin-home.setup.steps.server.title',
                'admin-home.setup.steps.server.desc',
                '/admin/servers/add',
                'admin.servers',
                static fn(): bool => Server::query()->count() > 0,
                5,
                20,
                'sl.linear.server',
                'start/servers',
            ),
            new SetupStep(
                'delivery',
                'admin-home.setup.steps.delivery.title',
                'admin-home.setup.steps.delivery.desc',
                '/admin/servers',
                'admin.servers',
                self::pluginSeen(...),
                10,
                25,
                'sl.linear.server',
                'start/servers',
            ),
            new SetupStep(
                'speed',
                'admin-home.setup.steps.speed.title',
                'admin-home.setup.steps.speed.desc',
                '/admin/about-system',
                'admin.boss',
                self::fastEnough(...),
                10,
                70,
                'sl.linear.rocket',
            ),
            new SetupStep(
                'performance',
                'admin-home.setup.steps.performance.title',
                'admin-home.setup.steps.performance.desc',
                '/admin/main-settings#platform~is_performance',
                'admin.system',
                static fn(): bool => filter_var(config('app.is_performance', false), FILTER_VALIDATE_BOOLEAN),
                1,
                72,
                'sl.linear.bolt',
            ),
            new SetupStep(
                'payments',
                'admin-home.setup.steps.payments.title',
                'admin-home.setup.steps.payments.desc',
                '/admin/payment/gateways/add',
                'admin.gateways',
                self::paymentsReady(...),
                5,
                30,
                'sl.linear.card',
                'start/payments',
            ),
            new SetupStep(
                'studio',
                'admin-home.setup.steps.studio.title',
                'admin-home.setup.steps.studio.desc',
                '/?studio=1',
                'sections.theme',
                self::studioPublished(...),
                5,
                35,
                'sl.linear.palette-round',
            ),
            new SetupStep(
                'roles',
                'admin-home.setup.steps.roles.title',
                'admin-home.setup.steps.roles.desc',
                '/admin/roles',
                'admin.roles',
                // ponytail: the installer seeds exactly `admin` + `user`; a third role means the owner made one.
                static fn(): bool => Role::query()->count() > 2,
                3,
                40,
                'sl.linear.shield-check',
                'users/roles',
            ),
            new SetupStep(
                'menu',
                'admin-home.setup.steps.menu.title',
                'admin-home.setup.steps.menu.desc',
                '/admin/structure',
                'admin',
                self::menuEdited(...),
                3,
                50,
                'sl.linear.hamburger-menu',
            ),
            new SetupStep(
                'login',
                'admin-home.setup.steps.login.title',
                'admin-home.setup.steps.login.desc',
                '/admin/socials',
                'admin.socials',
                static fn(): bool => SocialNetwork::query()->where('enabled', true)->count() > 0,
                2,
                60,
                'sl.linear.login-3',
                'users/sign-in',
            ),
        ];
    }

    /** A menu link changed after install is the owner's own; one a module added on install is not, until the owner edits it. */
    private static function menuEdited(): bool
    {
        try {
            $byModule = array_flip(array_map('intval', array_column(
                db()->select('item_id')->from('module_nav_items')->fetchAll(),
                'item_id',
            )));
        } catch (\Throwable) {
            $byModule = [];
        }

        return self::menuTouched(array_map(static fn(NavbarItem $item): array => [
            'id' => $item->id,
            'created' => $item->createdAt->getTimestamp(),
            'updated' => $item->updatedAt?->getTimestamp(),
        ], NavbarItem::query()->fetchAll()), $byModule);
    }

    /**
     * Items a module put in are not the owner's work; an edited item or one added after the starter set is.
     *
     * @param list<array{id: int, created: int, updated: ?int}> $items
     * @param array<int, mixed> $byModule item id => anything
     */
    public static function menuTouched(array $items, array $byModule): bool
    {
        $own = array_filter($items, static fn(array $item): bool => !isset($byModule[$item['id']]));
        $seeded = $own === [] ? null : min(array_column($own, 'created'));

        foreach ($items as $item) {
            if (( ( $item['updated'] ?? $item['created'] ) - $item['created'] ) > 1) {
                return true;
            }
            if (!isset($byModule[$item['id']]) && $seeded !== null && ( $item['created'] - $seeded ) > 60) {
                return true;
            }
        }

        return false;
    }

    private static function keyConnected(): bool
    {
        $store = app(PlatformInstallationStore::class); // @mago-expect analysis:mixed-assignment — untyped container helper

        return $store instanceof PlatformInstallationStore && $store->isActivated();
    }

    /** A link token alone proves nothing: the plugin has to have spoken to the site at least once. */
    public static function pluginSeen(): bool
    {
        return Server::query()->where('connect_token_prefix', '!=', null)->where('lastSeenAt', '!=', null)->count() > 0;
    }

    // No self-request: a step that is not done is asked on every admin page.
    private static function fastEnough(): bool
    {
        foreach (DeliveryCheck::report(request()->server->all(), probe: false) as $finding) {
            if (in_array($finding['severity'], ['warning', 'danger'], true)) {
                return false;
            }
        }

        return true;
    }

    /** Anything published from Studio (theme, frame, texts, inserts, css) counts. */
    private static function studioPublished(): bool
    {
        $layers = app(SiteLayers::class); // @mago-expect analysis:mixed-assignment — untyped container helper
        if (!$layers instanceof SiteLayers) {
            return false;
        }

        foreach ($layers->all() as $row) {
            if ($row['publishedRevision'] > 0) {
                return true;
            }
        }

        return false;
    }

    /** Done only when a player could actually pay: an enabled method whose module is installed and that has a currency. */
    public static function paymentsReady(): bool
    {
        $drivers = app(GatewayRegistry::class);
        foreach (Currency::query()->load('paymentGateways')->fetchAll() as $currency) {
            foreach ($currency->paymentGateways as $gateway) {
                if ($gateway->enabled && $drivers->has($gateway->adapter)) {
                    return true;
                }
            }
        }

        return false;
    }
}
