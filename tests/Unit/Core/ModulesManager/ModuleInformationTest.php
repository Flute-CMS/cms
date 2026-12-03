<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\ModulesManager;

use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Tests\Support\FluteTestCase;
use Nette\Utils\JsonException;

final class ModuleInformationTest extends FluteTestCase
{
    public function test_module_information_uses_defaults_for_optional_fields(): void
    {
        $module = new ModuleInformation('{"name":"Demo"}', 'demo');

        self::assertSame('demo', $module->key);
        self::assertSame('Demo', $module->name);
        self::assertSame('', $module->description);
        self::assertSame('1.0.0', $module->version);
        self::assertSame([], $module->authors);
        self::assertSame([], $module->providers);
        self::assertSame([], $module->dependencies);
    }

    public function test_module_information_casts_object_dependencies_and_providers_to_arrays(): void
    {
        $module = new ModuleInformation(
            '{"name":"Demo","providers":["Demo\\\\Provider"],"dependencies":{"Other":"^1.0"}}',
            'demo',
        );

        self::assertSame(['Demo\\Provider'], $module->providers);
        self::assertSame(['Other' => '^1.0'], $module->dependencies);
    }

    public function test_settings_page_is_read_only_when_it_is_an_admin_path(): void
    {
        $settings = static fn(string $json): string => ( new ModuleInformation($json, 'demo') )->settings;

        self::assertSame('/admin/demo/settings', $settings('{"name":"Demo","settings":"/admin/demo/settings"}'));
        self::assertSame('', $settings('{"name":"Demo"}'));
        self::assertSame('', $settings('{"name":"Demo","settings":"https://evil.example/admin/x"}'));
        self::assertSame('', $settings('{"name":"Demo","settings":"/profile"}'));
        self::assertSame('', $settings('{"name":"Demo","settings":"javascript:alert(1)"}'));
        self::assertSame('', $settings('{"name":"Demo","settings":["/admin/x"]}'));
    }

    public function test_authors_given_as_objects_are_read_as_names(): void
    {
        $module = new ModuleInformation(
            '{"name":"Demo","authors":[{"name":"Team","role":"Developer"},"Solo",{"role":"Anonymous"},["x"]]}',
            'demo',
        );

        self::assertSame(['Team', 'Solo'], $module->authors);
    }

    public function test_numeric_fields_are_read_as_text(): void
    {
        $module = new ModuleInformation('{"name":123,"version":2,"url":5}', 'demo');

        self::assertSame('123', $module->name);
        self::assertSame('2', $module->version);
        self::assertSame('5', $module->url);
    }

    public function test_a_module_without_a_name_is_refused_with_a_reason(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('has no "name"');

        new ModuleInformation('{"version":"1.0"}', 'demo');
    }

    public function test_invalid_module_json_is_rejected(): void
    {
        $this->expectException(JsonException::class);

        new ModuleInformation('{broken', 'demo');
    }
}
