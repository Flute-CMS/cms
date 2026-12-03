<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\App;

use Flute\Tests\Support\IntegrationTestCase;

final class CliCommandsIntegrationTest extends IntegrationTestCase
{
    public function test_route_commands_boot_real_app_and_expose_registered_routes(): void
    {
        $list = $this->runCli(['route:list', '--no-ansi']);

        self::assertSame(0, $list['exitCode']);
        self::assertStringContainsString('List of registered routes:', $list['output']);
        self::assertStringContainsString('pages.offline', $list['output']);
        self::assertStringContainsString('/offline', $list['output']);

        $detail = $this->runCli(['route:detail', 'offline', '--no-ansi']);

        self::assertSame(0, $detail['exitCode']);
        self::assertStringContainsString("Information about route 'pages.offline'", $detail['output']);
        self::assertStringContainsString('PageController@offline', $detail['output']);
    }

    public function test_cli_commands_report_bad_user_input_without_php_warnings(): void
    {
        $missingRoute = $this->runCli(['route:detail', '/definitely-missing-route', '--no-ansi']);

        self::assertSame(1, $missingRoute['exitCode']);
        self::assertStringContainsString(
            "Route with path '/definitely-missing-route' not found.",
            $missingRoute['output'],
        );
        self::assertStringNotContainsString('PHP Warning', $missingRoute['output']);
        self::assertStringNotContainsString('Fatal error', $missingRoute['output']);
    }

    /**
     * @param list<string> $arguments
     * @return array{exitCode: int, output: string}
     */
    private function runCli(array $arguments): array
    {
        $php = PHP_BINARY;
        $command = array_merge([$php, self::projectPath('flute')], $arguments);
        $escaped = array_map(static fn(string $part): string => escapeshellarg($part), $command);

        exec(implode(' ', $escaped) . ' 2>&1', $output, $exitCode);

        return [
            'exitCode' => $exitCode,
            'output' => implode("\n", $output),
        ];
    }
}
