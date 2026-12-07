<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Wire;

use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Document\StaleRevisionException;
use Flute\Core\Modules\Sections\Renderer\ZoneRenderer;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Sections\Support\CustomCssSanitizer;
use Flute\Core\Modules\Studio\Content\BlockCatalog;
use Flute\Core\Modules\Studio\Content\ContentEditor;
use Flute\Core\Modules\Studio\Content\ContentState;
use Flute\Core\Modules\Studio\Content\EditSurface;
use Flute\Core\Modules\Studio\Content\EditTarget;
use Flute\Core\Modules\Studio\Content\ZoneTarget;
use Flute\Core\Modules\Studio\Site\LayerJournal;
use Flute\Core\Modules\Studio\Site\SitePublisher;
use Flute\Core\Wire\Contracts\StaffSurface;

final class StudioContentSurface implements StaffSurface
{
    public const SURFACE_ID = 'studio.content';

    public const EVENT_STATE = 'studio:content.state';

    public const EVENT_PRESET = 'studio:content.preset';

    public const STATUS_STALE = 'stale';

    public const STATUS_FAILED = 'failed';

    public const FRAGMENT_ZONE = 'zone';

    public const FRAGMENT_BLOCK = 'block';

    public function __construct(
        private readonly ContentEditor $editor,
        private readonly ContentState $state,
        private readonly BlockCatalog $catalog,
        private readonly SectionRegistry $registry,
        private readonly SitePublisher $publisher,
        private readonly LayerJournal $journal,
        private readonly ZoneRenderer $zones,
    ) {
    }

    public function id(): string
    {
        return self::SURFACE_ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can(EditTarget::PERMISSION);
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return (new ActionRegistry())
            ->register(ActionDescriptor::make('select')
                ->readOnly()
                ->authorize(EditTarget::PERMISSION)
                ->handler(fn(PageContext $ctx) => $this->select($ctx)))
            ->register(ActionDescriptor::make('state')
                ->readOnly()
                ->authorize(EditTarget::PERMISSION)
                ->handler(fn(PageContext $ctx) => $this->read($ctx)))
            ->register(ActionDescriptor::make('op')
                ->authorize(EditTarget::PERMISSION)
                ->handler(fn(PageContext $ctx) => $this->op($ctx)))
            ->register(ActionDescriptor::make('rewind')
                ->authorize(EditTarget::PERMISSION)
                ->handler(fn(PageContext $ctx) => $this->rewind($ctx)))
            ->register(ActionDescriptor::make('save-preset')
                ->authorize([EditTarget::PERMISSION, EditTarget::THEME])
                ->handler(fn(PageContext $ctx) => $this->savePreset($ctx)))
            ->register(ActionDescriptor::make('discard')
                ->authorize(EditTarget::PERMISSION)
                ->handler(fn(PageContext $ctx) => $this->discard($ctx)))
            ->register(ActionDescriptor::make('publish')
                ->authorize([EditTarget::PERMISSION, EditTarget::PUBLISH])
                ->handler(fn(PageContext $ctx) => $this->publish($ctx)));
    }

    /**
     * Drafts only — the route's `authorize()` already demanded sections.edit.
     * `zone`: the canvas repaints one document without a reload: page body (+ its own CSS) or a zone body.
     * `block`: the inspector payload of one block as JSON in the body; it can outgrow a header (HX-Trigger).
     */
    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        $target = in_array($fragmentId, [self::FRAGMENT_ZONE, self::FRAGMENT_BLOCK], true)
            ? $this->target($context)
            : null;

        if ($target === null) {
            return null;
        }

        if ($fragmentId === self::FRAGMENT_BLOCK) {
            return $this->inspect($target, (string) $context->input('section', ''));
        }

        if ($target->zone() !== '') {
            return $this->zones->draft($target->zone()) ?? $this->state->html($target->draft());
        }

        $doc = $target->draft();
        $css = CustomCssSanitizer::tolerant((string) ( $doc['meta']['css'] ?? '' ), CustomCssSanitizer::MAX_PAGE);

        // The canvas tells a render of the draft it shows from a newer one by this mark, and takes it out.
        return (
            '<template data-fs-revision="'
            . $target->revision()
            . '"></template>'
            . ( $css === '' ? '' : '<style data-fs-page-css>' . $css . '</style>' )
            . $this->state->html($doc)
        );
    }

    private function select(PageContext $context): ActionResult
    {
        $target = EditTarget::at((string) $context->input('path', ''));

        return $target === null ? $this->missing() : $this->emit($this->state->of($target, null, true));
    }

    private function read(PageContext $context): ActionResult
    {
        $target = $this->target($context);

        return $target === null ? $this->missing() : $this->emit($this->state->of($target, null, true));
    }

    /** Served as text/html by the fragment route: HEX_TAG/HEX_AMP keep the body inert if opened directly. */
    private function inspect(EditSurface $target, string $section): ?string
    {
        $block = $this->state->block($target, $section);

        if ($block === null) {
            return null;
        }

        $json = json_encode(
            ['revision' => $target->revision(), 'block' => $block],
            JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
            | JSON_HEX_TAG
            | JSON_HEX_AMP
            | JSON_INVALID_UTF8_SUBSTITUTE,
        );

        return $json === false ? null : $json;
    }

    private function op(PageContext $context): ActionResult
    {
        $target = $this->target($context);

        if ($target === null) {
            return $this->missing();
        }

        $op = (string) $context->input('op', '');
        $before = $target->draft();
        $from = $this->revision($context);

        try {
            $revision = $this->editor->apply($target, $op, $context->all(), $from);
        } catch (StaleRevisionException) {
            return $this->recover($target, self::STATUS_STALE, __('studio.content.stale'));
        } catch (SectionDocumentException $exception) {
            return $this->recover($target, self::STATUS_FAILED, self::message($exception));
        }

        $fresh = $this->reload($target);
        $this->remember($target, $from, $before, $revision, $fresh);

        return $this->emit($this->state->of($fresh, null, $op === 'meta'));
    }

    /**
     * Undo/redo of one edit (manual or Flute AI): the document this page or zone had at `to`, as EditTool journaled it.
     * Written back through the ordinary `document` op, so the same validation and rights apply. Never a document from the client.
     */
    private function rewind(PageContext $context): ActionResult
    {
        $target = $this->target($context);

        if ($target === null) {
            return $this->missing();
        }

        $to = $context->input('to', 0);
        $doc = $this->journal->recall(LayerJournal::key($target), is_numeric($to) ? (int) $to : 0);

        if (!is_array($doc)) {
            return $this->recover($target, self::STATUS_FAILED, __('studio.site.errors.gone'));
        }

        $before = $target->draft();
        $from = $this->revision($context);

        try {
            $revision = $this->editor->apply($target, 'document', ['doc' => $doc], $from);
        } catch (StaleRevisionException) {
            return $this->recover($target, self::STATUS_STALE, __('studio.content.stale'));
        } catch (SectionDocumentException $exception) {
            return $this->recover($target, self::STATUS_FAILED, self::message($exception));
        }

        $fresh = $this->reload($target);
        $this->remember($target, $from, $before, $revision, $fresh);

        return $this->emit($this->state->of($fresh));
    }

    /** Manual edits are undone like Flute AI edits: by revision, from the journal, never from the client. */
    private function remember(EditSurface $target, int $from, array $before, int $to, EditSurface $fresh): void
    {
        $key = LayerJournal::key($target);
        $this->journal->remember($key, $from, $before);

        // Another writer may have committed between our CAS and the reload: its document is not ours to redo to.
        if ($fresh->revision() === $to) {
            $this->journal->remember($key, $to, $fresh->draft());
        }
    }

    private function savePreset(PageContext $context): ActionResult
    {
        $target = $this->target($context);

        if ($target === null) {
            return $this->missing();
        }

        try {
            $preset = $this->editor->saveAsPreset(
                $target,
                (string) $context->input('section', ''),
                (string) $context->input('label', ''),
            );
        } catch (SectionDocumentException $exception) {
            return $this->recover($target, self::STATUS_FAILED, self::message($exception));
        } catch (\InvalidArgumentException|\RuntimeException $exception) {
            return ActionResult::make()->toast(__('studio.content.preset_failed'), 'error');
        }

        $class = $this->registry->get($preset->type);

        return ActionResult::make()
            ->event(self::EVENT_PRESET, [
                'type' => $preset->type,
                'preset' => $this->catalog->card($preset, $class === null ? [] : $class::axes()),
            ])
            ->toast(__('studio.content.preset_saved'), 'success');
    }

    private function discard(PageContext $context): ActionResult
    {
        $target = $this->target($context);

        if ($target === null) {
            return $this->missing();
        }

        try {
            $target->discardDraft($this->revision($context));
        } catch (StaleRevisionException) {
            return $this->recover($target, self::STATUS_STALE, __('studio.content.stale'));
        } catch (SectionDocumentException $exception) {
            return $this->recover($target, self::STATUS_FAILED, self::message($exception));
        }

        return $this->emit($this->state->of($this->reload($target)))->toast(__('studio.content.discarded'), 'success');
    }

    private function publish(PageContext $context): ActionResult
    {
        $target = $this->target($context);

        if ($target === null) {
            return $this->missing();
        }

        try {
            if ($target instanceof EditTarget) {
                // Pages go live through the site publisher so the publish lands in the version history.
                if ($this->revision($context) !== $target->revision()) {
                    throw new StaleRevisionException();
                }

                $this->publisher->publish([], [$target->id()]);
            } else {
                $target->publishDraft($this->revision($context));
            }
        } catch (StaleRevisionException) {
            return $this->recover($target, self::STATUS_STALE, __('studio.content.stale'));
        } catch (SectionDocumentException $exception) {
            return $this->recover($target, self::STATUS_FAILED, self::message($exception));
        }

        return $this->emit($this->state->of($this->reload($target), ContentState::STATUS_PUBLISHED))->toast(
            __('studio.content.published'),
            'success',
        );
    }

    private function emit(array $payload): ActionResult
    {
        return ActionResult::make()->event(self::EVENT_STATE, $payload);
    }

    private function recover(EditSurface $target, string $status, string $message): ActionResult
    {
        return $this->emit($this->state->of($this->reload($target), $status) + ['message' => $message])->toast(
            $message,
            'error',
        );
    }

    private function missing(): ActionResult
    {
        return ActionResult::make()
            ->event(self::EVENT_STATE, ['status' => self::STATUS_FAILED, 'message' => __('sections.not_found')])
            ->toast(__('sections.not_found'), 'error');
    }

    private function reload(EditSurface $target): EditSurface
    {
        return $target->reload() ?? $target;
    }

    private function target(PageContext $context): ?EditSurface
    {
        $zone = (string) $context->input('zone', '');

        if ($zone !== '') {
            return ZoneTarget::at($zone);
        }

        $page = $context->input('page', 0);

        return is_numeric($page) ? EditTarget::of((int) $page) : null;
    }

    private function revision(PageContext $context): int
    {
        $revision = $context->input('revision', 0);

        return is_numeric($revision) ? (int) $revision : 0;
    }

    /** A refusal's reason in words ({@see RefusalText}). */
    public static function reason(\Throwable $exception): string
    {
        return RefusalText::reason($exception);
    }

    public static function message(SectionDocumentException $exception): string
    {
        return RefusalText::message($exception);
    }
}
