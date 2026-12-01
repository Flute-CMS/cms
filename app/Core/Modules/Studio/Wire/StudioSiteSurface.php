<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Wire;

use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Document\StaleRevisionException;
use Flute\Core\Modules\Sections\Support\CustomCssSanitizer;
use Flute\Core\Modules\Studio\Content\ContentEditor;
use Flute\Core\Modules\Studio\Frame\FrameEditor;
use Flute\Core\Modules\Studio\Frame\FrameLayer;
use Flute\Core\Modules\Studio\Frame\FrameSchema;
use Flute\Core\Modules\Studio\Inserts\InsertStore;
use Flute\Core\Modules\Studio\Overrides\BlockOverrideStore;
use Flute\Core\Modules\Studio\Scripts\SiteScript;
use Flute\Core\Modules\Studio\Site\PendingChanges;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Site\SitePublisher;
use Flute\Core\Modules\Studio\Skeleton\SkeletonStore;
use Flute\Core\Modules\Studio\Texts\TextOverrides;
use Flute\Core\Modules\Studio\Wire\Concerns\ReadsInput;
use Flute\Core\Wire\Contracts\StaffSurface;

/**
 * The whole draft at once: status, publish, discard, version history and undo of any layer.
 * Undo never takes a draft from the client: it names a journaled revision, and each layer's own right decides it may return.
 */
final class StudioSiteSurface implements StaffSurface
{
    use ReadsInput;

    public const SURFACE_ID = 'studio.site';

    public const EVENT_STATE = 'studio:site.state';

    public const PUBLISH = 'sections.publish';

    public const PAGES = 'sections.edit';

    /** Code that runs on every page: every write of it asks for a confirmed login, like activating a theme. */
    public const CODE_LAYERS = [SiteScript::LAYER, SkeletonStore::LAYER];

    /** Who may write each layer — the same right the layer's own editor demands. */
    public const LAYER_RIGHTS = [
        'theme' => 'sections.theme',
        'frame' => 'sections.theme',
        'texts' => 'sections.edit',
        'inserts' => 'sections.edit',
        'css' => ContentEditor::CSS_PERMISSION,
        // Component markup is sanitized, its CSS scoped — still code on the visitor's page.
        'components' => ContentEditor::CSS_PERMISSION,
        'blocks' => ContentEditor::CSS_PERMISSION,
        // Code on every page that also rearranges the theme: both rights (see allowed()).
        SkeletonStore::LAYER => ContentEditor::CSS_PERMISSION,
        // Arbitrary JavaScript on every page: the owner only.
        SiteScript::LAYER => SiteScript::PERMISSION,
    ];

    public function __construct(
        private readonly SiteLayers $layers,
        private readonly SitePublisher $publisher,
        private readonly TextOverrides $texts,
        private readonly InsertStore $inserts,
        private readonly BlockOverrideStore $blocks,
        private readonly SkeletonStore $skeleton,
        private readonly SiteScript $scripts,
    ) {
    }

    public function id(): string
    {
        return self::SURFACE_ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can('sections.edit') || $context->can('sections.theme');
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return (new ActionRegistry())
            // `css=1`: also the site CSS draft, for the custom CSS field after a Flute AI write.
            ->register(ActionDescriptor::make('status')
                ->readOnly()
                ->handler(fn(PageContext $ctx) => $this->emit(
                    $ctx,
                    'ok',
                    self::int($ctx, 'css') === 1 && $ctx->can(ContentEditor::CSS_PERMISSION)
                        ? self::cssDraft($this->layers->get('css')['draft'])
                        : [],
                )))
            ->register(ActionDescriptor::make('pending')
                ->readOnly()
                ->handler(fn(PageContext $ctx) => $this->pending($ctx)))
            ->register(ActionDescriptor::make('history')
                ->readOnly()
                ->handler(fn(PageContext $ctx) => $this->history($ctx)))
            ->register(ActionDescriptor::make('restore')
                ->requiresElevation(static fn(PageContext $ctx): bool => in_array(
                    self::text($ctx, 'layer'),
                    self::CODE_LAYERS,
                    true,
                ))
                ->handler(fn(PageContext $ctx) => $this->restore($ctx)))
            ->register(ActionDescriptor::make('discard')->handler(fn(PageContext $ctx) => $this->discard($ctx)))
            ->register(ActionDescriptor::make('publish')
                ->authorize(self::PUBLISH)
                ->requiresElevation(
                    fn(PageContext $ctx): bool => (
                        array_intersect($this->writable($ctx, self::list($ctx, 'layers')), self::CODE_LAYERS) !== []
                    ),
                )
                ->handler(fn(PageContext $ctx) => $this->publish($ctx)))
            // A whole live version, code layers included; nothing in the editor offers it any more.
            ->register(ActionDescriptor::make('rollback')
                ->authorize(self::PUBLISH)
                ->requiresElevation()
                ->handler(fn(PageContext $ctx) => $this->rollback($ctx)))
            ->register(ActionDescriptor::make('css')
                ->authorize(ContentEditor::CSS_PERMISSION)
                ->handler(fn(PageContext $ctx) => $this->css($ctx)));
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        return null;
    }

    private function pending(PageContext $context): ActionResult
    {
        $publishable = self::publishable($this->publisher->pending(), $context->can(...));
        $rows = PendingChanges::rows(
            $publishable,
            static fn(string $key, array $with): string => __($key, $with),
            static fn(string $key, int $count): string => trans_choice($key, $count),
        );

        return $this->emit($context, 'pending', ['rows' => $rows], $publishable);
    }

    /**
     * What this editor may take live: layers they can write, pages only with the pages right. The dialog
     * and the badge show exactly what `publish` would act on.
     *
     * @param array{layers: array<string, int>, pages: list<array{id: int, title: string, new: bool, blocks?: int, meta?: bool}>} $pending
     * @param callable(string): bool $can
     * @return array{layers: array<string, int>, pages: list<array{id: int, title: string, new: bool, blocks?: int, meta?: bool}>}
     */
    public static function publishable(array $pending, callable $can): array
    {
        return [
            'layers' => array_filter(
                $pending['layers'],
                static fn(string $layer): bool => self::allowed($layer, $can),
                ARRAY_FILTER_USE_KEY,
            ),
            'pages' => $can(self::PAGES) ? $pending['pages'] : [],
        ];
    }

    private function history(PageContext $context): ActionResult
    {
        return $this->emit($context, 'history', ['versions' => VersionRows::history($this->publisher->history())]);
    }

    private function restore(PageContext $context): ActionResult
    {
        $layer = self::text($context, 'layer');

        if (!isset(self::LAYER_RIGHTS[$layer])) {
            return $this->fail($context, 'invalid', __('studio.site.errors.invalid'));
        }

        if (!self::allowed($layer, $context->can(...))) {
            return $this->fail($context, 'forbidden', __('studio.site.errors.forbidden'));
        }

        $draft = $this->layers->recall($layer, self::int($context, 'to'));

        if ($draft === null) {
            return $this->fail($context, 'gone', __('studio.site.errors.gone'));
        }

        try {
            $revision = $this->rewind($layer, $draft, self::int($context, 'revision'));
        } catch (StaleRevisionException) {
            return $this->fail($context, 'stale', __('studio.site.errors.stale'));
        } catch (SectionDocumentException|\InvalidArgumentException $e) {
            return $this->fail($context, 'refused', __('studio.site.errors.refused'), [
                'reason' => StudioContentSurface::reason($e),
            ]);
        }

        $extra = ['layer' => $layer, 'revision' => $revision];
        ( new AdminAuditRecorder() )->record('studio.restore', 'studio_draft', null, [
            'layer' => $layer,
        ]);

        return $this->emit($context, 'restored', $layer === 'css' ? $extra + ['css' => $draft] : $extra);
    }

    /** @throws StaleRevisionException|SectionDocumentException|\InvalidArgumentException */
    private function rewind(string $layer, array|string $draft, int $revision): int
    {
        return match ($layer) {
            'texts' => $this->texts->restore($draft, $revision),
            'inserts' => $this->inserts->restore($draft, $revision),
            BlockOverrideStore::LAYER => $this->blocks->restore($draft, $revision),
            SkeletonStore::LAYER => $this->skeleton->restore($draft, $revision),
            SiteScript::LAYER => $this->scripts->restore($draft, $revision),
            'css' => $this->layers->write(
                'css',
                CustomCssSanitizer::sanitize(is_string($draft) ? $draft : '', CustomCssSanitizer::MAX_SITE),
                $revision,
            ),
            default => $this->layers->write($layer, $draft, $revision),
        };
    }

    private function css(PageContext $context): ActionResult
    {
        try {
            $css = CustomCssSanitizer::sanitize(self::text($context, 'css'), CustomCssSanitizer::MAX_SITE);
            $revision = $this->layers->write('css', $css, self::int($context, 'revision'));
        } catch (StaleRevisionException) {
            return $this->fail($context, 'stale', __('studio.site.errors.stale'), ['layer' => 'css']);
        } catch (\InvalidArgumentException $exception) {
            return $this->fail($context, 'invalid', __('studio.content.css_error_' . $exception->getMessage()), [
                'layer' => 'css',
            ]);
        }

        return $this->emit($context, 'draft', ['layer' => 'css', 'revision' => $revision]);
    }

    private function publish(PageContext $context): ActionResult
    {
        $pending = $this->publisher->pending();
        $layers = $this->writable($context, array_merge(
            self::list($context, 'layers'),
            PendingChanges::unchanged($pending),
        ));
        $pages = $context->can(self::PAGES) ? array_map('intval', self::list($context, 'pages')) : [];
        $themes = $this->frameThemes($layers);

        try {
            $version = $this->publisher->publish($layers, $pages);
        } catch (SectionDocumentException $e) {
            return $this->refusedPublish($context, $e);
        } catch (StaleRevisionException|\InvalidArgumentException) {
            return $this->fail($context, 'stale', __('studio.site.errors.stale'));
        }

        if ($version !== 0) {
            ( new AdminAuditRecorder() )->record('studio.publish', 'studio_version', $version, [
                'layers' => $layers,
                'pages' => $pages,
            ] + ( $themes === [] ? [] : ['frame_themes' => $themes] ));
        }

        return $this->emit($context, 'published')->toast(
            __($version === 0 ? 'studio.site.nothing' : 'studio.site.published'),
            'success',
        );
    }

    /**
     * @param list<string> $layers
     * @return list<string> the themes whose frame a publish of `$layers` takes live (the frame layer holds one per theme)
     */
    private function frameThemes(array $layers): array
    {
        if (!in_array(FrameEditor::LAYER, $layers, true)) {
            return [];
        }

        $row = $this->layers->get(FrameEditor::LAYER);
        $schema = app(FrameSchema::class);

        return FrameLayer::changed(
            $row['draft'],
            SitePublisher::draftOf(FrameEditor::LAYER, $row['published']),
            $schema instanceof FrameSchema ? $schema->active() : '',
        );
    }

    private function refusedPublish(PageContext $context, SectionDocumentException $e): ActionResult
    {
        $reason = StudioContentSurface::reason($e);

        return $this->fail($context, 'refused', __('studio.site.errors.publish_refused', ['reason' => $reason]), [
            'reason' => $reason,
        ]);
    }

    private function rollback(PageContext $context): ActionResult
    {
        $id = self::int($context, 'id');

        if (!$this->publisher->wasLive($id)) {
            return $this->fail($context, 'invalid', __('studio.site.errors.invalid'));
        }

        try {
            $differing = $this->publisher->differing($id);
            $layers = $this->writable($context, $differing);
            // The same rights a publish of these layers takes; the rest stay live as they are.
            $left = array_values(array_diff($differing, $layers));

            if ($layers === [] && $left !== []) {
                return $this->fail($context, 'forbidden', __('studio.site.errors.forbidden'));
            }

            $this->publisher->rollback($id, self::text($context, 'draft') === '1', $layers);
        } catch (SectionDocumentException $e) {
            return $this->refusedPublish($context, $e);
        } catch (StaleRevisionException|\InvalidArgumentException) {
            return $this->fail($context, 'stale', __('studio.site.errors.stale'));
        }

        ( new AdminAuditRecorder() )->record('studio.restore', 'studio_version', $id, [
            'layers' => $layers,
        ]);

        $names = implode(', ', array_map(static fn(string $layer): string => __('studio.site.layers.'
        . $layer), $left));

        return $this->emit($context, 'published', $left === [] ? [] : ['left' => $left])->toast(
            $left === [] ? __('studio.site.rolled_back') : __('studio.site.rolled_back_partly', ['layers' => $names]),
            $left === [] ? 'success' : 'warning',
        );
    }

    private function discard(PageContext $context): ActionResult
    {
        // A never-published page is left alone: discarding it would empty its only draft.
        $pages = $context->can(self::PAGES)
            ? array_column(
                array_filter($this->publisher->pending()['pages'], static fn(array $page): bool => !$page['new']),
                'id',
            )
            : [];

        $layers = $this->writable($context, $this->layers->dirty());

        try {
            if (in_array(BlockOverrideStore::LAYER, $layers, true)) {
                $this->blocks->assertDiscardable();
            }
        } catch (\InvalidArgumentException $e) {
            return $this->fail($context, 'refused', __('studio.site.errors.refused'), ['reason' => $e->getMessage()]);
        }

        try {
            $this->publisher->discard($layers, $pages);
        } catch (StaleRevisionException|\InvalidArgumentException) {
            return $this->fail($context, 'stale', __('studio.site.errors.stale'));
        }

        if ($layers !== [] || $pages !== []) {
            ( new AdminAuditRecorder() )->record('studio.discard', 'studio_draft', null, [
                'layers' => $layers,
                'pages' => $pages,
            ]);
        }

        return $this->emit($context, 'discarded')->toast(__('studio.site.discarded'), 'success');
    }

    /**
     * @param list<string> $layers
     * @return list<string>
     */
    private function writable(PageContext $context, array $layers): array
    {
        return array_values(array_unique(array_filter($layers, static fn(string $layer): bool => self::allowed(
            $layer,
            $context->can(...),
        ))));
    }

    /**
     * Whether `$can` may write (restore, discard, publish) the layer.
     *
     * @param callable(string): bool $can
     */
    public static function allowed(string $layer, callable $can): bool
    {
        return (
            isset(self::LAYER_RIGHTS[$layer])
            && $can(self::LAYER_RIGHTS[$layer])
            && ( $layer !== SkeletonStore::LAYER || $can('sections.theme') )
        );
    }

    private function fail(PageContext $context, string $status, string $message, array $extra = []): ActionResult
    {
        return $this->emit($context, $status, ['message' => $message] + $extra)->toast($message, 'error');
    }

    /**
     * Every answer carries the fresh revisions and the one status line. `extra`
     * is what only the client can count: dirty module zones on its screen.
     *
     * @param array{layers: array<string, int>, pages: list<array>}|null $publishable
     */
    private function emit(
        PageContext $context,
        string $status = 'ok',
        array $extra = [],
        ?array $publishable = null,
    ): ActionResult {
        $total =
            PendingChanges::total($publishable ?? self::publishable($this->publisher->pending(), $context->can(...)))
            + max(0, self::int($context, 'extra'));
        $revisions = array_map(static fn(array $row): int => $row['revision'], $this->layers->all());

        return ActionResult::make()->event(
            self::EVENT_STATE,
            $extra
            + [
                'status' => $status,
                'revisions' => $revisions,
                'count' => $total,
                'label' => $total === 0
                    ? __('studio.site.status.clean')
                    : trans_choice('studio.site.status.pending', $total),
                'canPublish' => $context->can(self::PUBLISH),
            ],
        );
    }

    /**
     * The draft as the owner wrote it, and as the canvas shows it: a CSS write lands in the open canvas without a reload.
     *
     * @return array{css: mixed, rendered: string}
     */
    private static function cssDraft(mixed $draft): array
    {
        return [
            'css' => $draft,
            'rendered' => is_string($draft) ? CustomCssSanitizer::rendered($draft, CustomCssSanitizer::MAX_SITE) : '',
        ];
    }
}
