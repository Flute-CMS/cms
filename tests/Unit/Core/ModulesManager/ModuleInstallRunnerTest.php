<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\ModulesManager;

use Flute\Core\ModulesManager\ModuleInstallRunner;
use Flute\Tests\Support\FluteTestCase;

final class ModuleInstallRunnerTest extends FluteTestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = sys_get_temp_dir() . '/flute-module-installs-' . bin2hex(random_bytes(4)) . '.json';
        ModuleInstallRunner::keepIn($this->file);
    }

    protected function tearDown(): void
    {
        ModuleInstallRunner::keepIn(null);
        @unlink($this->file);
        parent::tearDown();
    }

    public function test_an_error_text_in_a_legacy_encoding_does_not_cost_the_other_records(): void
    {
        ModuleInstallRunner::mark('runner-test-a', ModuleInstallRunner::PENDING);
        ModuleInstallRunner::mark('runner-test-b', ModuleInstallRunner::FAILED, "disk \xff full");

        self::assertSame(ModuleInstallRunner::PENDING, ModuleInstallRunner::state('runner-test-a')['state']);
        self::assertSame(ModuleInstallRunner::FAILED, ModuleInstallRunner::state('runner-test-b')['state']);
    }

    public function test_installs_are_recorded_side_by_side_whatever_the_case_of_the_slug(): void
    {
        ModuleInstallRunner::mark('runner-test-a', ModuleInstallRunner::PENDING);
        ModuleInstallRunner::mark('Runner-Test-B', ModuleInstallRunner::PENDING);

        ModuleInstallRunner::mark('runner-test-a', ModuleInstallRunner::FAILED, 'no archive');

        self::assertSame(['state' => 'failed', 'error' => 'no archive'], ModuleInstallRunner::state('runner-test-a'));
        self::assertSame(ModuleInstallRunner::PENDING, ModuleInstallRunner::state('runner-test-b')['state']);

        ModuleInstallRunner::forget('runner-test-b');
        self::assertSame('', ModuleInstallRunner::state('runner-test-b')['state']);
    }

    public function test_preparation_is_not_started_before_retry_after_and_only_one_resume_takes_it(): void
    {
        $slug = 'runner-test-a';
        self::assertTrue(ModuleInstallRunner::prepare($slug, 120, []));
        $state = ModuleInstallRunner::drive($slug);
        self::assertSame(ModuleInstallRunner::PREPARING, $state['state']);
        self::assertGreaterThan(0, $state['retry_after']);

        $records = json_decode((string) file_get_contents($this->file), true, flags: JSON_THROW_ON_ERROR);
        $records[$slug]['retry_at'] = time() - 1;
        file_put_contents($this->file, json_encode($records, JSON_THROW_ON_ERROR));
        self::assertFalse(ModuleInstallRunner::resume($slug, $records[$slug]['retry_at'] - 1));
        self::assertTrue(ModuleInstallRunner::resume($slug, $records[$slug]['retry_at']));
        self::assertFalse(ModuleInstallRunner::resume($slug, $records[$slug]['retry_at']));
        self::assertSame(ModuleInstallRunner::RUNNING, ModuleInstallRunner::state($slug)['state']);
    }

    public function test_preparation_cannot_keep_retrying_past_the_install_deadline(): void
    {
        self::assertFalse(ModuleInstallRunner::prepare('runner-test-a', 60, ['deadline' => time() + 1]));
        self::assertSame('', ModuleInstallRunner::state('runner-test-a')['state']);
    }
}
