<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Servers;

use Flute\Core\Servers\DeliveryStatus;
use Flute\Tests\Support\FluteTestCase;

/** A plugin's own reason text is shown as it came, even when it looks like a list index. */
final class DeliveryReasonTest extends FluteTestCase
{
    public function test_a_digit_from_a_plugin_is_not_read_as_a_known_code(): void
    {
        foreach (['0', '6', '7'] as $text) {
            self::assertSame($text, DeliveryStatus::reasonLabel($text));
        }
    }

    public function test_every_known_code_reads_in_every_language_that_has_the_file(): void
    {
        $codes = ( new \ReflectionClassConstant(DeliveryStatus::class, 'CODES') )->getValue();
        $files = glob(BASE_PATH . 'i18n/*/gamelink.php') ?: [];
        self::assertGreaterThan(10, count($files));

        foreach ($files as $file) {
            $reasons = ( require $file )['delivery']['reason'] ?? [];
            foreach ($codes as $code) {
                self::assertNotEmpty($reasons[$code] ?? null, basename(dirname($file)) . ": {$code}");
            }
        }
    }
}
