<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Modules\Services\ModuleArchiveInstaller;
use Flute\Admin\Packages\Modules\Services\ModuleUploadInstaller;
use Flute\Tests\Support\FluteTestCase;

final class ModuleArchiveJsonTest extends FluteTestCase
{
    public function test_module_json_validation_rejects_non_scalar_required_fields(): void
    {
        $json = tempnam(sys_get_temp_dir(), 'flute-module-json-');
        self::assertIsString($json);
        file_put_contents($json, json_encode([
            'name' => ['NotScalar'],
            'version' => '1.0.0',
        ]));

        try {
            self::assertFalse(( new ModuleArchiveInstaller() )->validateModuleJson(
                $json,
                ModuleUploadInstaller::REQUIRED_MODULE_JSON_FIELDS,
            ));
        } finally {
            @unlink($json);
        }
    }

    public function test_temp_module_information_uses_valid_json_payload_and_module_key(): void
    {
        $module = ( new ModuleArchiveInstaller() )->createTempModuleInfo([
            'key' => 'SafeModule',
            'name' => 'Safe Module',
            'version' => '1.2.3',
        ]);

        self::assertSame('SafeModule', $module->key);
        self::assertSame('Safe Module', $module->name);
        self::assertSame('1.2.3', $module->version);
    }
}
