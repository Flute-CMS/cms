<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Inserts;

use Flute\Core\Events\ResponseEvent;
use Flute\Core\Modules\Sections\Renderer\SectionRenderer;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Studio\Http\StudioInjector;
use Flute\Core\Modules\Studio\Site\DraftSite;
use Flute\Core\Modules\Studio\Site\SiteView;
use Symfony\Component\HttpFoundation\Response;

/**
 * Splices inserts into the finished response, after StudioInjector and before the ETag listener.
 * Baked into the page-cache entry, which a publish drops, so no stale insert outlives it.
 *
 * Inside the Studio canvas each insert is wrapped in `[data-fs-insert]` for the
 * editor and the ids of lost inserts ride along as JSON; visitors get clean
 * markup.
 */
final class InsertInjector
{
    public const PRIORITY = 5;

    public const MARKER = 'data-fs-insert';

    public const LOST = 'data-studio-inserts-lost';

    private const CACHE_TTL = 3600;

    /** On one offset the outer element wraps the inner: its prepend comes first, its append last. */
    private const RANK = ['prepend' => 0, 'before' => 1, 'after' => 2, 'append' => 3];

    private int $scans = 0;

    public function __construct(
        private readonly SiteView $view,
        private readonly SectionRenderer $renderer,
        private readonly ViewTrail $trail,
    ) {
    }

    /** @mago-ignore analysis:mixed-method-access */
    public static function onResponse(ResponseEvent $event): void
    {
        try {
            if (is_cli() || !is_installed()) {
                return;
            }

            $request = request();
            app(self::class)->apply(
                $event->getResponse(),
                $request->getPathInfo() ?: '/',
                StudioInjector::modeOf(StudioInjector::requested()),
            );
        } catch (\Throwable $e) {
            logs()->warning('Studio inserts skipped: ' . $e->getMessage());
        }
    }

    /** @mago-ignore analysis:non-existent-method,mixed-assignment */
    public static function skips(Response $response, string $path): bool
    {
        $type = (string) $response->headers->get('Content-Type', 'text/html');
        $content = $response->getContent();

        return (
            $response->getStatusCode() !== 200
            || $type !== ''
            && !str_contains($type, 'text/html')
            || StudioInjector::skipped($path)
            || !is_string($content)
            || stripos($content, '</html>') === false
        );
    }

    /** @mago-ignore analysis:non-existent-method */
    public function apply(Response $response, string $path, string $mode): void
    {
        if (self::skips($response, $path)) {
            return;
        }

        $site = $this->view->current();
        $draft = $site instanceof DraftSite;

        if ($draft && $mode === StudioInjector::SHELL) {
            return;
        }

        $canvas = $draft && $mode === StudioInjector::CANVAS;
        $inserts = InsertStore::applicable($site->layer(InsertStore::LAYER), $path, $this->trail->names());

        if ($inserts === [] && !$canvas) {
            return;
        }

        $context = new SectionContext($canvas ? SectionContext::MODE_PREVIEW : SectionContext::MODE_PUBLIC);
        [$html, $lost] = $this->inject(
            (string) $response->getContent(),
            $inserts,
            $canvas,
            fn(array $insert): string => $this->renderer->render(['sections' => $insert['content']], $context),
            $site->revision() . '|' . InsertStore::path($path),
        );

        if ($canvas) {
            $html = self::beforeBody(
                $html,
                '<script type="application/json" '
                . self::LOST
                . '>'
                . (string) json_encode($lost, JSON_HEX_TAG | JSON_HEX_AMP)
                . '</script>',
            );
        }

        $response->setContent($html);
    }

    /**
     * @param list<array{id: string, scope: string, anchor: array, position: string, content: list<array>, enabled: bool}> $inserts
     * @param \Closure(array): string $render
     * @param string $cacheKey non-empty = reuse matches for the same revision, path and page structure
     * @return array{0: string, 1: list<string>} spliced html, ids of lost inserts
     */
    public function inject(string $html, array $inserts, bool $canvas, \Closure $render, string $cacheKey = ''): array
    {
        if ($inserts === []) {
            return [$html, []];
        }

        $this->scans++;
        $els = HtmlTagScanner::scan($html);
        $matcher = new AnchorMatcher($html, $els);
        $fps = [];

        foreach ($inserts as $insert) {
            $fps[$insert['id']] = ElementFingerprint::fromArray($insert['anchor']);
        }

        $found = $this->found($matcher, $els, $fps, $cacheKey);
        $pieces = [];
        $lost = [];

        foreach ($inserts as $seq => $insert) {
            $at = $found[$insert['id']] ?? null;

            if ($at === null) {
                $lost[] = $insert['id'];

                continue;
            }

            $body = $render($insert);

            if ($canvas) {
                $body =
                    '<div '
                    . self::MARKER
                    . '="'
                    . htmlspecialchars($insert['id'], ENT_QUOTES)
                    . '" '
                    . self::MARKER
                    . '-position="'
                    . $insert['position']
                    . '">'
                    . $body
                    . '</div>';
            }

            if ($body !== '') {
                $pieces[] = [
                    self::offset($els[$at], $insert['position']),
                    self::RANK[$insert['position']] ?? 2,
                    $seq,
                    $body,
                ];
            }
        }

        usort($pieces, static fn(array $a, array $b): int => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);
        $out = '';
        $cursor = 0;

        foreach ($pieces as [$offset, , , $body]) {
            $out .= substr($html, $cursor, $offset - $cursor) . $body;
            $cursor = $offset;
        }

        return [$out . substr($html, $cursor), $lost];
    }

    public function scans(): int
    {
        return $this->scans;
    }

    /**
     * @param list<array{tag: string, openStart: int, openEnd: int, closeStart: int, closeEnd: int, parent: int, depth: int}> $els
     * @param array<string, ElementFingerprint> $fps
     * @return array<string, ?int>
     * @mago-ignore analysis:mixed-assignment,mixed-method-access
     */
    private function found(AnchorMatcher $matcher, array $els, array $fps, string $cacheKey): array
    {
        $key = $cacheKey === ''
            ? ''
            : 'studio.inserts.match.'
            . md5(
                $cacheKey . '|' . implode(',', array_column($els, 'tag')) . '|'
                    . serialize(array_map(static fn(ElementFingerprint $fp): array => $fp->toArray(), $fps)),
            );
        $cached = $key === '' ? null : cache()->get($key);

        if (is_array($cached) && $this->stillValid($matcher, $els, $fps, $cached)) {
            /** @var array<string, ?int> $cached */
            return $cached;
        }

        $found = [];

        foreach ($fps as $id => $fp) {
            $found[$id] = $matcher->match($fp);
        }

        if ($key !== '') {
            cache()->set($key, $found, self::CACHE_TTL);
        }

        return $found;
    }

    /**
     * @param list<array{tag: string, openStart: int, openEnd: int, closeStart: int, closeEnd: int, parent: int, depth: int}> $els
     * @param array<string, ElementFingerprint> $fps
     */
    private function stillValid(AnchorMatcher $matcher, array $els, array $fps, array $cached): bool
    {
        foreach ($fps as $id => $fp) {
            if (!array_key_exists($id, $cached)) {
                return false;
            }

            $at = $cached[$id]; // @mago-expect analysis:mixed-assignment — cache payload is untyped

            if ($at === null) {
                continue;
            }

            if (
                !is_int($at)
                || ( $els[$at]['tag'] ?? '' ) !== $fp->tag
                || $matcher->score($fp, $at) < AnchorMatcher::THRESHOLD
            ) {
                return false;
            }
        }

        return true;
    }

    /** @param array{tag: string, openStart: int, openEnd: int, closeStart: int, closeEnd: int, parent: int, depth: int} $el */
    private static function offset(array $el, string $position): int
    {
        $void = $el['openEnd'] === $el['closeEnd'];

        return match ($position) {
            'before' => $el['openStart'],
            'prepend' => $void ? $el['closeEnd'] : $el['openEnd'],
            'append' => $void ? $el['closeEnd'] : $el['closeStart'],
            default => $el['closeEnd'],
        };
    }

    private static function beforeBody(string $html, string $tail): string
    {
        $at = strripos($html, '</body>');

        return $at === false ? $html . $tail : substr($html, 0, $at) . $tail . substr($html, $at);
    }
}
