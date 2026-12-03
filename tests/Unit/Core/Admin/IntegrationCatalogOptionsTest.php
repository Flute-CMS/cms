<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Integrations {
    // The shared stub echoes keys; this one gives the test key a real translation and defers the rest to it.
    if (!function_exists(__NAMESPACE__ . '\__')) {
        function __(string $key, array|string $replacements = [], ?string $locale = null): string
        {
            return $key === 'example.plugin.label' ? 'Example stats' : \__($key, $replacements, $locale);
        }
    }
}

namespace Flute\Tests\Unit\Core\Admin {
    use Flute\Admin\Packages\Server\Integrations\IntegrationCatalog;
    use Flute\Core\Services\Concerns\ManagesIntegrations;
    use Flute\Tests\Support\FluteTestCase;

    final class IntegrationCatalogOptionsTest extends FluteTestCase
    {
        public static function setUpBeforeClass(): void
        {
            parent::setUpBeforeClass();
            require_once BASE_PATH . 'tests/Support/translator_stub.php';
        }

        public function test_options_keep_strings_and_choice_lists_and_drop_the_rest(): void
        {
            $reserved = [
                'driver',
                'host',
                'port',
                'user',
                'password',
                'database',
                'prefix',
                'table_name',
                'last_status',
                'last_error',
                'last_checked_at',
            ];
            $options = [
                'server_id' => 'example.options.server_id',
                'mode' => [
                    'label' => 'example.options.mode',
                    'choices' => ['a' => 'example.mode.a', 'b' => 'example.mode.b'],
                ],
                'no_choices' => ['label' => 'example.options.broken'],
                'Upper' => 'example.options.upper',
                'number' => 42,
                ...array_fill_keys($reserved, 'example.options.reserved'),
            ];

            $plugin = self::register('example', ['label' => 'Example', 'options' => $options])['example'];

            self::assertSame(
                [
                    'server_id' => 'example.options.server_id',
                    'mode' => [
                        'label' => 'example.options.mode',
                        'choices' => ['a' => 'example.mode.a', 'b' => 'example.mode.b'],
                    ],
                ],
                $plugin['options'],
            );
        }

        public function test_label_falls_back_to_the_key_and_translates_only_a_dotted_key(): void
        {
            $catalog =
                self::register('example', ['label' => ''])
                + self::register('example_stats', ['label' => 'example.plugin.label'])
                + self::register('example_bans', ['label' => 'Example Bans 2.0']);

            self::assertSame('example', $catalog['example']['label']);
            self::assertSame('Example stats', $catalog['example_stats']['label']);
            self::assertSame('Example Bans 2.0', $catalog['example_bans']['label']);
        }

        /**
         * @param array<string, mixed> $meta
         * @return array<string, array<string, mixed>>
         */
        private static function register(string $key, array $meta): array
        {
            $registry = new class {
                use ManagesIntegrations;
            };
            $registry->registerIntegration($key, $meta + ['games' => ['730']]);

            return IntegrationCatalog::catalog($registry->registeredIntegrations());
        }
    }
}
