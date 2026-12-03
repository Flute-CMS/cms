<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Exception;

use Flute\Core\Debug\DebugFormat;

/**
 * Builds the view model for the exception page and renders the templates
 * from Resources/views. Markup lives in templates, styling in exception.css.
 */
final class FluteExceptionPage
{
    private FluteExceptionView $view;

    private FluteExceptionLang $lang;

    public function __construct(?FluteExceptionLang $lang = null)
    {
        $this->lang = $lang ?? new FluteExceptionLang();
        $this->view = new FluteExceptionView($this->lang);
    }

    /**
     * @param array<string, mixed> $ctx
     */
    public function render(array $ctx): string
    {
        $chain = $this->chain($ctx);
        $activeFrame = $this->activeFrameIndex($ctx);
        $assets = new FluteExceptionAssets();
        $report = new FluteExceptionReport($ctx);

        $status = (int) ( $ctx['status_code'] ?? 500 );
        $statusText = (string) ( $ctx['status_text'] ?? '' );
        $statusText = $statusText !== '' ? $statusText : $this->lang->get('hero.status');
        $shortClass = DebugFormat::shortClass((string) ( $ctx['class'] ?? '' ));
        $active = $this->activeFrameView($ctx, $activeFrame);

        return $this->view->render('page', [
            'ctx' => $ctx,
            'css' => $assets->css(),
            'js' => $assets->js([
                'chain' => $this->bootChain($ctx),
                'active' => ['chain' => 0, 'frame' => $activeFrame],
                'counts' => array_map(static fn(array $link): string => $link['count'], $chain),
                'reports' => ['ai' => $report->forAi(), 'markdown' => $report->markdown()],
                'i18n' => $this->lang->forScript(),
            ]),
            'head' => [
                'title' => $status . ' · ' . $shortClass,
                'hero' => $this->hero($ctx, $shortClass, $active, $chain)
                    + [
                        'status' => $status,
                        'statusText' => $statusText,
                    ],
                'chainPanels' => $chain,
                'activeFrame' => $active,
                'tabs' => ( new FluteExceptionTabs($this->view, $ctx) )->all(),
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $ctx
     * @param array<string, mixed> $active first application frame, shown as the origin
     * @param list<array<string, mixed>> $chain
     * @return array<string, mixed>
     */
    private function hero(array $ctx, string $shortClass, array $active, array $chain): array
    {
        $env = $this->arr($ctx['environment'] ?? null);
        $req = $this->arr($ctx['request'] ?? null);

        $file = (string) ( $ctx['file'] ?? '' );
        $line = (int) ( $ctx['line'] ?? 0 );
        $url = (string) ( $req['url'] ?? '' );
        $occurred = strtotime((string) ( $ctx['occurred_at'] ?? '' )) ?: time();
        $message = (string) ( $ctx['message'] ?? '' );

        $class = (string) ( $ctx['class'] ?? '' );
        $thrown = $this->view->location($file, $line);
        $lead = $this->arr($this->arr($ctx['chain'] ?? null)[0] ?? null);

        return [
            'class' => $class,
            'shortClass' => $shortClass,
            'namespace' => $class !== $shortClass ? substr($class, 0, -strlen($shortClass) - 1) : '',
            'message' => $message !== '' ? $message : $shortClass,
            'location' => $active['location'],
            'locationShort' => $active['locationShort'],
            'editorHref' => $active['editorHref'],
            'thrown' => $active['location'] !== $thrown ? $thrown : null,
            'thrownShort' => DebugFormat::shortPath($file, $line),
            'causes' => array_slice($chain, 1),
            'hint' => FluteExceptionHints::for($message, $this->lang),
            'query' => isset($lead['query']) ? (string) $lead['query'] : null,
            'views' => array_map(
                fn(string $path): array => [
                    'short' => DebugFormat::shortPath($path, 0),
                    'href' => $this->view->editorHref($path, 1),
                ],
                array_map('strval', $this->arr($lead['views'] ?? null)),
            ),
            'wrapped' => array_unique(array_map('strval', $this->arr($lead['wrapped_by'] ?? null))),
            'method' => strtoupper((string) ( $req['method'] ?? '' )),
            'url' => $url,
            'urlShort' => DebugFormat::shortUrl($url),
            'php' => (string) ( $env['php'] ?? PHP_VERSION ),
            'flute' => isset($env['flute_version']) ? (string) $env['flute_version'] : null,
            'env' => (string) ( $env['app_env'] ?? 'local' ),
            'occurredAbs' => DebugFormat::absoluteTime($occurred),
            'occurredRel' => $this->lang->relativeTime($occurred),
        ];
    }

    /**
     * @param array<string, mixed> $ctx
     * @return list<array<string, mixed>>
     */
    private function chain(array $ctx): array
    {
        $panels = [];

        foreach ($this->chainLinks($ctx) as $index => $link) {
            $frames = $this->frames($link, $index);
            $app = count(array_filter($frames, static fn(array $frame): bool => !$frame['vendor']));

            $panels[] = [
                'index' => $index,
                'short' => (string) ( $link['short'] ?? DebugFormat::shortClass((string) ( $link['class'] ?? '' )) ),
                'class' => (string) ( $link['class'] ?? '' ),
                'message' => (string) ( $link['message'] ?? '' ),
                'locationShort' => DebugFormat::shortPath(
                    (string) ( $link['file'] ?? '' ),
                    (int) ( $link['line'] ?? 0 ),
                ),
                'count' => $this->lang->get('trace.count', ['app' => $app, 'total' => count($frames)]),
                'items' => $frames,
            ];
        }

        return $panels;
    }

    /**
     * @param array<string, mixed> $link
     * @return list<array<string, mixed>>
     */
    private function frames(array $link, int $chainIndex): array
    {
        $frames = [];

        foreach ((array) ( $link['trace'] ?? [] ) as $frame) {
            if (!is_array($frame)) {
                continue;
            }

            [$file, $line] = $this->shownAt($frame);
            $call = (string) ( $frame['call'] ?? 'unknown' );

            $frames[] = [
                'index' => (int) ( $frame['index'] ?? 0 ),
                'chain' => $chainIndex,
                'call' => $call,
                'shortCall' => $this->shortCall($call),
                'vendor' => !empty($frame['vendor']),
                'icon' => $this->frameIcon($frame, $call),
                'location' => $this->view->location($file, $line),
                'locationShort' => DebugFormat::shortPath($file, $line),
            ];
        }

        return $frames;
    }

    /**
     * Shows the first application frame with a file first: that is the code the developer can fix.
     * @param array<string, mixed> $ctx
     */
    private function activeFrameIndex(array $ctx): int
    {
        $app = $this->firstAppFrame((array) ( $ctx['trace'] ?? [] ));
        if ($app !== null) {
            return $app;
        }

        $targetFile = (string) ( $ctx['file'] ?? '' );
        $targetLine = (int) ( $ctx['line'] ?? 0 );

        foreach ((array) ( $ctx['trace'] ?? [] ) as $frame) {
            if (!is_array($frame)) {
                continue;
            }

            if ((string) ( $frame['file'] ?? '' ) === $targetFile && (int) ( $frame['line'] ?? 0 ) === $targetLine) {
                return (int) ( $frame['index'] ?? 0 );
            }
        }

        return 0;
    }

    /**
     * @param array<array-key, mixed> $trace
     */
    private function firstAppFrame(array $trace): ?int
    {
        foreach ($trace as $frame) {
            if (
                is_array($frame)
                && empty($frame['vendor'])
                && ( $frame['file'] ?? '' ) !== ''
                && !empty($frame['code'])
            ) {
                return (int) ( $frame['index'] ?? 0 );
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $ctx
     * @return array<string, mixed>
     */
    private function activeFrameView(array $ctx, int $activeFrame): array
    {
        $frames = $this->arr($ctx['trace'] ?? null);
        $frame = $this->arr($frames[$activeFrame] ?? null);

        $code = $this->arr($frame['code'] ?? null);
        if ($code === []) {
            $code = $this->arr($ctx['throw_code'] ?? null);
        }

        [$file, $line] = $frame !== []
            ? $this->shownAt($frame)
            : [(string) ( $ctx['file'] ?? '' ), (int) ( $ctx['line'] ?? 0 )];
        $abs = (string) ( $frame['view_abs'] ?? $frame['abs'] ?? $ctx['file_abs'] ?? '' );

        return [
            'frame' => $activeFrame,
            'call' => $this->shortCall((string) ( $frame['call'] ?? '' )),
            'editorHref' => $this->view->editorHref($abs, max(1, $line)),
            'location' => $this->view->location($file, $line),
            'locationShort' => DebugFormat::shortPath($file, $line),
            'code' => $code,
        ];
    }

    /**
     * Payload the client script needs: frames with source and arguments.
     *
     * @param array<string, mixed> $ctx
     * @return list<array<string, mixed>>
     */
    private function bootChain(array $ctx): array
    {
        $chain = [];

        foreach ($this->chainLinks($ctx) as $link) {
            $frames = [];

            foreach ((array) ( $link['trace'] ?? [] ) as $frame) {
                if (!is_array($frame)) {
                    continue;
                }

                [$file, $line] = $this->shownAt($frame);

                $frames[] = [
                    'index' => (int) ( $frame['index'] ?? 0 ),
                    'call' => $this->shortCall((string) ( $frame['call'] ?? '' )),
                    'file' => $file,
                    'abs' => (string) ( $frame['view_abs'] ?? $frame['abs'] ?? '' ),
                    'line' => $line,
                    'loc' => DebugFormat::shortPath($file, $line),
                    'vendor' => !empty($frame['vendor']),
                    'args' => array_values($this->arr($frame['args'] ?? null)),
                    'code' => array_values($this->arr($frame['code'] ?? null)),
                ];
            }

            $chain[] = [
                'short' => (string) ( $link['short'] ?? '' ),
                'class' => (string) ( $link['class'] ?? '' ),
                'message' => (string) ( $link['message'] ?? '' ),
                'file' => (string) ( $link['file'] ?? '' ),
                'abs' => (string) ( $link['file_abs'] ?? '' ),
                'line' => (int) ( $link['line'] ?? 0 ),
                'code' => array_values($this->arr($link['throw_code'] ?? null)),
                'app' => $this->firstAppFrame((array) ( $link['trace'] ?? [] )),
                'frames' => $frames,
            ];
        }

        return $chain;
    }

    /**
     * @param array<string, mixed> $ctx
     * @return list<array<string, mixed>>
     */
    private function chainLinks(array $ctx): array
    {
        $chain = $this->arr($ctx['chain'] ?? null);
        if ($chain !== []) {
            return array_values($chain);
        }

        return [[
            'class' => (string) ( $ctx['class'] ?? '' ),
            'short' => DebugFormat::shortClass((string) ( $ctx['class'] ?? '' )),
            'message' => (string) ( $ctx['message'] ?? '' ),
            'file' => (string) ( $ctx['file'] ?? '' ),
            'file_abs' => (string) ( $ctx['file_abs'] ?? '' ),
            'line' => (int) ( $ctx['line'] ?? 0 ),
            'trace' => $this->arr($ctx['trace'] ?? null),
            'throw_code' => $this->arr($ctx['throw_code'] ?? null),
        ]];
    }

    /**
     * @param array<array-key, mixed> $frame
     */
    private function frameIcon(array $frame, string $call): string
    {
        return match (true) {
            str_starts_with($call, 'throw new') => 'alert',
            isset($frame['view']) => 'layout',
            !empty($frame['vendor']) => 'package',
            str_starts_with((string) ( $frame['file'] ?? '' ), 'app/Core/'),
            str_starts_with((string) ( $frame['file'] ?? '' ), 'app/Helpers/'),
                => 'flute',
            str_contains($call, '{closure') => 'lambda',
            default => 'function',
        };
    }

    /**
     * A compiled view is shown as its Blade source; its line numbers do not carry over, so none is shown.
     *
     * @param array<array-key, mixed> $frame
     * @return array{string, int}
     */
    private function shownAt(array $frame): array
    {
        if (isset($frame['view'])) {
            return [(string) $frame['view'], 0];
        }

        return [(string) ( $frame['file'] ?? '' ), (int) ( $frame['line'] ?? 0 )];
    }

    private function shortCall(string $call): string
    {
        if (preg_match('/^(.+?)(::|->)(.+)$/', $call, $m) === 1) {
            return DebugFormat::shortClass($m[1]) . $m[2] . $m[3];
        }

        return DebugFormat::shortClass($call);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function arr(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
