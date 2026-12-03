<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Wire;

use Cycle\Database\Injection\Fragment;
use Cycle\Database\Injection\Parameter;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Modules\Studio\Pickers\PickerCatalog;
use Flute\Core\Wire\Contracts\StaffSurface;

/**
 * Data behind the Studio pickers (icons, links, servers) and the page switcher, open to any Studio editor.
 * Images are picked in the shared media library.
 */
final class StudioPickersSurface implements StaffSurface
{
    public const SURFACE_ID = 'studio.pickers';

    public const EVENT = 'studio:pickers.result';

    public const EDITORS = ['sections.edit', 'sections.theme'];

    public function __construct(
        private readonly PickerCatalog $catalog,
    ) {
    }

    public function id(): string
    {
        return self::SURFACE_ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can(self::EDITORS[0]) || $context->can(self::EDITORS[1]);
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return (new ActionRegistry())
            ->register(ActionDescriptor::make('icons')
                ->readOnly()
                ->handler(fn(PageContext $ctx) => $this->emit('icons', $this->catalog->icons($this->text($ctx, 'q')))))
            ->register(ActionDescriptor::make('links')
                ->readOnly()
                ->handler(fn(PageContext $ctx) => $this->emit('links', [
                    'groups' => PickerCatalog::links(self::pages(), self::menu(), $this->text($ctx, 'q')),
                ])))
            ->register(ActionDescriptor::make('servers')
                ->readOnly()
                ->handler(fn(PageContext $ctx) => $this->emit('servers', [
                    'items' => self::servers($this->text($ctx, 'q')),
                ])));
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        return null;
    }

    private function emit(string $kind, array $payload): ActionResult
    {
        return ActionResult::make()->event(self::EVENT, ['kind' => $kind] + $payload);
    }

    /**
     * Names and addresses only: a page's documents are read just for one never published (its slug lives in the draft).
     *
     * @return list<array{label: string, url: string}>
     *
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-assignment,invalid-iterator
     */
    private static function pages(): array
    {
        $out = [['label' => __('studio.pickers.home'), 'url' => '/']];
        $rows = db()
            ->select(['id', 'name', 'slug', new Fragment('published IS NULL AS fresh')])
            ->from('section_pages')
            ->orderBy('name')
            ->fetchAll();
        $fresh = array_column(array_filter($rows, static fn(array $row): bool => (bool) $row['fresh']), 'id');
        $drafts = $fresh === []
            ? []
            : array_column(
                db()
                    ->select(['id', 'draft'])
                    ->from('section_pages')
                    ->where('id', 'IN', new Parameter($fresh))
                    ->fetchAll(),
                'draft',
                'id',
            );

        foreach ($rows as $row) {
            $name = is_string($row['name'] ?? null) ? $row['name'] : '';
            $slug = is_string($row['slug'] ?? null) ? $row['slug'] : null;

            // `/home` only redirects to `/`, which heads the list already.
            if (!(bool) ( $row['fresh'] ?? true )) {
                if ($slug !== null && $slug !== 'home') {
                    $out[] = ['label' => $name, 'url' => '/' . $slug];
                }

                continue;
            }

            // Never published yet (a new page, a starter's page): Studio opens its draft (SlugMap::draftOnly).
            $stored = $drafts[$row['id']] ?? null;
            $draft = is_string($stored) ? json_decode($stored, true) : null;

            if (is_string($draft['meta']['slug'] ?? null)) {
                $out[] = ['label' => $name, 'url' => '/' . $draft['meta']['slug']];
            }
        }

        return $out;
    }

    /** @return list<array{label: string, url: string}> */
    private static function menu(): array
    {
        $out = [];
        $site = rtrim((string) url('/'), '/');
        $walk = static function (array $items) use (&$walk, &$out, $site): void {
            // @mago-expect analysis:mixed-assignment — navbar items are plain arrays
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }

                $url = (string) ( $item['url'] ?? '' );
                // The menu stores this site's pages as absolute URLs; a path keeps them portable.
                $url = $site !== '' && str_starts_with($url, $site . '/') ? substr($url, strlen($site)) : $url;
                $out[] = ['label' => transValue((string) ( $item['title'] ?? '' )), 'url' => $url];
                $walk(is_array($item['children'] ?? null) ? $item['children'] : []);
            }
        };

        $walk(navbar()->all(true));

        return $out;
    }

    /** @return list<array{id: int, name: string}> */
    private static function servers(string $query): array
    {
        $query = mb_strtolower($query);
        $out = [];

        // @mago-expect analysis:mixed-assignment — Cycle fetchAll returns mixed
        foreach (Server::query()->orderBy('name')->fetchAll() as $server) {
            if ($server instanceof Server && ( $query === '' || str_contains(mb_strtolower($server->name), $query) )) {
                $out[] = ['id' => $server->id, 'name' => $server->name];
            }
        }

        return $out;
    }

    private function text(PageContext $context, string $key): string
    {
        $value = $context->input($key, ''); // @mago-expect analysis:mixed-assignment — request input is untyped

        return is_scalar($value) ? mb_substr(trim((string) $value), 0, 80) : '';
    }
}
