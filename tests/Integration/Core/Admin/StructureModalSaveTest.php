<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Flute\Admin\Packages\Footer\Handlers\SaveFooterSocialAction;
use Flute\Admin\Packages\Navigation\Handlers\SaveNavigationItemAction;
use Flute\Admin\Packages\Structure\Handlers\SaveStructureAction;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\FooterSocial;
use Flute\Core\Database\Entities\NavbarItem;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Services\FooterSocialService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class StructureModalSaveTest extends IntegrationTestCase
{
    /** @var list<FooterSocial|NavbarItem|Role|User> */
    private array $made = [];

    protected static function ownedTables(): array
    {
        return ['audit_logs'];
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->made) as $row) {
            $fresh = $row::query()->where('id', $row->id)->fetchOne();
            if ($fresh instanceof NavbarItem) {
                $fresh->clearRoles();
                $fresh->save();
            }
            $fresh?->delete();
        }
        parent::tearDown();
    }

    public function test_an_editor_below_a_gating_role_keeps_it_on_the_item(): void
    {
        $this->bootApp('/admin');
        $high = $this->role('high', 1000, []);
        $this->actAs($this->role('editor', 10, ['admin', 'admin.navigation']));

        $item = $this->item('Gated');
        $item->addRole($high);
        $item->saveOrFail();
        orm()->getHeap()->clean();

        ( new SaveNavigationItemAction() )($this->ctx(['id' => (string) $item->id, 'title' => 'Gated', 'roles' => []]));

        orm()->getHeap()->clean();
        $roles = array_map(static fn(Role $r): int => $r->id, NavbarItem::findByPK($item->id)->roles);
        self::assertSame([$high->id], $roles);
    }

    public function test_an_editor_below_a_gating_role_cannot_add_a_low_role_to_the_item(): void
    {
        $this->bootApp('/admin');
        $high = $this->role('high', 1000, []);
        $editor = $this->role('editor', 10, ['admin', 'admin.navigation']);
        $this->actAs($editor);

        $item = $this->item('Gated');
        $item->addRole($high);
        $item->saveOrFail();
        orm()->getHeap()->clean();

        ( new SaveNavigationItemAction() )($this->ctx([
            'id' => (string) $item->id,
            'title' => 'Renamed',
            'roles' => [(string) $high->id, (string) $editor->id],
        ]));

        orm()->getHeap()->clean();
        $saved = NavbarItem::findByPK($item->id);
        self::assertSame('Renamed', $saved->title);
        self::assertSame([$high->id], array_map(static fn(Role $r): int => $r->id, $saved->roles));
    }

    public function test_an_editor_below_a_gated_parent_cannot_move_its_child_out(): void
    {
        $this->bootApp('/admin');
        $high = $this->role('high', 1000, []);
        $this->actAs($this->role('editor', 10, ['admin', 'admin.navigation']));

        $parent = $this->item('Tools');
        $parent->addRole($high);
        $parent->saveOrFail();
        $child = $this->item('Panel');
        $child->parent = $parent;
        $child->saveOrFail();
        orm()->getHeap()->clean();

        ( new SaveNavigationItemAction() )($this->ctx([
            'id' => (string) $child->id,
            'title' => 'Panel',
            'parent_id' => '',
        ]));
        orm()->getHeap()->clean();
        self::assertSame($parent->id, NavbarItem::findByPK($child->id)?->parent?->id, 'the item form');

        $result = ( new SaveStructureAction() )($this->ctx([
            'zone' => 'nav',
            'tree' => json_encode([
                ['id' => (string) $parent->id, 'children' => []],
                ['id' => (string) $child->id, 'children' => []],
            ]),
            'known' => $parent->id . ',' . $child->id,
            'i' . $parent->id . '_title' => 'Tools',
            'i' . $child->id . '_title' => 'Panel',
        ]));
        self::assertFalse($result->isOk());
        orm()->getHeap()->clean();
        self::assertSame($parent->id, NavbarItem::findByPK($child->id)?->parent?->id, 'the structure save');

        ( new SaveNavigationItemAction() )($this->ctx([
            'id' => (string) $child->id,
            'title' => 'Panel renamed',
            'parent_id' => (string) $parent->id,
        ]));
        orm()->getHeap()->clean();
        self::assertSame('Panel renamed', NavbarItem::findByPK($child->id)?->title, 'staying put is still an edit');

        $sibling = $this->item('Sibling');
        $sibling->parent = NavbarItem::findByPK($parent->id);
        $sibling->saveOrFail();
        orm()->getHeap()->clean();
        $result = ( new SaveStructureAction() )($this->ctx([
            'zone' => 'nav',
            'tree' => json_encode([[
                'id' => (string) $parent->id,
                'children' => [[
                    'id' => (string) $sibling->id,
                    'children' => [['id' => (string) $child->id, 'children' => []]],
                ]],
            ]]),
            'known' => implode(',', [$parent->id, $sibling->id, $child->id]),
            'i' . $parent->id . '_title' => 'Tools',
            'i' . $sibling->id . '_title' => 'Sibling',
            'i' . $child->id . '_title' => 'Panel',
        ]));
        self::assertTrue($result->isOk(), 'a move inside the gated subtree');
        orm()->getHeap()->clean();
        self::assertSame($sibling->id, NavbarItem::findByPK($child->id)?->parent?->id);
    }

    public function test_an_editor_below_a_gated_parent_cannot_delete_it_and_lift_its_child(): void
    {
        $this->bootApp('/admin');
        $high = $this->role('high', 1000, []);
        $this->actAs($this->role('editor', 10, ['admin', 'admin.navigation']));

        $parent = $this->item('Tools');
        $parent->addRole($high);
        $parent->saveOrFail();
        $child = $this->item('Panel');
        $child->parent = $parent;
        $child->saveOrFail();
        $plain = $this->item('Plain');
        orm()->getHeap()->clean();

        $result = ( new SaveStructureAction() )($this->ctx([
            'zone' => 'nav',
            'tree' => json_encode([]),
            'known' => $parent->id . ',' . $child->id . ',' . $plain->id,
        ]));

        self::assertTrue($result->isOk());
        orm()->getHeap()->clean();
        self::assertNull(NavbarItem::findByPK($plain->id), 'the rest of the save went through');
        self::assertNotNull(NavbarItem::findByPK($parent->id));
        self::assertSame($parent->id, NavbarItem::findByPK($child->id)?->parent?->id);
    }

    public function test_an_open_parent_of_a_kept_item_is_kept_with_it(): void
    {
        $this->bootApp('/admin');
        $high = $this->role('high', 1000, []);
        $this->actAs($this->role('editor', 10, ['admin', 'admin.navigation']));

        $parent = $this->item('Open');
        $child = $this->item('Gated');
        $child->parent = $parent;
        $child->addRole($high);
        $child->saveOrFail();
        orm()->getHeap()->clean();

        $result = ( new SaveStructureAction() )($this->ctx([
            'zone' => 'nav',
            'tree' => json_encode([]),
            'known' => $parent->id . ',' . $child->id,
        ]));

        self::assertTrue($result->isOk());
        $toast = (string) json_encode($result->operations(), JSON_UNESCAPED_UNICODE);
        self::assertStringContainsString('phpunit Open', $toast);
        self::assertStringContainsString('phpunit Gated', $toast);
        orm()->getHeap()->clean();
        self::assertNotNull(NavbarItem::findByPK($parent->id));
        self::assertSame($parent->id, NavbarItem::findByPK($child->id)?->parent?->id);
    }

    public function test_a_move_that_puts_a_kept_branch_past_the_depth_limit_is_refused_by_name(): void
    {
        $this->bootApp('/admin');
        $high = $this->role('high', 1000, []);
        $this->actAs($this->role('editor', 10, ['admin', 'admin.navigation']));

        $root = $this->item('N');
        $moved = $this->item('A');
        $open = $this->item('P');
        $open->parent = $moved;
        $open->saveOrFail();
        $gated = $this->item('C');
        $gated->parent = $open;
        $gated->addRole($high);
        $gated->saveOrFail();
        orm()->getHeap()->clean();

        $result = ( new SaveStructureAction() )($this->ctx([
            'zone' => 'nav',
            'tree' => json_encode([[
                'id' => (string) $root->id,
                'children' => [['id' => (string) $moved->id, 'children' => []]],
            ]]),
            'known' => implode(',', [$root->id, $moved->id, $open->id, $gated->id]),
            'i' . $root->id . '_title' => 'N',
            'i' . $moved->id . '_title' => 'A',
        ]));

        self::assertFalse($result->isOk());
        self::assertStringContainsString(
            'phpunit A',
            (string) json_encode($result->operations(), JSON_UNESCAPED_UNICODE),
        );
        orm()->getHeap()->clean();
        self::assertNull(NavbarItem::findByPK($moved->id)?->parent);
        self::assertSame($moved->id, NavbarItem::findByPK($open->id)?->parent?->id);
        self::assertSame($open->id, NavbarItem::findByPK($gated->id)?->parent?->id);
    }

    public function test_a_kept_item_keeps_its_place_among_reordered_siblings(): void
    {
        $this->bootApp('/admin');
        $high = $this->role('high', 1000, []);
        $this->actAs($this->role('editor', 10, ['admin', 'admin.navigation']));

        $top = $this->item('Top');
        [$locked, $a, $b] = array_map(function (string $title) use ($top): NavbarItem {
            $item = $this->item($title);
            $item->parent = $top;
            $item->saveOrFail();

            return $item;
        }, ['L', 'A', 'B']);
        $locked->position = 1;
        $locked->addRole($high);
        $locked->saveOrFail();
        orm()->getHeap()->clean();

        $result = ( new SaveStructureAction() )($this->ctx([
            'zone' => 'nav',
            'tree' => json_encode([[
                'id' => (string) $top->id,
                'children' => [
                    ['id' => (string) $b->id, 'children' => []],
                    ['id' => (string) $a->id, 'children' => []],
                ],
            ]]),
            'known' => implode(',', [$top->id, $locked->id, $a->id, $b->id]),
            'i' . $top->id . '_title' => 'Top',
            'i' . $a->id . '_title' => 'A',
            'i' . $b->id . '_title' => 'B',
        ]));

        self::assertTrue($result->isOk());
        orm()->getHeap()->clean();
        self::assertSame(
            [$locked->id => 1, $b->id => 2, $a->id => 3],
            array_map(static fn(NavbarItem $i): int => NavbarItem::findByPK($i->id)->position, [
                $locked->id => $locked,
                $b->id => $b,
                $a->id => $a,
            ]),
        );
    }

    public function test_a_row_deeper_than_the_menu_allows_survives_the_structure_save(): void
    {
        $this->bootApp('/admin');
        $this->actAs($this->role('editor', 10, ['admin', 'admin.navigation']));

        $chain = [];
        foreach (['A', 'B', 'C', 'D'] as $title) {
            $item = $this->item($title);
            $item->parent = $chain[array_key_last($chain) ?? 0] ?? null;
            $item->saveOrFail();
            $chain[] = $item;
        }
        orm()->getHeap()->clean();
        [$a, $b, $c, $d] = array_map(static fn(NavbarItem $i): string => (string) $i->id, $chain);

        $result = ( new SaveStructureAction() )($this->ctx([
            'zone' => 'nav',
            'tree' => json_encode([[
                'id' => $a,
                'children' => [[
                    'id' => $b,
                    'children' => [[
                        'id' => $c,
                        'children' => [['id' => $d, 'children' => []]],
                    ]],
                ]],
            ]]),
            'known' => implode(',', [$a, $b, $c, $d]),
        ]
        + array_combine(
            array_map(static fn(string $id): string => 'i' . $id . '_title', [$a, $b, $c, $d]),
            ['A', 'B', 'C', 'D'],
        )));

        self::assertTrue($result->isOk(), (string) json_encode($result->operations()));
        orm()->getHeap()->clean();
        $deep = NavbarItem::findByPK((int) $d);
        self::assertNotNull($deep);
        self::assertSame((int) $b, $deep->parent?->id);
    }

    public function test_a_descendant_is_refused_as_parent(): void
    {
        $this->bootApp('/admin');
        $this->actAs($this->role('editor', 10, ['admin', 'admin.navigation']));

        $top = $this->item('Top');
        $child = $this->item('Child');
        $child->parent = $top;
        $child->saveOrFail();
        orm()->getHeap()->clean();

        ( new SaveNavigationItemAction() )($this->ctx([
            'id' => (string) $top->id,
            'title' => 'Top',
            'parent_id' => (string) $child->id,
        ]));

        orm()->getHeap()->clean();
        self::assertNull(NavbarItem::findByPK($top->id)->parent);
    }

    public function test_footer_socials_keep_the_order_they_were_saved_in(): void
    {
        $this->bootApp('/admin');
        $this->actAs($this->role('editor', 10, ['admin', 'admin.footer']));

        [$first, $second] = array_map(function (string $host): FooterSocial {
            $social = new FooterSocial();
            $social->name = 'phpunit ' . $host;
            $social->icon = 'si.brands.discord';
            $social->url = 'https://' . $host . '.example.test/' . bin2hex(random_bytes(3));
            $social->saveOrFail();
            $this->made[] = $social;

            return $social;
        }, ['first', 'second']);
        orm()->getHeap()->clean();

        $input = ['zone' => 'foot', 'tree' => '[]', 'known' => '', 'socials' => $second->id . ',' . $first->id];
        $input['sknown'] = $first->id . ',' . $second->id;
        foreach ([$first, $second] as $social) {
            $input['s' . $social->id . '_name'] = $social->name;
            $input['s' . $social->id . '_icon'] = $social->icon;
            $input['s' . $social->id . '_url'] = $social->url;
        }
        $result = ( new SaveStructureAction() )($this->ctx($input));

        self::assertTrue($result->isOk());
        orm()->getHeap()->clean();
        self::assertSame(
            [$second->id, $first->id],
            array_values(array_filter(
                array_map(static fn(FooterSocial $s): int => $s->id, ( new FooterSocialService() )->all()),
                static fn(int $id): bool => in_array($id, [$first->id, $second->id], true),
            )),
        );
    }

    public function test_a_script_link_is_not_stored_as_a_footer_social(): void
    {
        $this->bootApp('/admin');
        $this->actAs($this->role('footer', 10, ['admin', 'admin.footer']));
        $url = 'javascript:alert(' . bin2hex(random_bytes(4)) . ')';

        $result = ( new SaveFooterSocialAction() )($this->ctx([
            'social_name' => 'Evil',
            'icon' => 'si.discord',
            'url' => $url,
        ]));

        self::assertFalse($result->isOk());
        self::assertNull(FooterSocial::query()->where('url', $url)->fetchOne());
    }

    /** @param array<string, mixed> $input */
    private function ctx(array $input): PageContext
    {
        return new PageContext($input, [], static fn(array $p): bool => user()->can($p[0] ?? ''));
    }

    private function item(string $title): NavbarItem
    {
        $item = new NavbarItem();
        $item->title = 'phpunit ' . $title;
        $item->position = 999;
        $item->saveOrFail();
        $this->made[] = $item;

        return $item;
    }

    /** @param list<string> $permissions */
    private function role(string $suffix, int $priority, array $permissions): Role
    {
        $role = new Role();
        $role->name = 'phpunit_structure_' . $suffix . '_' . bin2hex(random_bytes(3));
        $role->priority = $priority;
        foreach ($permissions as $name) {
            $permission = Permission::query()->where(['name' => $name])->fetchOne();
            if ($permission instanceof Permission) {
                $role->addPermission($permission);
            }
        }
        $role->saveOrFail();
        $this->made[] = $role;

        return $role;
    }

    private function actAs(Role $role): void
    {
        $user = new User();
        $user->name = 'PHPUnit Structure';
        $user->email = 'phpunit_structure_' . bin2hex(random_bytes(3)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->addRole($role);
        $user->saveOrFail();
        $this->made[] = $user;

        user()->clearCurrentUser();
        user()->setCurrentUser($user);
    }
}
