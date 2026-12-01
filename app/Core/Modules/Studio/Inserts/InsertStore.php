<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Inserts;

use Flute\Core\Exceptions\ElevationRequiredException;
use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Document\DraftOps;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Document\StaleRevisionException;
use Flute\Core\Modules\Sections\Sections\Catalog\HtmlSection;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Content\BlockCatalog;
use Flute\Core\Modules\Studio\Site\SiteLayers;

/**
 * The `inserts` layer: a list of `{id, scope, anchor, position, content, enabled}`.
 * Every mutation goes through write(), which checks `sections.edit` and the HTML-code right: there is no path around it.
 */
final class InsertStore
{
    public const LAYER = 'inserts';

    public const PERMISSION = 'sections.edit';

    public const POSITIONS = ['before', 'after', 'prepend', 'append'];

    public const MAX = 100;

    /** @var \Closure(string): bool */
    private readonly \Closure $can;

    /** @param (\Closure(string): bool)|null $can permission check; defaults to the current user */
    public function __construct(
        private readonly SiteLayers $layers,
        private readonly SectionRegistry $registry,
        private readonly DocumentNormalizer $normalizer,
        ?\Closure $can = null,
    ) {
        $this->can = $can ?? static fn(string $permission): bool => user()->can($permission);
    }

    /** @return list<array{id: string, scope: string, anchor: array, position: string, content: list<array>, enabled: bool}> */
    public function draft(): array
    {
        return self::clean($this->layers->get(self::LAYER)['draft']);
    }

    public function revision(): int
    {
        return $this->layers->get(self::LAYER)['revision'];
    }

    /** @return array{id: string, scope: string, anchor: array, position: string, content: list<array>, enabled: bool} */
    public function find(string $id): array
    {
        foreach ($this->draft() as $insert) {
            if ($insert['id'] === $id) {
                return $insert;
            }
        }

        throw new \InvalidArgumentException('missing');
    }

    /**
     * @return array{revision: int, id: string}
     * @throws \InvalidArgumentException|SectionDocumentException|StaleRevisionException
     */
    public function add(
        array $anchor,
        string $position,
        string $scope,
        string $path,
        string $type,
        int $revision,
    ): array {
        $class = $this->registry->get($type);

        if ($class === null || !BlockCatalog::offered($class)) {
            throw SectionDocumentException::of(['type' => 'unknown']);
        }

        $items = $this->draft();

        if (count($items) >= self::MAX) {
            throw SectionDocumentException::of(['inserts' => 'too_many']);
        }

        $fp = ElementFingerprint::fromArray($anchor);
        $id = 'i' . bin2hex(random_bytes(5));
        $content = DraftOps::addSection(['sections' => []], $type, $class::defaultSettings(), $class::schemaVersion());
        $items[] = [
            'id' => $id,
            'scope' => self::scope($scope, $path),
            'anchor' => $fp->toArray(),
            'position' => self::position($position, $fp->tag),
            'content' => $content['sections'],
            'enabled' => true,
        ];

        return ['revision' => $this->write($items, $revision), 'id' => $id];
    }

    /** Settings of one node inside an insert. */
    public function settings(string $id, string $node, array $settings, int $revision): int
    {
        return $this->change($id, $revision, static function (array $insert) use ($node, $settings): array {
            $doc = DraftOps::applySettings(['sections' => $insert['content']], $node, $settings);
            $insert['content'] = $doc['sections'];

            return $insert;
        });
    }

    /** New position and, when given, a new anchor. */
    public function move(string $id, string $position, ?array $anchor, int $revision): int
    {
        return $this->change($id, $revision, static function (array $insert) use ($position, $anchor): array {
            $fp = ElementFingerprint::fromArray(
                $anchor ?? ( is_array($insert['anchor'] ?? null) ? $insert['anchor'] : [] ),
            );
            $insert['anchor'] = $fp->toArray();
            $insert['position'] = self::position($position, $fp->tag);

            return $insert;
        });
    }

    public function reanchor(string $id, array $anchor, int $revision): int
    {
        return $this->move($id, $this->find($id)['position'], $anchor, $revision);
    }

    public function scopeTo(string $id, string $scope, string $path, int $revision): int
    {
        return $this->change($id, $revision, static function (array $insert) use ($scope, $path): array {
            $insert['scope'] = self::scope($scope, $path);

            return $insert;
        });
    }

    public function toggle(string $id, int $revision): int
    {
        return $this->change($id, $revision, static function (array $insert): array {
            $insert['enabled'] = !$insert['enabled'];

            return $insert;
        });
    }

    public function remove(string $id, int $revision): int
    {
        $this->find($id);

        return $this->write(
            array_values(array_filter($this->draft(), static fn(array $insert): bool => $insert['id'] !== $id)),
            $revision,
        );
    }

    /** Undo: a whole earlier list, through the same rights and normalizer as any edit. */
    public function restore(array|string $layer, int $revision): int
    {
        return $this->write(self::clean($layer), $revision);
    }

    /**
     * Enabled inserts of a snapshot layer that apply to this request.
     *
     * @param list<string> $views Blade views rendered for this response
     * @return list<array{id: string, scope: string, anchor: array, position: string, content: list<array>, enabled: bool}>
     */
    public static function applicable(array|string $layer, string $path, array $views): array
    {
        $page = 'page:' . self::path($path);
        $out = [];

        foreach (self::clean($layer) as $insert) {
            $scope = $insert['scope'];

            if (
                $insert['enabled']
                && (
                    $scope === 'global'
                    || $scope === $page
                    || str_starts_with($scope, 'view:') && in_array(substr($scope, 5), $views, true)
                )
            ) {
                $out[] = $insert;
            }
        }

        return $out;
    }

    public static function path(string $path): string
    {
        return '/' . trim($path, '/');
    }

    /**
     * Anything that does not look like an insert is dropped, so a hand-edited
     * row can never break a public page.
     *
     * @return list<array{id: string, scope: string, anchor: array, position: string, content: list<array>, enabled: bool}>
     */
    public static function clean(array|string $layer): array
    {
        $out = [];

        // @mago-expect analysis:mixed-assignment — stored layer is untyped JSON
        foreach (is_array($layer) ? $layer : [] as $insert) {
            if (
                !is_string($insert['id'] ?? null)
                || !is_string($insert['scope'] ?? null)
                || !is_string($insert['position'] ?? null)
                || !in_array($insert['position'], self::POSITIONS, true)
                || !is_array($insert['anchor'] ?? null)
                || !is_array($insert['content'] ?? null)
            ) {
                continue;
            }

            $id = $insert['id'];
            $scope = $insert['scope'];
            $position = $insert['position'];
            $anchor = $insert['anchor'];
            $content = $insert['content'];

            try {
                $anchor = ElementFingerprint::fromArray($anchor)->toArray();
            } catch (\InvalidArgumentException) {
                continue;
            }

            $nodes = [];

            // @mago-expect analysis:mixed-assignment — stored layer is untyped JSON
            foreach ($content as $node) {
                if (is_array($node)) {
                    $nodes[] = $node;
                }
            }

            $out[] = [
                'id' => $id,
                'scope' => $scope,
                'anchor' => $anchor,
                'position' => $position,
                'content' => $nodes,
                'enabled' => ( $insert['enabled'] ?? true ) !== false,
            ];
        }

        return $out;
    }

    /** @param callable(array): array $mutation */
    private function change(string $id, int $revision, callable $mutation): int
    {
        $items = $this->draft();
        $found = false;

        foreach ($items as $i => $insert) {
            if ($insert['id'] === $id) {
                $items[$i] = $mutation($insert);
                $found = true;
            }
        }

        if (!$found) {
            throw new \InvalidArgumentException('missing');
        }

        return $this->write($items, $revision);
    }

    /**
     * The one write path: rights first, then every insert's content normalized
     * the way a zone document is, then the HTML guard on what is about to be stored.
     *
     * @param list<array> $items
     * @throws SectionDocumentException|StaleRevisionException
     */
    private function write(array $items, int $revision): int
    {
        if (!( $this->can )(self::PERMISSION)) {
            throw SectionDocumentException::of(['permission' => 'forbidden']);
        }

        foreach ($items as $i => $insert) {
            $items[$i]['content'] = $this->normalizer->normalizeZone([
                'version' => DocumentNormalizer::VERSION,
                'sections' => $insert['content'],
            ])['sections'];
        }

        $items = self::clean($items);
        self::guard($this->draft(), $items, ( $this->can )(HtmlSection::PERMISSION));

        return $this->layers->write(self::LAYER, $items, $revision);
    }

    /**
     * HTML code new to the layer, or existing code shown on more pages than before (a wider scope,
     * a disabled insert switched on), takes the same right as writing that code.
     *
     * @param list<array{scope: string, content: list<array>, enabled: bool}> $before
     * @param list<array{scope: string, content: list<array>, enabled: bool}> $after
     * @throws SectionDocumentException|ElevationRequiredException
     */
    public static function guard(array $before, array $after, bool $mayWrite): void
    {
        HtmlSection::guard(self::nodes($before), self::nodes($after), $mayWrite);

        $was = self::reach($before);

        foreach (self::reach($after) as $block => $scopes) {
            $old = $was[$block] ?? [];

            foreach ($scopes as $scope) {
                // Moving between single pages stays allowed: one page is never wider than where it already showed.
                if (!in_array($scope, $old, true) && !( $old !== [] && str_starts_with($scope, 'page:') )) {
                    HtmlSection::demand($mayWrite);

                    return;
                }
            }
        }
    }

    /**
     * @param list<array{scope: string, content: list<array>, enabled: bool}> $items
     * @return array<string, list<string>> HTML block => scopes of the enabled inserts showing it
     */
    private static function reach(array $items): array
    {
        $out = [];

        foreach ($items as $insert) {
            if (!$insert['enabled']) {
                continue;
            }

            foreach (HtmlSection::blocks($insert['content']) as $block) {
                $out[$block][] = $insert['scope'];
            }
        }

        return $out;
    }

    /**
     * @param list<array> $items
     * @return list<mixed>
     */
    public static function nodes(array $items): array
    {
        $out = [];

        foreach ($items as $insert) {
            // @mago-expect analysis:mixed-assignment — node shape is checked by the normalizer
            foreach (is_array($insert['content'] ?? null) ? $insert['content'] : [] as $node) {
                $out[] = $node;
            }
        }

        return $out;
    }

    private static function scope(string $scope, string $path): string
    {
        $scope = trim($scope);

        if ($scope === '') {
            return 'page:' . self::path($path);
        }

        if (
            $scope === 'global'
            || preg_match('#^page:/[^\s?\#]{0,190}$#', $scope) === 1
            || preg_match('#^view:[A-Za-z0-9_:.\-/]{1,190}$#', $scope) === 1
        ) {
            return str_starts_with($scope, 'page:') ? 'page:' . self::path(substr($scope, 5)) : $scope;
        }

        throw new \InvalidArgumentException('scope');
    }

    /** Void elements hold nothing; `body` has no outside. */
    private static function position(string $position, string $tag): string
    {
        $inside = $position === 'prepend' || $position === 'append';

        if (
            !in_array($position, self::POSITIONS, true)
            || $inside && HtmlTagScanner::isVoid($tag)
            || !$inside && $tag === 'body'
        ) {
            throw new \InvalidArgumentException('position');
        }

        return $position;
    }
}
