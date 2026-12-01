<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Profiler\Collector;

use Flute\Core\Debug\Profiler\Contracts\AbstractDataCollector;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\VarDumper\Cloner\VarCloner;
use Symfony\Component\VarDumper\Dumper\CliDumper;
use Symfony\Component\VarDumper\VarDumper;

/**
 * Dump panel: captures values passed to dump() and dd() during the request, instead of printing them into the response.
 * Captures only dumps made after register(), which the bootstrap must call once before controllers run.
 */
final class DumpCollector extends AbstractDataCollector
{
    /** Hard cap on retained dumps so a runaway loop can't exhaust memory. */
    private const MAX_DUMPS = 250;

    /** @var array<int,array{name:?string,file:string,line:int,dump:string}> */
    private static array $captured = [];

    private static bool $installed = false;

    /**
     * Installs the VarDumper capture handler; idempotent and dev-only.
     */
    public static function register(): void
    {
        if (self::$installed) {
            return;
        }
        // Never capture for prod users — mirror the profiler's debug gate.
        if (function_exists('is_debug') && !is_debug()) {
            return;
        }

        try {
            VarDumper::setHandler([self::class, 'handle']);
            self::$installed = true;
        } catch (\Throwable) {
            // @mago-expect lint:no-empty-catch-clause — a profiler collector must never throw into the kernel.
        }
    }

    /**
     * VarDumper handler: silently records the dumped value + its call site.
     */
    public static function handle(mixed $var, ?string $label = null): void
    {
        if (count(self::$captured) >= self::MAX_DUMPS) {
            return;
        }

        [$file, $line] = self::caller();
        self::$captured[] = [
            'name' => $label,
            'file' => $file,
            'line' => $line,
            'dump' => self::renderDump($var),
        ];
    }

    public function collect(Request $request, Response $response): void
    {
        $dumps = [];
        foreach (self::$captured as $e) {
            $dumps[] = [
                'name' => $e['name'],
                'file' => $e['file'],
                'line' => $e['line'],
                'source' => $this->shorten($e['file']) . ( $e['line'] > 0 ? ':' . $e['line'] : '' ),
                'dump' => $e['dump'],
            ];
        }

        $this->setData([
            'installed' => self::$installed,
            'count' => count($dumps),
            'dumps' => $dumps,
        ]);
    }

    public function getName(): string
    {
        return 'dump';
    }

    public function getToolbarSegment(): ?string
    {
        // Hidden in the toolbar when nothing was dumped.
        return $this->getInt('count') > 0 ? (string) $this->getInt('count') : null;
    }

    public function getStatus(): string
    {
        // Yellow when dumps are present — a nudge to remove leftover debug output.
        return $this->getInt('count') > 0 ? 'warning' : 'normal';
    }

    public function getIcon(): string
    {
        return (
            '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"'
            . ' stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">'
            . '<path stroke="none" d="M0 0h24v24H0z" fill="none"></path>'
            . '<path d="M8 9l3 3l-3 3"></path><path d="M13 15l3 0"></path>'
            . '<path d="M3 5m0 2a2 2 0 0 1 2 -2h14a2 2 0 0 1 2 2v10a2 2 0 0 1 -2 2h-14a2 2 0 0 1 -2 -2z"></path></svg>'
        );
    }

    /** Render a value to a plain-text dump string (no ANSI colours). */
    private static function renderDump(mixed $var): string
    {
        try {
            $cloner = new VarCloner();
            $dumper = new CliDumper();
            $dumper->setColors(false);

            return (string) $dumper->dump($cloner->cloneVar($var), true);
        } catch (\Throwable $e) {
            return '(uncapturable: ' . $e->getMessage() . ')';
        }
    }

    /**
     * The first backtrace frame outside var-dumper and this collector: the user call site.
     *
     * @return array{0:string,1:int}
     */
    private static function caller(): array
    {
        $vendor = \DIRECTORY_SEPARATOR . 'var-dumper' . \DIRECTORY_SEPARATOR;
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 25) as $frame) {
            $file = (string) ( $frame['file'] ?? '' );
            if ($file === '' || $file === __FILE__ || str_contains($file, $vendor)) {
                continue;
            }

            return [$file, (int) ( $frame['line'] ?? 0 )];
        }

        return ['', 0];
    }

    /** Strip the project root so paths read like app/Foo/Bar.php. */
    private function shorten(string $file): string
    {
        if ($file === '') {
            return '';
        }

        $root = match (true) {
            function_exists('base_path') => (string) base_path(),
            defined('BASE_PATH') => (string) constant('BASE_PATH'),
            default => '',
        };

        if ($root !== '' && str_starts_with($file, $root)) {
            return ltrim(substr($file, strlen($root)), '/\\');
        }

        return $file;
    }
}
