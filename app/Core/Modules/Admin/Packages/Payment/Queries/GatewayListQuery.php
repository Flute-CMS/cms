<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Queries;

use Flute\Admin\Packages\Payment\Support\PaymentProviders;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;

/**
 * Read model for the payment methods list: search, status filter and sort whitelist, returning plain row arrays.
 */
final class GatewayListQuery
{
    public const READY = 'ready';

    public const MISSING = 'missing';

    /** Sort allow-list: public column key => Cycle entity field. */
    /** @var list<array<string, mixed>>|null */
    private ?array $modules = null;

    /** @var array<int, true>|null */
    private ?array $withCurrency = null;

    private const SORT = [
        'identity' => 'name',
        'createdAt' => 'createdAt',
    ];

    /**
     * Every gateway matching the filters, working ones first — the list shows them
     * in two groups, so it is not paged.
     *
     * @return list<array<string, mixed>>
     */
    public function all(TableState $state): array
    {
        $field = self::SORT[$state->sort() ?? ''] ?? 'createdAt';
        $dir = strtoupper($state->direction()) === 'ASC' ? 'ASC' : 'DESC';

        $rows = [];
        foreach ($this->build($state)->orderBy($field, $dir)->limit(200)->fetchAll() as $gateway) {
            $rows[] = $this->toRow($gateway);
        }

        return $rows;
    }

    /** @return \Cycle\ORM\Select<PaymentGateway> */
    private function build(TableState $state): \Cycle\ORM\Select
    {
        $select = rep(PaymentGateway::class)->select();

        $q = trim($state->search());
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $select->where(static function ($qb) use ($like): void {
                $qb->where('name', 'like', $like)->orWhere('adapter', 'like', $like);
            });
        }

        $status = (string) ( $state->filters()['status'] ?? '' );
        if ($status === 'active') {
            $select->where('enabled', true);
        } elseif ($status === 'inactive') {
            $select->where('enabled', false);
        }

        return $select;
    }

    /**
     * @return array<string, mixed>
     */
    private function toRow(PaymentGateway $gateway): array
    {
        // Seeded or orphaned rows whose module is gone cannot take payments and have no page to open.
        $missing = !app(GatewayRegistry::class)->has($gateway->adapter);
        $href = $missing ? null : (string) url('/admin/payment/gateways/' . $gateway->id);
        $image = (string) $gateway->image;
        $driver = $missing ? '' : PaymentProviders::driverName($gateway->adapter);

        return [
            'id' => $gateway->id,
            '_href' => $href,
            'url' => $href,
            'name' => $gateway->name,
            'adapter' => $gateway->adapter,
            'driver' => strcasecmp($driver, (string) $gateway->name) === 0 ? '' : $driver,
            'driverMissing' => $missing,
            'group' => $missing ? self::MISSING : self::READY,
            'moduleUrl' => $missing ? $this->moduleUrl($gateway->adapter) : null,
            // A logo whose file is gone would draw a broken picture; the card falls back to the name.
            'image' => $image !== '' && !$missing && is_file(public_path($image))
                ? asset($image)
                : ( $missing ? null : PaymentProviders::logoFor($gateway->adapter) ),
            'enabled' => $gateway->enabled,
            'noCurrency' => !$missing && !isset($this->withCurrency()[$gateway->id]),
            'fee' => $gateway->fee,
            'bonus' => $gateway->bonus,
            'createdAt' => isset($gateway->createdAt) ? $gateway->createdAt->format(default_date_format()) : '',
        ];
    }

    /** @return array<int, true> ids of the gateways offered in at least one currency */
    private function withCurrency(): array
    {
        if ($this->withCurrency === null) {
            $this->withCurrency = [];
            foreach (db()
                ->select('paymentGateway_id')
                ->distinct()
                ->from('currency_payment_gateways')
                ->fetchAll() as $row) {
                $this->withCurrency[(int) $row['paymentGateway_id']] = true;
            }
        }

        return $this->withCurrency;
    }

    /** The page of the module that brings this provider, else the extensions catalogue. */
    private function moduleUrl(string $adapter): string
    {
        $needle = strtolower((string) preg_replace('/[^a-z0-9]/i', '', $adapter));

        // One catalog read per list, not one per orphaned row.
        $this->modules ??= PaymentProviders::modules();
        foreach ($this->modules as $module) {
            $key = strtolower((string) preg_replace('/[^a-z0-9]/i', '', (string) $module['key']));
            if ($needle !== '' && ( str_contains($key, $needle) || str_contains($needle, $key) )) {
                return (string) $module['more'];
            }
        }

        return (string) url('/admin/marketplace');
    }
}
