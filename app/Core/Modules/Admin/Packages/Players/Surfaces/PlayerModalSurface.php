<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Players\Surfaces;

use Flute\Admin\Packages\Players\Pages\PlayerCardPage;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Admin\UI\Surface\Contracts\AdminSurface;
use Flute\Core\Database\Entities\User;

/**
 * Quick-action modal of the player page. The account comes from the trusted `id` param and is gated by peer priority before render and on submit.
 */
abstract class PlayerModalSurface implements AdminSurface
{
    public function authorize(PageContext $context): bool
    {
        return $context->can('admin.users');
    }

    public function resolveRecord(PageContext $context): ?object
    {
        return self::user($context);
    }

    public function recordAbility(): ?string
    {
        return 'users.edit';
    }

    public function recordFallbackPermission(): ?string
    {
        return 'admin.users';
    }

    public function render(PageContext $context): ?string
    {
        $user = self::user($context);

        return $user === null ? null : AdminUI::renderer()->render(Schema::make($this->body($user)));
    }

    /** @return list<Component> */
    abstract protected function body(User $user): array;

    /**
     * @param callable(PageContext): ActionResult $handler
     */
    protected function descriptor(string $name, string $permission, callable $handler): ActionDescriptor
    {
        $id = $this->id();

        return ActionDescriptor::make($name)
            ->authorize($permission)
            ->authorizeRecord(static fn(PageContext $c): ?object => self::user($c), 'users.edit', 'admin.users')
            ->handler(static function (PageContext $c) use ($handler, $id): ActionResult {
                $result = $handler($c);

                return $result->isOk() ? $result->closeSurface($id)->reload(PlayerCardPage::BODY) : $result;
            });
    }

    protected function actionUrl(string $action, User $user): string
    {
        return (string) url('/admin/ui/action?_surface=' . $this->id() . '&_action=' . $action . '&id=' . $user->id);
    }

    /**
     * Before → after strip leading every quick action; `kind` tells the page script how to compute the after-value.
     *
     * @param array<string, mixed> $data
     */
    protected function preview(string $kind, array $data): Component
    {
        return Component::make('raw', $this->id() . '-preview')->props([
            'html' => (string) view('admin::players.modal-preview', ['kind' => $kind] + $data)->toHtml(),
        ]);
    }

    protected function title(string $key, User $user): Component
    {
        return Component::make('page-header', $this->id() . '-header')->props([
            'title' => __($key, ['name' => $user->name]),
        ]);
    }

    protected static function user(PageContext $context): ?User
    {
        $id = (int) $context->input('id');

        return $id > 0 ? User::findByPK($id) : null;
    }
}
