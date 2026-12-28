<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

use Closure;
use Flute\Core\Database\Entities\PaymentGateway as PaymentGatewayEntity;
use Flute\Core\Modules\Payments\Contracts\GatewayDriver;
use Flute\Core\Modules\Payments\Factories\GatewayFactory;
use Flute\Core\Modules\Payments\Factories\PaymentDriverFactory;
use Flute\Core\Modules\Payments\Initializers\GatewayInitializer;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use LogicException;
use ReflectionClass;
use Throwable;

/**
 * Gateway drivers by id (= `definition()->id` = `PaymentGateway.adapter`). The id index follows
 * the registered drivers: modules may still be registering when the first lookup happens.
 */
final class GatewayRegistry
{
    /** @var null|Closure(string): GatewayHttp */
    private ?Closure $http = null;

    /** @var array{list<GatewayDriver>, array<string, list<GatewayDriver>>}|null the drivers it was built from, and the index */
    private ?array $index = null;

    public function __construct(
        private readonly SurfaceRegistry $surfaces,
        private readonly PaymentDriverFactory $legacy,
    ) {
    }

    /**
     * Tests: what answers a driver's API calls instead of the network.
     *
     * @param null|Closure(string): GatewayHttp $factory gateway id => its client
     */
    public function httpUsing(?Closure $factory): void
    {
        $this->http = $factory;
    }

    /**
     * A driver written against {@see GatewayDriver}; null for an unknown or legacy id.
     *
     * @throws LogicException two drivers claim the id — neither may handle money until one is removed
     */
    public function native(string $id): ?GatewayDriver
    {
        $claimed = $this->byId()[$id] ?? [];
        if (count($claimed) > 1) {
            throw new LogicException("Payment gateway [{$id}] is registered by two drivers.");
        }
        $found = $claimed[0] ?? null;

        if ($found !== null && in_array($id, $this->legacyIds(), true)) {
            throw new LogicException("Payment gateway [{$id}] is registered by both a legacy and a new driver.");
        }

        return $found;
    }

    public function has(string $id): bool
    {
        return in_array($id, $this->ids(), true);
    }

    /** @return list<string> new and legacy drivers */
    public function ids(): array
    {
        return array_values(array_unique([...$this->nativeIds(), ...$this->legacyIds()]));
    }

    /** @return list<string> ids of drivers written against {@see GatewayDriver} */
    public function nativeIds(): array
    {
        return array_map('strval', array_keys($this->byId()));
    }

    /**
     * Drivers by definition id; the index is kept while the registered drivers stay the same, since building definitions is not free.
     *
     * @return array<string, list<GatewayDriver>>
     */
    private function byId(): array
    {
        $drivers = $this->drivers();
        if ($this->index === null || $this->index[0] !== $drivers) {
            $byId = [];
            foreach ($drivers as $driver) {
                $byId[$driver->definition()->id][] = $driver;
            }
            $this->index = [$drivers, $byId];
        }

        return $this->index[1];
    }

    public function definition(string $id): ?GatewayDefinition
    {
        return $this->native($id)?->definition();
    }

    /** Whether the gateway's driver learns the sum only after the payment ({@see GatewayDefinition::openAmount()}). */
    public static function opensAmount(string $adapter): bool
    {
        try {
            return self::opensIn(payments(), $adapter);
        } catch (Throwable) {
            // Two drivers claim the id: the payment is refused at start anyway.
            return false;
        }
    }

    /** @param object $payments the payments() facade; a test double of it has no gateway registry */
    private static function opensIn(object $payments, string $adapter): bool
    {
        return (
            $payments instanceof GatewayInitializer
            && ( $payments->gateways()->definition($adapter)->openAmount ?? false )
        );
    }

    /** The address to give the provider. A legacy driver keeps the one already saved in dashboards. */
    public function webhookUrl(string $id): string
    {
        return PaymentUrls::webhookFor($id, $this->native($id) === null);
    }

    /** Read-only: a payment never writes to the gateway row. */
    public function context(PaymentGatewayEntity $gateway): GatewayContext
    {
        $settings = GatewayFactory::normalizeConfig($gateway->getSettings());

        return new GatewayContext(
            $gateway->adapter,
            new GatewaySettings($settings),
            (bool) ( $settings['testMode'] ?? false ),
            new PaymentUrls($gateway->adapter),
            $this->http !== null ? ( $this->http )($gateway->adapter) : $this->trustingHttp($gateway->adapter),
        );
    }

    /** The picture the owner uploaded; without one, or when its file is gone, the logo the driver ships. */
    public function imageUrl(PaymentGatewayEntity $gateway): ?string
    {
        $image = $gateway->image;

        return $image !== null && $image !== '' && ( str_contains($image, '://') || is_file(public_path($image)) )
            ? asset($image)
            : $this->logoUrl($gateway->adapter);
    }

    /** Public address of the logo the driver ships; null — none, or the driver is unknown. */
    public function logoUrl(string $id): ?string
    {
        try {
            return $this->fileUrl($id, $this->native($id)?->definition()->logo);
        } catch (LogicException) {
            return null;
        }
    }

    /** Public address of a file the driver ships (a logo, a payment method mark); null — none. */
    public function fileUrl(string $id, ?string $path): ?string
    {
        try {
            $driver = $this->native($id);
        } catch (LogicException) {
            return null;
        }
        if ($driver === null || $path === null || !is_file($file = self::moduleFile($driver, $path))) {
            return null;
        }

        $relative = substr((string) realpath($file), strlen((string) realpath(BASE_PATH . 'app')) + 1);

        return app(\Flute\Core\Template\TemplateAssets::class)->assetFunction($relative, true);
    }

    /**
     * A path inside the driver's module: the module root is the nearest folder above the driver that holds a module.json.
     */
    private static function moduleFile(GatewayDriver $driver, string $path): string
    {
        $dir = dirname((string) ( new ReflectionClass($driver) )->getFileName());
        $root = $dir;
        // Never above the site: `open_basedir` turns a look outside it into an error.
        while (strlen($root) > strlen(rtrim((string) realpath(BASE_PATH), '/')) && !is_file($root . '/module.json')) {
            $root = dirname($root);
        }

        // No manifest above the driver (a test fixture): the documented <module>/Surfaces/ layout.
        $root = is_file($root . '/module.json') ? $root : dirname($dir);

        return $root . '/' . ltrim($path, '/');
    }

    /** A client that also trusts the roots the driver ships; null — the default client. */
    private function trustingHttp(string $id): ?GatewayHttp
    {
        try {
            $driver = $this->native($id);
        } catch (LogicException) {
            // A conflicting id is refused where money is handled; the context stays as it was.
            return null;
        }
        $roots = $driver?->definition()->trustedRoots;
        if ($driver === null || $roots === null) {
            return null;
        }

        $bundle = Support\TrustedRoots::bundle(self::moduleFile($driver, $roots));

        return $bundle !== null ? new GatewayHttp('payments.' . $id, caBundle: $bundle) : null;
    }

    /** @return list<GatewayDriver> */
    private function drivers(): array
    {
        return $this->surfaces->providersAs(SurfaceKeys::PAYMENT_GATEWAY, GatewayDriver::class);
    }

    /**
     * Legacy drivers are registered under a free-form key while the gateway row holds
     * the driver's adapter name, so both identify one.
     *
     * @return list<string>
     */
    private function legacyIds(): array
    {
        $ids = [];

        foreach (array_keys($this->legacy->getDrivers()) as $key) {
            $ids[] = (string) $key;

            try {
                $ids[] = $this->legacy->make((string) $key)->getAdapter();
            } catch (Throwable) {
                continue;
            }
        }

        return array_values(array_unique(array_filter($ids, static fn(string $id): bool => $id !== '')));
    }
}
