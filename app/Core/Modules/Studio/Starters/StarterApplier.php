<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Starters;

use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Database\Entities\SiteVersion;
use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Document\DocumentTranslations;
use Flute\Core\Modules\Sections\Sections\Catalog\HtmlSection;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Studio\Components\ComponentStore;
use Flute\Core\Modules\Studio\Content\FreshDraft;
use Flute\Core\Modules\Studio\Fonts\FontRegistry;
use Flute\Core\Modules\Studio\Frame\FrameEditor;
use Flute\Core\Modules\Studio\Frame\FrameLayer;
use Flute\Core\Modules\Studio\Frame\FrameSchema;
use Flute\Core\Modules\Studio\Presets\PresetRegistry;
use Flute\Core\Modules\Studio\Revisions\SiteVersions;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Site\SitePublisher;
use Flute\Core\Modules\Studio\Skin\SkinSchema;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Lays a starter over the draft: its theme and pages. An existing page at the same address gets its draft replaced (module blocks and custom CSS kept),
 * a missing one is created unpublished. Publishing, when asked, takes live exactly what was written. A checkpoint of the draft is taken first.
 */
final class StarterApplier
{
    public const NO_CHECKPOINT = 'checkpoint';

    public function __construct(
        private readonly StarterCatalog $catalog,
        private readonly StarterSite $site,
        private readonly SectionRegistry $registry,
        private readonly DocumentNormalizer $normalizer,
        private readonly SectionPageService $pages,
        private readonly SiteLayers $layers,
        private readonly PresetRegistry $presets,
        private readonly FontRegistry $fonts,
        private readonly ?SiteVersions $versions = null,
        private readonly ?SitePublisher $publisher = null,
        private readonly ?ComponentStore $components = null,
    ) {
    }

    /**
     * What applying would do, row by row, for the confirmation step.
     *
     * @return list<array{role: string, title: string, missing: list<string>, slug: string, page: ?int, name: string}>|null null = no such starter
     *
     * @mago-ignore analysis:invalid-return-statement — untyped JSON / container data, narrowed where read
     */
    public function plan(string $key): ?array
    {
        $starter = $this->catalog->get($key);

        if ($starter === null) {
            return null;
        }

        FreshDraft::forget();
        $env = $this->site->environment();
        $pages = StarterBuilder::included($starter, $env);
        $targets = $this->site->targets($pages);
        $rows = [];

        foreach ($pages as $page) {
            $role = (string) $page['role'];
            $target = $targets[$role] ?? null;

            if ($target !== null) {
                $rows[] =
                    [
                        'role' => $role,
                        'title' => StarterCatalog::pick($page['title'] ?? '', (string) $env['base']),
                        'missing' => StarterBuilder::missing($page, $env),
                    ] + $target;
            }
        }

        return $rows;
    }

    /**
     * A failed write takes back what this apply wrote: layers go to the checkpoint, pages to their previous draft, created
     * pages are deleted. Anything another editor saved on top since is left as it is, and the apply is reported partial.
     *
     * @param list<string> $roles pages to write (the rest of the starter is skipped)
     * @param bool $publish take the written pages and theme live (version id in `published`, 0 = nothing went live;
     *     `held` names what would have taken someone else's edits along, see publish())
     * @param bool $canComponents whether the caller may write the components layer
     * @return array{checkpoint: int, theme: bool, pages: list<array{role: string, page: int, created: bool}>, published: int, held: list<string>}|null
     * @throws AccessDeniedHttpException when the starter needs components the caller may not write
     * @throws StarterPartialException when a failed apply could not take everything back
     */
    public function apply(
        string $key,
        array $roles,
        bool $theme,
        bool $publish = false,
        bool $canComponents = true,
    ): ?array {
        $starter = $this->catalog->get($key);

        if ($starter === null) {
            return null;
        }

        FreshDraft::forget();
        $env = $this->site->environment();
        $targets = array_intersect_key(
            $this->site->targets(StarterBuilder::included($starter, $env)),
            array_flip($roles),
        );
        $env = $this->pageEnv($starter, $env, $targets);

        $definitions = $this->definitions($starter, $env);

        // Its pages would show empty blocks without them: refused before anything is written.
        if ($definitions !== [] && !$canComponents) {
            throw new AccessDeniedHttpException('components');
        }

        $label = StarterCatalog::pick($starter['label'] ?? $key, (string) $env['base']);
        $writes = StarterWrites::of($this->layers);
        $result = [
            'checkpoint' => $this->checkpoint($key, $label),
            'theme' => false,
            'pages' => [],
            'published' => 0,
            'held' => [],
        ];
        $frame = false;

        try {
            $store = $this->components ?? app(ComponentStore::class);

            foreach ($definitions as $definition) {
                $saved = $store->save($definition);
                $writes->layer('components', $saved['before'], $saved['after']);
            }

            if ($theme) {
                $row = $this->layers->get('theme');
                $skin = $this->skin(is_array($starter['theme'] ?? null) ? $starter['theme'] : []);
                $writes->layer('theme', $row['revision'], $this->layers->write('theme', $skin, $row['revision']));
                $result['theme'] = true;
                $frame = $this->frame(is_array($starter['frame'] ?? null) ? $starter['frame'] : [], $writes);
            }

            foreach (( new StarterBuilder($this->registry) )->pages($starter, $env) as $page) {
                $target = $targets[$page['role']] ?? null;

                if ($target !== null) {
                    $result['pages'][] = $this->write($page, $target['page'], $writes);
                }
            }
        } catch (\Throwable $e) {
            $versions = $this->versions ?? app(SiteVersions::class);
            $kept = $writes->rewind(
                $versions instanceof SiteVersions ? $versions : null,
                $this->pages,
                $result['checkpoint'],
            );

            if ($kept !== []) {
                throw new StarterPartialException($kept, $e);
            }

            throw $e;
        }

        return $publish ? $this->publish($key, $result, $writes, $frame, $definitions !== []) : $result;
    }

    /**
     * What each page of the starter would be if written now, as a hash: a module installed since changes it.
     *
     * @return array<string, string>|null role => hash; null = no such starter
     */
    public function fingerprints(string $key): ?array
    {
        $starter = $this->catalog->get($key);

        if ($starter === null) {
            return null;
        }

        $env = $this->site->environment();
        $targets = $this->site->targets(StarterBuilder::included($starter, $env));
        $out = [];

        foreach (( new StarterBuilder($this->registry) )->pages($starter, $this->pageEnv(
            $starter,
            $env,
            $targets,
        )) as $page) {
            if (isset($targets[$page['role']])) {
                $out[$page['role']] = md5((string) json_encode($page['doc']));
            }
        }

        return $out;
    }

    /**
     * @param array<string, array{slug: string, page: ?int, name: string}> $targets
     * @return array<string, mixed>
     */
    private function pageEnv(array $starter, array $env, array $targets): array
    {
        $env['slugs'] = array_map(static fn(array $target): string => $target['slug'], $targets);
        $env['routed'] = $this->site->routed(is_array($starter['pages'] ?? null) ? $starter['pages'] : []);

        return $env;
    }

    /**
     * All or nothing: a layer or page someone else saved since, or a merged layer that held unpublished edits
     * before, would go live unseen — then nothing is published and `held` names it.
     *
     * @param array{checkpoint: int, theme: bool, pages: list<array{role: string, page: int, created: bool}>, published: int, held: list<string>} $result
     * @return array{checkpoint: int, theme: bool, pages: list<array{role: string, page: int, created: bool}>, published: int, held: list<string>}
     */
    private function publish(string $key, array $result, StarterWrites $writes, bool $frame, bool $components): array
    {
        FreshDraft::forget();
        // layer => whether its write kept the rest of the draft (the theme draft is replaced whole)
        $layers = array_filter(
            [
                'theme' => $result['theme'] ? false : null,
                FrameEditor::LAYER => $frame ?: null,
                'components' => $components ?: null,
            ],
            static fn(?bool $merged): bool => $merged !== null,
        );
        $rows = $this->layers->all();

        foreach ($layers as $layer => $merged) {
            if (!$writes->solely($layer, $rows[$layer]['revision'] ?? -1, $merged)) {
                $result['held'][] = $layer;
            }
        }

        foreach ($writes->pages() as $id) {
            if ($writes->pageAt($id) !== self::revision($id)) {
                $result['held'][] = 'page:' . $id;
            }
        }

        if ($result['held'] === []) {
            $result['published'] = ( $this->publisher ?? app(SitePublisher::class) )->publish(
                array_keys($layers),
                $writes->pages(),
                'starter:' . $key,
            );
        }

        return $result;
    }

    /**
     * The starter's own `studio.component` definitions (`components`: key => {label, html, css?, fields?, needs?})
     * that go into the components draft, so its blocks have markup to render. Saved with the editor's validation.
     *
     * @return list<array<string, mixed>> ComponentStore::save() input
     *
     * @mago-ignore analysis:mixed-assignment — untyped JSON / container data, narrowed where read
     */
    private function definitions(array $starter, array $env): array
    {
        $out = [];

        foreach (is_array($starter['components'] ?? null) ? $starter['components'] : [] as $key => $definition) {
            if (!is_array($definition) || !StarterBuilder::satisfied($definition['needs'] ?? null, $env)) {
                continue;
            }

            $definition['label'] = StarterCatalog::pick($definition['label'] ?? $key, (string) $env['base']);
            $out[] = ['key' => (string) $key] + $definition;
        }

        return $out;
    }

    /**
     * The starter's site frame (`frame`: theme setting => value, e.g. `header.layout`) replaces the active theme's own,
     * so switching starters never keeps the last one's navigation. Other themes' frames and the brand stay.
     * Keys the active theme does not declare are skipped.
     *
     * @return bool whether the frame layer is to go live with the theme
     *
     * @mago-ignore analysis:mixed-assignment,mixed-argument — untyped JSON / container data, narrowed where read
     */
    private function frame(array $values, StarterWrites $writes): bool
    {
        $frames = app(FrameSchema::class);
        $theme = $frames->theme();
        $schema = $frames->for($theme);
        $row = $this->layers->get(FrameEditor::LAYER);
        $draft = is_array($row['draft']) ? $row['draft'] : [];
        $own = [];

        foreach ($values as $key => $value) {
            if (isset($schema[$key])) {
                $own[$key] = FrameSchema::clean($schema[$key], $value);
            }
        }

        // Only this theme's frame is replaced: the other themes keep theirs.
        $next = FrameLayer::with($draft, $theme, $own, $frames->active());

        if ($next === $draft) {
            // An earlier apply that failed after writing the draft left it unpublished.
            return $values !== [] && $row['revision'] !== $row['publishedRevision'];
        }

        $writes->layer(
            FrameEditor::LAYER,
            $row['revision'],
            $this->layers->write(FrameEditor::LAYER, $next, $row['revision']),
        );

        return true;
    }

    /**
     * The starter's theme as a theme-layer draft: its base look plus its own tokens and fonts.
     *
     * @return array{base: array, delta: array}
     *
     * @mago-ignore analysis:less-specific-nested-return-statement,mixed-array-assignment,mixed-assignment — untyped JSON / container data, narrowed where read
     */
    public function skin(array $theme): array
    {
        $preset = $this->presets->resolve(is_string($theme['preset'] ?? null) ? $theme['preset'] : null);
        $delta = SkinSchema::validate(is_array($theme['delta'] ?? null) ? $theme['delta'] : [])['values'];

        foreach (['body' => 'font.body', 'display' => 'font.display'] as $slot => $token) {
            $family = $this->fonts->get((string) ( $theme['fonts'][$slot] ?? '' ));

            if ($family !== null) {
                $delta[$token] = (string) $family['stack'];
            }
        }

        return ['base' => $preset?->base() ?? [], 'delta' => $delta];
    }

    /**
     * @return array{role: string, page: int, created: bool}
     *
     * @mago-ignore analysis:less-specific-nested-return-statement,mixed-argument,mixed-assignment — untyped JSON / container data, narrowed where read
     */
    private function write(array $page, ?int $id, StarterWrites $writes): array
    {
        $doc = $page['doc'];
        $created = $id === null;
        $current = null;

        if ($id === null) {
            $id = $this->pages->create($page['title'])->id;
            $writes->page($id, self::revision($id), true);
        } else {
            $current = self::fresh($id);
            $doc = $this->keep($doc, $current);
        }

        $clean = DocumentTranslations::stamp($this->normalizer->normalize($doc), $this->registry);
        HtmlSection::guard(
            is_array($current?->draft['sections'] ?? null) ? $current->draft['sections'] : [],
            $clean['sections'],
            HtmlSection::mayWrite(),
        );
        $before = $current->revision ?? self::revision($id);
        $writes->page($id, $this->pages->saveDraft($id, $clean, $before), $created, $current->draft ?? []);

        return ['role' => $page['role'], 'page' => $id, 'created' => $created];
    }

    /**
     * What the owner put on the page that a starter has no say over: module system blocks, page CSS.
     *
     * @mago-ignore analysis:mixed-array-assignment,mixed-assignment — untyped JSON / container data, narrowed where read
     */
    private function keep(array $doc, ?SectionPage $page): array
    {
        $current = $page->draft ?? [];

        foreach (is_array($current['sections'] ?? null) ? $current['sections'] : [] as $node) {
            $class = is_array($node) ? $this->registry->get((string) ( $node['type'] ?? '' )) : null;

            if ($class !== null && $class::meta()->system) {
                $doc['sections'][] = $node;
            }
        }

        if (is_string($current['meta']['css'] ?? null) && $current['meta']['css'] !== '') {
            $doc['meta']['css'] = $current['meta']['css'];
        }

        return $doc;
    }

    /**
     * No way back, no apply: a failed checkpoint stops everything before the first write.
     *
     * @throws \RuntimeException
     * @mago-ignore analysis:mixed-assignment — container service, checked with instanceof
     */
    private function checkpoint(string $key, string $label): int
    {
        $versions = $this->versions ?? app(SiteVersions::class);
        $id = $versions instanceof SiteVersions
            ? $versions->checkpoint(
                SiteVersion::AUTO,
                mb_substr(__('studio-kit.starters.checkpoint', ['name' => $label]), 0, 120),
                'starter:' . $key,
            )
            : 0;

        if ($id <= 0) {
            throw new \RuntimeException(self::NO_CHECKPOINT);
        }

        return $id;
    }

    private static function revision(int $id): int
    {
        return self::fresh($id)->revision ?? 0;
    }

    /** @mago-ignore analysis:missing-magic-method,mixed-assignment — untyped JSON / container data, narrowed where read */
    private static function fresh(int $id): ?SectionPage
    {
        FreshDraft::forget();
        $page = SectionPage::query()->where('id', $id)->fetchOne();

        return $page instanceof SectionPage ? $page : null;
    }
}
