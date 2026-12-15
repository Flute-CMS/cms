<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\ModulesManager;

use Flute\Core\ModulesManager\Exceptions\ModuleDependencyException;
use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\Core\ModulesManager\Fixtures\TopoSortLog;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use ReflectionClass;
use ReflectionMethod;

/**
 * Module deps arrive as stdClass from json_decode: the sorter must still read them, or load order goes arbitrary.
 */
final class ModuleManagerTopoSortTest extends FluteTestCase
{
    public function test_dependencies_from_module_json_drive_the_load_order(): void
    {
        $sorted = $this->sort([
            $this->module('A', ['B' => '*']),
            $this->module('B', []),
            $this->module('C', ['A' => '*']),
        ]);

        self::assertSame(['B', 'A', 'C'], array_map(static fn(ModuleInformation $m) => $m->key, $sorted));
    }

    public function test_a_bulk_switch_off_takes_dependents_first_whatever_the_selection_order(): void
    {
        $manager = ( new ReflectionClass(ModuleManager::class) )->newInstanceWithoutConstructor();
        $example = $this->module('Example', []);
        $addon = $this->module('ExampleAddon', ['Example' => '*']);

        foreach ([[$example, $addon], [$addon, $example]] as $selected) {
            $order = array_reverse($manager->topologicallySortModules($selected));

            self::assertSame(
                ['ExampleAddon', 'Example'],
                array_map(static fn(ModuleInformation $m) => $m->key, $order),
            );
        }
    }

    public function test_a_suggested_module_boots_first_when_present_and_is_not_missed_when_absent(): void
    {
        $sorted = $this->sort([
            $this->module('A', [], ['B' => '>=1.0.0', 'Absent' => '*']),
            $this->module('C', [], ['A']),
            $this->module('B', []),
        ]);

        self::assertSame(['B', 'A', 'C'], array_map(static fn(ModuleInformation $m) => $m->key, $sorted));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_a_two_module_cycle_fails_the_boot_in_debug_with_its_chain(): void
    {
        $this->reportCycles(debug: true);

        $this->expectException(ModuleDependencyException::class);
        $this->expectExceptionMessage('Module dependency cycle detected: A -> B -> A');

        $this->sort([$this->module('A', ['B' => '*']), $this->module('B', ['A' => '*']), $this->module('C', [])]);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_a_loop_through_a_suggestion_boots_without_a_report_even_in_debug(): void
    {
        $logged = $this->reportCycles(debug: true);

        $sorted = $this->sort([
            $this->module('A', [], ['B']),
            $this->module('B', ['C' => '*']),
            $this->module('C', [], ['A']),
        ]);

        self::assertSame(['C', 'B', 'A'], array_map(static fn(ModuleInformation $m) => $m->key, $sorted));
        self::assertSame([], $logged->lines);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_a_module_requiring_itself_fails_the_boot_in_debug(): void
    {
        $this->reportCycles(debug: true);

        $this->expectException(ModuleDependencyException::class);
        $this->expectExceptionMessage('Module dependency cycle detected: A -> A');

        $this->sort([$this->module('A', ['A' => '*']), $this->module('B', [])]);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_a_cycle_in_production_is_logged_and_every_module_still_boots_once(): void
    {
        $logged = $this->reportCycles(debug: false);

        $sorted = $this->sort([
            $this->module('A', ['B' => '*']),
            $this->module('B', ['A' => '*']),
            $this->module('C', []),
        ]);

        self::assertSame(['B', 'A', 'C'], array_map(static fn(ModuleInformation $m) => $m->key, $sorted));
        self::assertSame(['error: Module dependency cycle detected: A -> B -> A'], $logged->lines);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_an_acyclic_graph_reports_nothing_even_in_debug(): void
    {
        $logged = $this->reportCycles(debug: true);

        $sorted = $this->sort([
            $this->module('D', ['B' => '*', 'C' => '*']),
            $this->module('B', ['A' => '*']),
            $this->module('C', ['A' => '*']),
            $this->module('A', []),
        ]);

        self::assertSame(['A', 'B', 'C', 'D'], array_map(static fn(ModuleInformation $m) => $m->key, $sorted));
        self::assertSame([], $logged->lines);
    }

    private function reportCycles(bool $debug): TopoSortLog
    {
        $GLOBALS['topoSortDebug'] = $debug;
        $GLOBALS['topoSortLogger'] = new TopoSortLog();
        require_once __DIR__ . '/Fixtures/cycle_report_helpers.php';

        return $GLOBALS['topoSortLogger'];
    }

    /**
     * @param array<string, string> $moduleDependencies
     * @param array<string, string>|list<string> $suggests
     */
    private function module(string $key, array $moduleDependencies, array $suggests = []): ModuleInformation
    {
        // Real JSON decode path on purpose: that is where the stdClass shape comes from.
        return new ModuleInformation(json_encode([
            'name' => $key,
            'version' => '1.0.0',
            'dependencies' => [
                'modules' => $moduleDependencies === [] ? new \stdClass() : $moduleDependencies,
                'suggests' => $suggests,
            ],
        ], JSON_THROW_ON_ERROR), $key);
    }

    /**
     * @param list<ModuleInformation> $modules
     *
     * @return list<ModuleInformation>
     */
    private function sort(array $modules): array
    {
        $manager = ( new ReflectionClass(ModuleManager::class) )->newInstanceWithoutConstructor();
        $method = new ReflectionMethod($manager, 'topologicallySortModules');
        $method->setAccessible(true);

        return $method->invoke($manager, $modules);
    }
}
