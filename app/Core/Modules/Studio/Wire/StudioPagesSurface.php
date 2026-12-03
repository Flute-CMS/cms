<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Wire;

use Flute\Admin\Packages\Pages\Support\SitePages;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Document\PageSeo;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Services\ReservedSlugRegistry;
use Flute\Core\Modules\Sections\Services\SectionPageService;
use Flute\Core\Modules\Sections\Services\SlugMap;
use Flute\Core\Modules\Studio\Content\ContentEditor;
use Flute\Core\Modules\Studio\Content\EditTarget;
use Flute\Core\Modules\Studio\Content\PageAudit;
use Flute\Core\Modules\Studio\Content\PageMeta;
use Flute\Core\Modules\Studio\Content\SiteInventory;
use Flute\Core\Wire\Contracts\StaffSurface;

/**
 * The editor's pages: the list, a new page with its address, the address check as it is typed, the settings
 * dialog's values and deleting a page. Every refusal names what happened in the page's own words.
 */
final class StudioPagesSurface implements StaffSurface
{
    public const SURFACE_ID = 'studio.pages';

    public const EVENT_STATE = 'studio:pages.state';

    public function __construct(
        private readonly SiteInventory $inventory,
        private readonly SectionPageService $pages,
        private readonly ContentEditor $editor,
        private readonly SlugMap $slugs,
        private readonly ReservedSlugRegistry $reserved,
        private readonly SitePages $sitePages,
    ) {
    }

    /**
     * @param array<array-key, array<string, mixed>> $documents SiteInventory::documents()
     * @param \Closure(string): bool $shadowed whether a section of the site answers that address first (`shadowed(...)`)
     * @return list<array{id: int, name: string, url: string, published: bool, edited: bool, home: bool, current: bool, shadowed: bool}>
     */
    public static function rows(array $documents, int $current, \Closure $shadowed): array
    {
        $rows = [];
        foreach ($documents as $document) {
            $slug = $document['slug'] ?? $document['draft_slug'] ?? null;
            $id = (int) ( $document['id'] ?? 0 );
            $rows[] = [
                'id' => $id,
                // The draft's title is what the editor shows as the page name; the column may lag behind it.
                'name' => (string) ( $document['title'] ?? '' ?: $document['name'] ?? '' ),
                'url' => is_string($slug) ? self::url($slug) : '',
                'published' => (bool) ( $document['has_published'] ?? false ),
                'edited' => (bool) ( $document['edited'] ?? false ),
                'home' => $slug === PageAudit::HOME_SLUG,
                'current' => $id === $current,
                'shadowed' => is_string($slug) && $shadowed($slug),
            ];
        }
        usort(
            $rows,
            static fn(array $a, array $b): int => $b['home'] <=> $a['home'] ?: strnatcasecmp($a['name'], $b['name']),
        );

        return $rows;
    }

    /** A route of the site answers this address before the page does: visitors never see the page there. */
    public static function shadowed(string $slug): bool
    {
        return $slug !== '' && $slug !== PageAudit::HOME_SLUG && app(ReservedSlugRegistry::class)->isReserved($slug);
    }

    private static function url(string $slug): string
    {
        return match ($slug) {
            '' => '',
            PageAudit::HOME_SLUG => '/',
            default => '/' . $slug,
        };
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
            ->register(ActionDescriptor::make('list')
                ->readOnly()
                ->authorize(EditTarget::PERMISSION)
                ->handler(fn() => $this->emit([
                    'status' => 'ok',
                    'pages' => $this->list(),
                    'limits' => self::limits(),
                ])))
            ->register(ActionDescriptor::make('check')
                ->readOnly()
                ->authorize(EditTarget::PERMISSION)
                ->handler(fn(PageContext $ctx) => $this->check($ctx)))
            ->register(ActionDescriptor::make('settings')
                ->readOnly()
                ->authorize(EditTarget::PERMISSION)
                ->handler(fn(PageContext $ctx) => $this->settings($ctx)))
            ->register(ActionDescriptor::make('create')
                ->authorize(EditTarget::PERMISSION)
                ->handler(fn(PageContext $ctx) => $this->create($ctx)))
            ->register(ActionDescriptor::make('delete')
                ->authorize(EditTarget::PERMISSION)
                ->handler(fn(PageContext $ctx) => $this->delete($ctx)));
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        return null;
    }

    /** @return array{name: int, seo_title: int, seo_title_advised: int, description: int, description_advised: int} */
    private static function limits(): array
    {
        return [
            'name' => DocumentNormalizer::TITLE_MAX,
            'seo_title' => PageSeo::TITLE_MAX,
            'seo_title_advised' => PageSeo::TITLE_ADVISED,
            'description' => PageSeo::DESCRIPTION_MAX,
            'description_advised' => PageSeo::DESCRIPTION_ADVISED,
        ];
    }

    private function check(PageContext $context): ActionResult
    {
        $slug = PageMeta::slug($this->text($context, 'slug'));
        $refusal = $this->refusal($slug, $this->pageId($context));

        return $this->emit([
            'status' => 'address',
            'slug' => $slug,
            'free' => $refusal === null,
            'message' => $refusal ?? '',
        ]);
    }

    /** Why this address cannot be given to the page `$own` (0 = a new page), or null when it can. */
    private function refusal(string $slug, int $own): ?string
    {
        if ($slug === '') {
            return __('studio-editor.pages.errors.slug_empty');
        }
        if (preg_match(PageMeta::SLUG, $slug) !== 1) {
            return __('studio-editor.pages.errors.slug');
        }
        $owner = $this->slugs->resolve($slug) ?? $this->slugs->draftOnly($slug);
        if ($owner !== null && $owner !== $own) {
            $name = EditTarget::of($owner)?->name() ?? '';

            return (
                $name === ''
                    ? __('studio-editor.pages.errors.taken')
                    : __('studio-editor.pages.errors.taken_by', ['name' => $name])
            );
        }
        if ($owner === null && $this->reserved->isReserved($slug)) {
            return __('studio-editor.pages.errors.reserved');
        }

        return null;
    }

    private function settings(PageContext $context): ActionResult
    {
        $target = EditTarget::of($this->pageId($context));

        if ($target === null) {
            return $this->failure('gone', __('studio-editor.pages.errors.gone'));
        }

        $meta = is_array($target->draft()['meta'] ?? null) ? $target->draft()['meta'] : [];
        $seo = PageSeo::clean($meta['seo'] ?? []);
        $slug = is_string($meta['slug'] ?? null) ? $meta['slug'] : '';

        return $this->emit([
            'status' => 'settings',
            'values' => [
                'title' => $target->name(),
                'slug' => $slug,
                'seo_title' => $seo['title'] ?? '',
                'description' => $seo['description'],
                'noindex' => isset($seo['noindex']),
                'image' => $seo['image'] ?? '',
            ],
            'home' => $slug === PageAudit::HOME_SLUG,
            'published' => $target->isPublished(),
            'site' => transConfig('app.name'),
            'template' => (string) config('app.title_template', ':title — :site'),
            'limits' => self::limits(),
        ]);
    }

    private function create(PageContext $context): ActionResult
    {
        $name = trim($this->text($context, 'name'));
        $slug = PageMeta::slug($this->text($context, 'slug'));

        if ($name === '') {
            return $this->invalid('name', __('studio-editor.pages.errors.name'));
        }
        $refusal = $this->refusal($slug, 0);
        if ($refusal !== null) {
            return $this->invalid('slug', $refusal);
        }

        $page = $this->pages->create($name);
        $target = EditTarget::of($page->id);

        try {
            if ($target === null) {
                throw SectionDocumentException::of(['page' => 'missing']);
            }
            $this->editor->apply($target, 'meta', ['title' => $name, 'slug' => $slug], $target->revision());
        } catch (\Throwable $e) {
            $page->delete();

            if (!$e instanceof SectionDocumentException) {
                throw $e;
            }

            return ( $e->errors['meta.slug'] ?? null ) === null
                ? $this->failure('failed', __('studio-editor.pages.errors.create_failed'))
                : $this->invalid('slug', $this->refusal($slug, 0) ?? __('studio-editor.pages.errors.slug'));
        } finally {
            $this->slugs->invalidate();
        }

        return $this->emit([
            'status' => 'created',
            'id' => $page->id,
            'url' => self::url($slug),
            'pages' => $this->list(),
        ]);
    }

    /** A published page goes off the live site too, so that takes the publish right as well. */
    private function delete(PageContext $context): ActionResult
    {
        $target = EditTarget::of($this->pageId($context));

        if ($target === null) {
            return $this->failure('gone', __('studio-editor.pages.errors.gone'));
        }
        $page = $target->page();
        if ($page->slug === ReservedSlugRegistry::HOME || PageMeta::slugOf($page->draft) === PageAudit::HOME_SLUG) {
            return $this->failure('home', __('studio-editor.pages.errors.home'));
        }
        if ($target->isPublished() && !$context->can(StudioSiteSurface::PUBLISH)) {
            return $this->failure('forbidden', __('studio-editor.pages.errors.delete_forbidden'));
        }

        $name = $target->name();
        $seen = $context->input('revision'); // @mago-expect analysis:mixed-assignment — request input is untyped
        if (!is_numeric($seen) || !$this->sitePages->delete($page->id, (int) $seen)) {
            return $this->failure('stale', __('studio-editor.pages.errors.delete_stale'));
        }

        return $this->emit(['status' => 'deleted', 'id' => $page->id, 'name' => $name]);
    }

    /** @return list<array{id: int, name: string, url: string, published: bool, edited: bool, home: bool}> */
    private function list(): array
    {
        return array_map(
            static function (array $row): array {
                unset($row['current']);

                return $row;
            },
            self::rows($this->inventory->documents(), 0, self::shadowed(...)),
        );
    }

    private function pageId(PageContext $context): int
    {
        $id = $context->input('page', 0); // @mago-expect analysis:mixed-assignment — request input is untyped

        return is_numeric($id) ? (int) $id : 0;
    }

    private function text(PageContext $context, string $key): string
    {
        $value = $context->input($key, ''); // @mago-expect analysis:mixed-assignment — request input is untyped

        return is_string($value) ? $value : '';
    }

    private function emit(array $payload): ActionResult
    {
        return ActionResult::make()->event(self::EVENT_STATE, $payload);
    }

    /** Shown under the field, so no toast repeats it. */
    private function invalid(string $field, string $message): ActionResult
    {
        return $this->emit([
            'status' => 'invalid',
            'field' => $field,
            'message' => $message,
        ]);
    }

    private function failure(string $status, string $message): ActionResult
    {
        return ActionResult::make()
            ->toast($message, 'error')
            ->event(self::EVENT_STATE, ['status' => $status, 'message' => $message]);
    }
}
