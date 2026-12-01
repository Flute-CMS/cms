<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Wire;

use Cycle\Database\DatabaseInterface;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Flute\Core\Modules\Studio\Checks\CheckContext;
use Flute\Core\Modules\Studio\Checks\FixablePublishCheck;
use Flute\Core\Modules\Studio\Checks\PublishChecks;
use Flute\Core\Modules\Studio\Checks\SitePaths;
use Flute\Core\Modules\Studio\Revisions\PageDocuments;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Skin\SkinEditor;
use Flute\Core\Wire\Contracts\StaffSurface;

/**
 * The pre-publish check of the publish dialog: every registered check over the whole draft, issues grouped by severity.
 * A fix goes back to the check that offered it, under that check's own right. Nothing here ever blocks a publish.
 */
final class StudioCheckSurface implements StaffSurface
{
    public const SURFACE_ID = 'studio.check';

    public const EVENT = 'studio:check.state';

    /** @mago-ignore analysis:non-existent-class-like */
    public function __construct(
        private readonly PublishChecks $checks,
        private readonly DatabaseInterface $db,
        private readonly SiteLayers $layers,
        private readonly SkinEditor $skins,
        private readonly SectionRegistry $sections,
        private readonly SlugMap $slugs,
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
            // `checks`: only these keys. The publish dialog asks for the checks named like the layers it lists.
            ->register(ActionDescriptor::make('state')->handler(fn(PageContext $ctx) => $this->state(
                'ok',
                self::keys($ctx->input('checks', [])),
            )))
            ->register(ActionDescriptor::make('fix')->handler(fn(PageContext $ctx) => $this->fix($ctx)));
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        return null;
    }

    /**
     * Issues plus, for each, the page it is on and that page's address (to go there).
     *
     * @param list<string> $only
     */
    private function state(string $status = 'ok', array $only = []): ActionResult
    {
        $context = $this->context();
        $pages = [];

        foreach ($context->pages as $page) {
            $slug = $page['doc']['meta']['slug'] ?? null; // @mago-expect analysis:mixed-assignment — untyped JSON
            $pages[$page['id']] = [
                'where' => $page['name'],
                'url' => is_string($slug) && $slug !== '' ? ( $slug === 'home' ? '/' : '/' . $slug ) : '',
            ];
        }

        $issues = array_map(
            static fn(array $issue): array => $issue + ( $pages[$issue['page']] ?? ['where' => '', 'url' => ''] ),
            $this->checks->run($context, static fn(string $key, array $params): string => __($key, $params), $only),
        );

        return ActionResult::make()->event(self::EVENT, ['status' => $status, 'issues' => $issues]);
    }

    private function fix(PageContext $context): ActionResult
    {
        $check = $this->checks->get((string) $context->input('check', ''));
        $data = $context->input('data', []); // @mago-expect analysis:mixed-assignment — request input is untyped

        if (!$check instanceof FixablePublishCheck || !$context->can($check->right())) {
            return ActionResult::make()
                ->event(self::EVENT, ['status' => 'forbidden'])
                ->toast(__('studio-versions.check.fix_forbidden'), 'error');
        }

        try {
            $fixed = $check->fix(is_array($data) ? $data : []);
        } catch (\Throwable $e) {
            logs('sections')->warning('studio.check_fix_failed', [
                'check' => $check->key(),
                'error' => $e->getMessage(),
            ]);
            $fixed = false;
        }

        return $fixed
            ? $this->state('fixed')->toast(__('studio-versions.check.fixed'), 'success')
            : $this->state('stale')->toast(__('studio-versions.check.fix_failed'), 'error');
    }

    /** @return list<string> */
    private static function keys(mixed $input): array
    {
        return array_values(array_filter(is_array($input) ? $input : [], is_string(...)));
    }

    private function context(): CheckContext
    {
        $pages = [];
        $slugs = array_map('strval', array_keys($this->slugs->map()));

        foreach (PageDocuments::of($this->db, 'draft') as $id => $page) {
            $pages[] = ['id' => (int) $id, 'name' => $page['name'], 'doc' => $page['doc']];
            $slug = $page['doc']['meta']['slug'] ?? null; // @mago-expect analysis:mixed-assignment — untyped JSON

            if (is_string($slug) && $slug !== '') {
                $slugs[] = $slug;
            }
        }

        $theme = $this->layers->get('theme')['draft'];
        /** @var array<string, mixed> $values */
        $values = is_array($theme) ? $this->skins->valuesOf($theme) : [];
        $public = rtrim(public_path(), '/');

        return new CheckContext(
            $pages,
            $values,
            $this->sections,
            SitePaths::routes(router()->getRoutes(), $slugs, $public),
            SitePaths::files($public, request()->getHost()),
        );
    }
}
