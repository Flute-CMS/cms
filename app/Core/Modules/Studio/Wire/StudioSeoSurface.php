<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Wire;

use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Ai\AiFailure;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Modules\Studio\Content\FreshDraft;
use Flute\Core\Modules\Studio\Seo\SeoWriter;
use Flute\Core\Wire\Contracts\StaffSurface;

/**
 * The SEO panel's generate action: a title and description proposed by Flute AI from the page's own text.
 * Returns values only: saving is the ordinary `meta` op, so undo and publish work as for any edit.
 */
final class StudioSeoSurface implements StaffSurface
{
    public const SURFACE_ID = 'studio.seo';

    public const EVENT_STATE = 'studio:seo.state';

    public function id(): string
    {
        return self::SURFACE_ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can('sections.edit');
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return ( new ActionRegistry() )->register(ActionDescriptor::make('generate')
            ->authorize('admin.ai')
            ->handler(fn(PageContext $ctx) => $this->generate($ctx)));
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        return null;
    }

    /** @mago-ignore analysis:missing-magic-method,mixed-assignment,mixed-method-access — untyped JSON / container data, narrowed where read */
    private function generate(PageContext $context): ActionResult
    {
        $offer = ai()->offer();
        if ($offer !== null) {
            return $this->halt($offer->text());
        }

        FreshDraft::forget();
        $id = $context->input('page', 0);
        $page = SectionPage::query()
            ->where('id', is_numeric($id) ? (int) $id : 0)
            ->fetchOne();

        if (!$page instanceof SectionPage) {
            return $this->halt(__('studio-kit.seo.no_page'));
        }

        session()->close();

        try {
            $values = app(SeoWriter::class)->write($page->draft, transConfig('app.name'));
        } catch (\Throwable $e) {
            $kind = AiFailure::classify($e);
            logs()->warning('Studio SEO generate failed (' . $kind . '): ' . $e->getMessage());

            return $this->halt(
                AiFailure::notice($kind) ?? __(
                    'studio-kit.translate.err_'
                    . ( in_array($kind, ['quota', 'rate', 'auth'], true) ? $kind : 'other' ),
                ),
            );
        }

        if ($values['title'] === '' && $values['description'] === '') {
            return $this->halt(__('studio-kit.seo.empty'));
        }

        return ActionResult::make()->event(self::EVENT_STATE, ['status' => 'generated'] + $values);
    }

    private function halt(string $message): ActionResult
    {
        return ActionResult::make()->event(self::EVENT_STATE, ['status' => 'halt', 'message' => $message]);
    }
}
