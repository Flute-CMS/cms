<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Profiler\Collector;

use Flute\Core\Debug\FluteDebugErrors;
use Flute\Core\Debug\Profiler\Contracts\AbstractDataCollector;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exception panel: PHP errors and exceptions captured this request, with location and stack trace.
 */
final class ExceptionCollector extends AbstractDataCollector
{
    public function collect(Request $request, Response $response): void
    {
        $errors = class_exists(FluteDebugErrors::class) ? FluteDebugErrors::all() : [];

        $rows = [];
        $fatal = 0;
        foreach ($errors as $e) {
            $isFatal = !empty($e['fatal']) || $this->looksFatal((string) ( $e['type'] ?? '' ));
            $fatal += $isFatal ? 1 : 0;
            $rows[] = [
                'type' => (string) ( $e['type'] ?? 'error' ),
                'message' => (string) ( $e['message'] ?? '' ),
                'file' => (string) ( $e['file'] ?? '' ),
                'line' => (int) ( $e['line'] ?? 0 ),
                'trace' => array_map('strval', (array) ( $e['trace'] ?? [] )),
                'fatal' => $isFatal,
            ];
        }

        $this->setData([
            'count' => count($rows),
            'fatal' => $fatal,
            'exceptions' => $rows,
        ]);
    }

    public function getName(): string
    {
        return 'exception';
    }

    public function getToolbarSegment(): ?string
    {
        // Hidden in the toolbar when nothing was captured.
        return $this->getInt('count') > 0 ? (string) $this->getInt('count') : null;
    }

    public function getStatus(): string
    {
        if ($this->getInt('fatal') > 0) {
            return 'error';
        }

        return $this->getInt('count') > 0 ? 'warning' : 'normal';
    }

    public function getIcon(): string
    {
        return (
            '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"'
            . ' stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">'
            . '<path stroke="none" d="M0 0h24v24H0z" fill="none"></path>'
            . '<path d="M5 11a7 7 0 0 1 14 0v7a1.78 1.78 0 0 1 -3.1 1.4a1.65 1.65 0 0 0 -2.6 0a1.65 1.65 0 0 1 -2.6 0a1.65 1.65 0 0 0 -2.6 0a1.78 1.78 0 0 1 -3.1 -1.4v-7"></path>'
            . '<line x1="10" y1="10" x2="10.01" y2="10"></line><line x1="14" y1="10" x2="14.01" y2="10"></line>'
            . '<path d="M10 14a3.5 3.5 0 0 0 4 0"></path></svg>'
        );
    }

    private function looksFatal(string $type): bool
    {
        $t = strtolower($type);

        return str_contains($t, 'fatal') || str_contains($t, 'uncaught') || str_contains($t, 'exception');
    }
}
