<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Structure\Handlers;

use Flute\Admin\Packages\Footer\Support\BustsFooterCache;
use Flute\Admin\Packages\Navigation\Support\ClearsNavbarCache;
use Flute\Admin\Packages\Navigation\Support\SyncsNavbarRoles;
use Flute\Admin\Packages\Structure\Pages\StructurePage;
use Flute\Admin\Packages\Structure\Support\StructureEditor;
use Flute\Admin\Packages\Structure\Support\StructureInput;
use Flute\Admin\Support\ContentAuditRecorder;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Authorization\AdminAuthorization;
use Flute\Core\Database\Entities\FooterItem;
use Flute\Core\Database\Entities\FooterSocial;
use Flute\Core\Database\Entities\NavbarItem;
use Flute\Core\Localization\LocaleText;

/**
 * Saves a zone tab from the page save bar: a known id missing from the tree was deleted in the browser; unknown ids survive.
 * Posted: `tree` JSON `[{id, children}]` (record id "12" or browser row "n3"), `known` ids, row fields `i<key>_*`;
 * footer tabs add `socials`, `sknown` and `s<key>_*`.
 *
 * Everything is validated before anything is written; writes pass the same per-record gates.
 */
final class SaveStructureAction
{
    use BustsFooterCache;
    use ClearsNavbarCache;
    use SyncsNavbarRoles;

    /** @var list<int> */
    private array $touched = [];

    private string $zone = StructurePage::ZONE_NAV;

    private PageContext $ctx;

    private StructureInput $input;

    private ContentAuditRecorder $audit;

    public function __construct()
    {
        $this->audit = new ContentAuditRecorder();
    }

    public function __invoke(PageContext $ctx): ActionResult
    {
        $this->ctx = $ctx;
        $this->zone = (string) $ctx->input('zone');
        $this->input = new StructureInput($ctx, $this->zone);
        $tree = json_decode((string) $ctx->input('tree', ''), true);

        if (!StructurePage::isZone($this->zone) || !is_array($tree)) {
            return ActionResult::make()->toast(__('admin-structure.messages.invalid'), 'error');
        }

        if (!$ctx->can(StructurePage::zonePermission($this->zone))) {
            return ActionResult::make()->toast(__('def.access_denied'), 'error');
        }

        $nav = $this->zone === StructurePage::ZONE_NAV;
        $nodes = StructureInput::normalize($tree, 1, $nav ? StructureEditor::NAV_LEVELS : StructureEditor::FOOT_LEVELS);
        $socials = $nav ? [] : $this->input->keys('socials');
        $errors = $this->input->errors($nodes, $socials);

        // The save bar counts the marked fields itself: a toast on top of it would cover its Save button.
        if ($errors !== []) {
            return ActionResult::make()->validationErrors($errors);
        }

        if ($nav && $this->leavesLockedParent($nodes)) {
            return ActionResult::make()->toast(__('admin-navigation.messages.parent_locked'), 'error');
        }

        [$doomed, $kept] = $this->dropped($nodes);
        $moved = $nav ? StructureInput::tooDeep($nodes, $kept, StructureEditor::NAV_LEVELS) : null;
        if ($moved !== null) {
            return ActionResult::make()->toast(__('admin-navigation.messages.too_deep', [
                'item' => LocaleText::pick(LocaleText::toMap($this->input->find($moved)->title ?? '')),
                'levels' => StructureEditor::NAV_LEVELS,
            ]), 'error');
        }
        $order = self::order($nodes, $kept);
        $this->apply($nodes, $order);
        foreach ($kept as $id => $item) {
            if ($item->position !== $order['#' . $id]) {
                $item->position = $order['#' . $id];
                $item->saveOrFail();
            }
        }
        $this->deleteMissing($doomed);

        if (!$nav) {
            $this->saveSocials($socials, $this->input->ids('sknown'));
        }

        orm()->getHeap()->clean();
        $nav ? $this->clearNavbarCache() : $this->bustFooterCache();

        $nav ? $this->audit->navigationReordered($this->touched) : $this->audit->footerReordered($this->touched);

        $form = StructureEditor::formId($this->zone);

        return ActionResult::make()
            ->toast(
                $kept !== []
                    ? __('admin-navigation.messages.delete_locked', ['items' => implode(', ', array_map(
                        static fn(NavbarItem $item): string => LocaleText::pick(LocaleText::toMap($item->title)),
                        array_values($kept),
                    ))])
                    : __('admin-structure.messages.saved'),
                $kept !== [] ? 'warning' : 'success',
            )
            ->markClean($form)
            ->reload($form)
            ->withDedicatedAudit();
    }

    /**
     * @param list<array{key: string, parent: ?string}> $nodes
     * @param array<string, int> $order
     */
    private function apply(array $nodes, array $order): void
    {
        $nav = $this->zone === StructurePage::ZONE_NAV;
        $ability = $nav ? 'navigation.' : 'footer.';
        $fallback = $nav ? 'admin.navigation' : 'admin.footer';
        /** @var array<string, NavbarItem|FooterItem> $saved */
        $saved = [];

        foreach ($nodes as $node) {
            $p = 'i' . $node['key'] . '_';
            $existing = ctype_digit($node['key']) ? $this->input->find((int) $node['key']) : null;
            $item = $existing ?? ( $nav ? new NavbarItem() : new FooterItem() );
            $parentKey = $node['parent'] ?? '';

            if ($existing === null) {
                $item->title = '';
            }

            $this->authorize($item, $ability . ( $existing === null ? 'create' : 'update' ), $fallback);

            $item->title = LocaleText::encode(LocaleText::merge($item->title, $this->ctx->input($p . 'title', '')));
            $item->url = $this->input->nullable($p . 'url');
            $item->icon = $this->input->nullable($p . 'icon');
            $item->new_tab = filter_var($this->ctx->input($p . 'new_tab', false), FILTER_VALIDATE_BOOL);
            $item->position = $order[$node['key']];

            $parent = $saved[$parentKey] ?? null;

            if ($item instanceof NavbarItem) {
                $item->parent = $parent instanceof NavbarItem ? $parent : null;
                $this->applyNavbarFields($item, $p);
                $item->saveOrFail();
                $this->syncNavbarRoles($item, $this->ctx->input($p . 'roles', []));
                $item->saveOrFail();
            } else {
                $item->parent = $parent instanceof FooterItem ? $parent : null;
                $item->saveOrFail();
            }

            if ($existing === null) {
                $item instanceof NavbarItem
                    ? $this->audit->navigation('admin.navigation.created', $item)
                    : $this->audit->footerItem('admin.footer_item.created', $item);
            }

            $saved[$node['key']] = $item;
            $this->touched[] = $item->id;
        }
    }

    private function applyNavbarFields(NavbarItem $item, string $p): void
    {
        $description = LocaleText::encode(LocaleText::merge(
            $item->description ?? '',
            $this->ctx->input($p . 'description', ''),
        ));
        $audience = (string) $this->ctx->input($p . 'audience', 'all');
        $visibility = (string) $this->ctx->input($p . 'visibility', 'all');

        $item->description = $description === '' ? null : $description;
        $item->visibility = in_array($visibility, ['all', 'desktop', 'mobile'], true) ? $visibility : 'all';
        $item->visibleOnlyForGuests = $audience === 'guests';
        $item->visibleOnlyForLoggedIn = $audience === 'logged_in';
    }

    /**
     * Known rows the tree dropped, split before anything is written. A menu item gated above the actor (itself or
     * through a parent) stays, and so does every ancestor it hangs under: deleting either would lift it out to everyone.
     *
     * @param list<array{key: string, parent: ?string}> $nodes
     * @return array{0: array<int, NavbarItem|FooterItem>, 1: array<int, NavbarItem>} rows to delete, rows kept
     */
    private function dropped(array $nodes): array
    {
        $nav = $this->zone === StructurePage::ZONE_NAV;
        $posted = array_map('intval', array_filter(array_column($nodes, 'key'), 'ctype_digit'));
        $doomed = [];
        $kept = [];

        foreach (array_diff($this->input->ids('known'), $posted) as $id) {
            $item = $this->input->find($id);

            if ($item instanceof NavbarItem && $this->widensNavbarAudience($item, [])) {
                $kept[$id] = $item;
            } elseif ($item !== null) {
                $this->authorize(
                    $item,
                    $nav ? 'navigation.delete' : 'footer.delete',
                    $nav ? 'admin.navigation' : 'admin.footer',
                );
                $doomed[$id] = $item;
            }
        }

        foreach ($kept as $item) {
            for ($node = $item->parent, $depth = 0; $node !== null && $depth < 64; $node = $node->parent, $depth++) {
                if (isset($doomed[$node->id])) {
                    $kept[$node->id] = $node;
                    unset($doomed[$node->id]);
                }
            }
        }

        return [$doomed, $kept];
    }

    /**
     * Positions 1..n on every level: posted rows in posted order, a kept row back at its old place among them.
     *
     * @param list<array{key: string, parent: ?string}> $nodes
     * @param array<int, NavbarItem> $kept
     * @return array<string, int> by node key, and by `#id` for a kept row
     */
    private static function order(array $nodes, array $kept): array
    {
        $levels = [];
        foreach ($nodes as $node) {
            $levels[$node['parent'] ?? ''][] = $node['key'];
        }

        uasort($kept, static fn(NavbarItem $a, NavbarItem $b): int => $a->position <=> $b->position);
        foreach ($kept as $id => $item) {
            $level = $item->parent === null ? '' : (string) $item->parent->id;
            $levels[$level] ??= [];
            array_splice($levels[$level], max(0, min($item->position - 1, count($levels[$level]))), 0, ['#' . $id]);
        }

        $order = [];
        foreach ($levels as $keys) {
            foreach ($keys as $i => $key) {
                $order[$key] = $i + 1;
            }
        }

        return $order;
    }

    /**
     * Deletes children before parents so no row points at a gone one.
     *
     * @param array<int, NavbarItem|FooterItem> $pending
     */
    private function deleteMissing(array $pending): void
    {
        // ponytail: O(n²) leaf-first sweep; menus hold dozens of rows, not thousands.
        while ($pending !== []) {
            $parents = [];
            foreach ($pending as $item) {
                if ($item->parent !== null) {
                    $parents[$item->parent->id] = true;
                }
            }

            $progress = false;
            foreach ($pending as $id => $item) {
                if (isset($parents[$id])) {
                    continue;
                }

                if ($item instanceof NavbarItem) {
                    $this->audit->navigation('admin.navigation.deleted', $item);
                    $item->clearRoles();
                    $item->saveOrFail();
                } else {
                    $this->audit->footerItem('admin.footer_item.deleted', $item);
                }

                $item->delete();
                unset($pending[$id]);
                $progress = true;
            }

            if (!$progress) {
                break;
            }
        }
    }

    /**
     * @param list<string> $keys
     * @param list<int> $known
     */
    private function saveSocials(array $keys, array $known): void
    {
        $kept = [];

        foreach ($keys as $position => $key) {
            $p = 's' . $key . '_';
            $existing = ctype_digit($key) ? $this->input->social((int) $key) : null;
            $created = $existing === null;
            $social = $existing ?? new FooterSocial();

            if ($created) {
                $social->name = '';
            }

            $this->authorize($social, $created ? 'footer.create' : 'footer.update', 'admin.footer');

            $social->name = LocaleText::encode(LocaleText::merge($social->name, $this->ctx->input($p . 'name', '')));
            $social->url = trim((string) $this->ctx->input($p . 'url', ''));
            $social->icon = trim((string) $this->ctx->input($p . 'icon', ''));
            $social->position = $position;
            $social->saveOrFail();

            if ($created) {
                $this->audit->footerSocial('admin.footer_social.created', $social);
            }

            $kept[] = $social->id;
        }

        foreach (array_diff($known, $kept) as $id) {
            $social = $this->input->social($id);

            if ($social !== null) {
                $this->authorize($social, 'footer.delete', 'admin.footer');
                $this->audit->footerSocial('admin.footer_social.deleted', $social);
                $social->delete();
            }
        }
    }

    private function authorize(object $record, string $ability, string $fallback): void
    {
        app(AdminAuthorization::class)->authorizeRecord($record, $ability, $fallback); // @mago-expect analysis:mixed-method-access — container lookup is untyped
    }

    /** @param list<array{key: string, parent: ?string}> $nodes */
    private function leavesLockedParent(array $nodes): bool
    {
        $parents = array_column($nodes, 'parent', 'key');

        foreach ($nodes as $node) {
            $item = ctype_digit($node['key']) ? $this->input->find((int) $node['key']) : null;
            if (!$item instanceof NavbarItem) {
                continue;
            }

            $chain = [];
            for (
                $key = $node['parent'], $depth = 0;
                $key !== null && $key !== '' && $depth < 64;
                $key = $parents[$key] ?? null, $depth++
            ) {
                if (ctype_digit($key)) {
                    $chain[] = (int) $key;
                }
            }

            if ($this->widensNavbarAudience($item->parent, $chain)) {
                return true;
            }
        }

        return false;
    }
}
