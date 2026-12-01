<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Fixtures;

use Flute\Core\Modules\Payments\Exceptions\GatewayException;
use Flute\Core\Modules\Payments\Gateway\AbstractCodeGateway;
use Flute\Core\Modules\Payments\Gateway\Field;
use Flute\Core\Modules\Payments\Gateway\GatewayContext;
use Flute\Core\Modules\Payments\Gateway\GatewayDefinition;
use Flute\Core\Modules\Payments\Gateway\Money;
use RuntimeException;

/** A code gateway: `GOOD<amount>` is worth that many EUR once, `CRASH1` fails unexpectedly, anything else is refused. */
final class CodeNativeGateway extends AbstractCodeGateway
{
    /** @var array<string, true> codes the gateway has already taken */
    public static array $taken = [];

    public static int $asked = 0;

    public function definition(): GatewayDefinition
    {
        return GatewayDefinition::make('CodeNative')->fields(Field::secret('key')->required());
    }

    public function codeCurrency(GatewayContext $ctx): string
    {
        return 'EUR';
    }

    public function codeShop(GatewayContext $ctx): ?string
    {
        return 'https://codes.example.test/#' . $ctx->settings->string('key');
    }

    public function redeem(string $code, GatewayContext $ctx): Money
    {
        ++self::$asked;

        if ($code === 'CRASH1') {
            throw new RuntimeException('driver crashed');
        }

        if (preg_match('/^GOOD(\d+)$/', $code, $m) !== 1 || isset(self::$taken[$code])) {
            throw new GatewayException('invalid code');
        }

        self::$taken[$code] = true;

        return Money::ofMajor($m[1], 'EUR');
    }
}
