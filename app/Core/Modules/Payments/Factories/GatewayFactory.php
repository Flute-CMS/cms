<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Factories;

use Flute\Core\Database\Entities\PaymentGateway as PaymentGatewayEntity;
use Flute\Core\Modules\Payments\Exceptions\PaymentException;
use GuzzleHttp\Client as GuzzleClient;
use Http\Adapter\Guzzle7\Client as GuzzleAdapter;
use Omnipay\Common\GatewayInterface;
use Omnipay\Common\Http\PsrClient;
use Omnipay\Omnipay;
use Throwable;

class GatewayFactory
{
    /**
     * @param PaymentGatewayEntity $gatewayEntity Payment gateway entity.
     *
     * @throws PaymentException
     */
    public function create(PaymentGatewayEntity $gatewayEntity): ?GatewayInterface
    {
        try {
            $gateway = Omnipay::create($gatewayEntity->adapter, $this->buildHttpClient());
            $config = $this->decryptConfig($gatewayEntity);
            $gateway->initialize($config);

            return $gateway;
        } catch (Throwable $e) {
            $masked = substr($gatewayEntity->additional, 0, 4) . '***';
            logs()->warning("Gateway init failed: {$gatewayEntity->adapter}: {$e->getMessage()}", [
                'adapter' => $gatewayEntity->adapter,
                'config' => $masked,
            ]);

            if (is_debug()) {
                throw new PaymentException("Failed to initialize gateway '{$gatewayEntity->adapter}'", 0, $e);
            }

            return null;
        }
    }

    /**
     * Read-only: a payment must never mutate the gateway row; a legacy plaintext row is read as-is.
     */
    private function decryptConfig(PaymentGatewayEntity $gatewayEntity): array
    {
        $raw = $gatewayEntity->additional;

        $decoded = json_decode($raw, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return self::normalizeConfig($decoded);
        }

        try {
            $json = encrypt()->decryptString($raw);
        } catch (Throwable $e) {
            logs()->warning('Gateway config decryption failed: ' . $e->getMessage());

            throw new PaymentException('Failed to decrypt gateway configuration');
        }

        $config = \Nette\Utils\Json::decode($json, forceArrays: true);

        if (!is_array($config)) {
            throw new PaymentException('Invalid gateway configuration');
        }

        return self::normalizeConfig($config);
    }

    /** Flattens the nested `keys` map and casts `testMode`; shared by every reader of gateway settings. */
    public static function normalizeConfig(array $config): array
    {
        if (isset($config['keys']) && is_array($config['keys'])) {
            $keys = $config['keys'];
            unset($config['keys']);
            $config = array_merge($config, $keys);
        }

        if (isset($config['testMode'])) {
            $config['testMode'] = filter_var($config['testMode'], FILTER_VALIDATE_BOOLEAN) ?? false;
        }

        return $config;
    }

    protected function buildHttpClient(): PsrClient
    {
        return new PsrClient(new GuzzleAdapter(new GuzzleClient([
            'connect_timeout' => 3.0,
            'timeout' => 10.0,
        ])));
    }
}
