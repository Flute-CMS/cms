<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Wire;

use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Ai\AiFailure;
use Flute\Core\Database\Entities\SiteVersion;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Document\StaleRevisionException;
use Flute\Core\Modules\Studio\Revisions\SiteVersions;
use Flute\Core\Modules\Studio\Translate\SiteTranslator;
use Flute\Core\Wire\Contracts\StaffSurface;

/**
 * Site translation from Studio: what is left (`pending`), a restore point before the first batch (`begin`),
 * one batch per call (`run`; the browser loops and can stop), then review on the canvas (`review` lists the texts
 * with their state, `accept` checks or corrects one or all).
 */
final class StudioTranslateSurface implements StaffSurface
{
    public const SURFACE_ID = 'studio.translate';

    public const EVENT_STATE = 'studio:translate.state';

    public const PERMISSION = 'sections.edit';

    public const AI = 'admin.ai';

    public function __construct(
        private readonly SiteTranslator $translator,
    ) {
    }

    public function id(): string
    {
        return self::SURFACE_ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can(self::PERMISSION);
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return (new ActionRegistry())
            ->register(ActionDescriptor::make('pending')
                ->readOnly()
                ->authorize(self::AI)
                ->handler(fn(PageContext $ctx) => $this->pending($ctx)))
            ->register(ActionDescriptor::make('begin')
                ->authorize(self::AI)
                ->handler(fn(PageContext $ctx) => $this->begin()))
            ->register(ActionDescriptor::make('run')
                ->authorize(self::AI)
                ->handler(fn(PageContext $ctx) => $this->run($ctx)))
            ->register(ActionDescriptor::make('review')
                ->readOnly()
                ->handler(fn(PageContext $ctx) => $this->review($ctx)))
            ->register(ActionDescriptor::make('accept')->handler(fn(PageContext $ctx) => $this->accept($ctx)));
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        return null;
    }

    /** @mago-ignore analysis:possibly-invalid-argument — untyped JSON / container data, narrowed where read */
    private function pending(PageContext $context): ActionResult
    {
        $page = (int) $this->text($context, 'page');
        $units = $this->translator->plan(
            $this->targets($context),
            $page > 0 ? 'page:' . $page : null,
            $context->can(...),
        );

        return $this->emit([
            'status' => 'plan',
            'units' => $units,
            'total' => array_sum(array_column($units, 'items')),
        ]);
    }

    /**
     * One restore point for the whole job, before anything is written.
     *
     * @mago-ignore analysis:mixed-assignment — untyped JSON / container data, narrowed where read
     */
    private function begin(): ActionResult
    {
        try {
            $versions = app(SiteVersions::class);
            $id = $versions instanceof SiteVersions
                ? $versions->checkpoint(SiteVersion::AUTO, __('studio-kit.translate.checkpoint'), 'translate')
                : 0;
        } catch (\Throwable $e) {
            logs()->warning('Studio translate: checkpoint failed — ' . $e->getMessage());
            $id = 0;
        }

        return (
            $id > 0
                ? $this->emit(['status' => 'begun', 'checkpoint' => $id])
                : $this->failure('halt', __('studio-kit.translate.no_checkpoint'))
        );
    }

    /** @mago-ignore analysis:mixed-method-access — untyped JSON / container data, narrowed where read */
    private function run(PageContext $context): ActionResult
    {
        $offer = ai()->offer();
        if ($offer !== null) {
            return $this->failure('halt', $offer->text(), 'auth');
        }

        $unit = $this->text($context, 'unit');
        $offset = (int) $this->text($context, 'offset');

        // A model call can take a while: never hold the session lock through it (AiTranslateController).
        session()->close();
        @set_time_limit(max(30, (int) config('ai.timeout', 180)) * 2);

        try {
            $result = $this->translator->run($unit, $this->targets($context), $offset, $context->can(...));
        } catch (StaleRevisionException) {
            return $this->emit(['status' => 'retry', 'unit' => $unit]);
        } catch (\Throwable $e) {
            $kind = AiFailure::classify($e);
            logs()->warning('Studio translate failed (' . $kind . '): ' . $e->getMessage());

            return $this->failure(
                'halt',
                AiFailure::notice($kind) ?? __(
                    'studio-kit.translate.err_'
                    . ( in_array($kind, ['quota', 'rate', 'auth'], true) ? $kind : 'other' ),
                ),
                $kind,
            );
        }

        return $this->emit(['status' => 'batch', 'unit' => $unit] + $result);
    }

    /** Every text of the page and the zones with its state in one language, for the canvas marks. */
    private function review(PageContext $context): ActionResult
    {
        $locale = $this->locale($context);

        if ($locale === '') {
            return $this->failure('invalid', __('studio-kit.translate.bad_locale'));
        }

        return $this->emit([
            'status' => 'review',
            'locale' => $locale,
            'rows' => $this->translator->review((int) $this->text($context, 'page'), $locale),
        ]);
    }

    private function accept(PageContext $context): ActionResult
    {
        $locale = $this->locale($context);
        $key = $this->text($context, 'key');
        $text = $context->input('text'); // @mago-expect analysis:mixed-assignment — request input is untyped

        if ($locale === '') {
            return $this->failure('invalid', __('studio-kit.translate.bad_locale'));
        }

        try {
            $revision = $this->translator->accept(
                $this->text($context, 'unit'),
                $locale,
                $key === '' ? null : $key,
                is_string($text) && trim($text) !== '' ? trim($text) : null,
            );
        } catch (StaleRevisionException) {
            return $this->failure('stale', __('studio-kit.translate.stale'));
        } catch (SectionDocumentException) {
            return $this->failure('invalid', __('studio-kit.translate.invalid'));
        }

        return $this->emit([
            'status' => 'accepted',
            'unit' => $this->text($context, 'unit'),
            'key' => $key,
            'revision' => $revision,
        ]);
    }

    /** @return list<string> */
    private function targets(PageContext $context): array
    {
        $raw = $context->input('targets', []); // @mago-expect analysis:mixed-assignment — request input is untyped

        return array_values(array_intersect(
            LocaleText::locales(),
            is_array($raw) ? $raw : explode(',', (string) $raw),
        ));
    }

    private function locale(PageContext $context): string
    {
        $locale = $this->text($context, 'locale');

        return in_array($locale, LocaleText::locales(), true) ? $locale : '';
    }

    private function text(PageContext $context, string $key): string
    {
        $value = $context->input($key, ''); // @mago-expect analysis:mixed-assignment — request input is untyped

        return is_scalar($value) ? (string) $value : '';
    }

    private function emit(array $payload): ActionResult
    {
        return ActionResult::make()->event(self::EVENT_STATE, $payload);
    }

    private function failure(string $status, string $message, string $kind = ''): ActionResult
    {
        return ActionResult::make()->event(self::EVENT_STATE, [
            'status' => $status,
            'message' => $message,
            'kind' => $kind,
        ]);
    }
}
