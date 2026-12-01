# Admin UI runtime — build contract (read before writing code)

This is the shared contract for the new `Flute\Admin\UI` runtime. The **foundation
layer is already built and unit-tested (40 tests green)**. Do NOT modify foundation
files; build on top of them.

## Hard rules (project conventions, non-negotiable)

- PSR-4: `Flute\Admin\` → `app/Core/Modules/Admin/`. So `Flute\Admin\UI\Surface\Modal`
  lives at `app/Core/Modules/Admin/UI/Surface/Modal.php`.
- Tests PSR-4: `Flute\Tests\` → `tests/`. Put new unit tests under
  `tests/Unit/Core/Admin/UI/` extending `Flute\Tests\Support\FluteTestCase`
  (a bare PHPUnit TestCase, NO app bootstrap — keep tests pure-logic where possible).
- File size caps: service/helper/controller ≤400 lines, view ≤300 lines, >500 split.
- `declare(strict_types=1);` in every new PHP file. Typed properties + return types.
- Test helper classes must have UNIQUE class names (prefix with your layer, e.g.
  `SurfaceFakeX`) to avoid cross-file redeclare in the same namespace.
- Run your tests in the container (no local PHP):
  `docker exec flute-app sh -lc 'cd /var/www/html && vendor/bin/phpunit tests/Unit/Core/Admin/UI'`
  Source is mounted, so files you write on the host are visible inside the container.
  No `composer dump-autoload` needed — new classes fall under existing PSR-4 prefixes.

## Foundation API you build on (already exists, do not change)

```php
Flute\Admin\UI\PageContext
  ->input(string $key, $default=null): mixed
  ->all(): array  ->only(array $keys): array  ->has(string $key): bool
  ->routeParam(string $key, $default=null): mixed   // trusted identity, never from body
  ->can(string|array $permission): bool
  ->withInput(array $input): PageContext

Flute\Admin\UI\Schema\Component                       // base UI node
  ::make(string $type, ?string $id=null): static
  ->id(string)  ->prop(string,$v)  ->props(array)  ->getProp(string,$default=null)
  ->child(Component)  ->children(iterable<Component>)  ->getChildren(): array
  ->getType(): string  ->getId(): ?string  ->toArray(): array
  // toArray() => ['type'=>..,'id'=>..,'props'=>[..],'children'=>[..]]

Flute\Admin\UI\Schema\Schema
  ::make(iterable<Component>=[]): self  ->add(Component)  ->components(): array
  ->isEmpty(): bool  ->toArray(): array

Flute\Admin\UI\Action\ActionResult
  ::make()  ->toast(msg,type='success')  ->openSurface(id,payload=[])
  ->closeSurface(id)  ->reload(componentId)  ->replace(selector,html)
  ->markClean(formId, ?snapshot=null)  ->event(name,payload=[])
  ->redirect(url)  ->location(url)  ->validationErrors(array)   // url args are sanitized
  ->isOk(): bool  (false after validationErrors or an error toast)  ->getRedirect()  ->getLocation()  ->operations(): list

Flute\Admin\UI\Action\ActionDescriptor
  ::make(name)  ->authorize(string|array)  ->handler(callable|class-string)
  ->routeParam(string)  ->isAuthorized(PageContext): bool
  ->run(PageContext, callable $resolver): ActionResult
Flute\Admin\UI\Action\ActionRegistry   ->register(ActionDescriptor) ->get(name):?  ->has(name) ->all()
Flute\Admin\UI\Action\ActionExecutor   ->execute(ActionRegistry,name,PageContext): ActionResult
  // throws ActionNotFoundException (->404) / ActionUnauthorizedException (->403)

Flute\Admin\UI\Events\EventSerializer
  ->toTriggerArray(ActionResult): array
  ->toTriggerHeader(ActionResult): ?string     // HX-Trigger JSON
  ->toHeaders(ActionResult): array             // HX-Trigger / HX-Redirect / HX-Location

Flute\Admin\UI\Form\FormSnapshot  ::from(array)->hash():string ->equals() ->matches(array):bool ->values()
Flute\Admin\UI\Form\DirtyDiff
  ::between(array $initial,array $current): string[]   // sorted, unique dirty keys
  ::onlyDirty(array $current, string[] $keys): array
  ::isDirty(array,array): bool

Flute\Admin\UI\Table\TableState
  ::fromQuery(array $query, string $namespace='', array $sortable=[], array $filterKeys=[], int $defaultPerPage=25): self
  ->page() ->perPage() ->offset() ->sort():?string ->direction():'asc'|'desc'
  ->search():string ->hasSearch():bool ->filters():array ->toQuery(array $overrides=[]): array

Flute\Admin\UI\Support\UrlSanitizer  ::sanitize(string):string(throws) ::clean(string):?string ::isSafe(string):bool
```

## Client event names (JS runtime must match EventSerializer exactly)

- `flute:toast`            => `{message, type}`
- `flute:surface.open`     => `{id, type?, url?, placement?, width?, ...}`
- `flute:surface.close`    => `{id}`
- `flute:component.reload` => `{id}`
- `flute:component.replace`=> `{target, html, morph?}` (`morph: true` morphs onto the live element instead of replacing it)
- `flute:form.clean`       => `{id, snapshot?}`
- `flute:form.errors`      => `{errors}`

## Renderer convention (the integration spine defines this)

- The renderer walks `Schema`/`Component` and resolves a Blade partial per component
  `type` at view path `admin::ui.schema.{type}` (file:
  `app/Core/Modules/Admin/Resources/views/ui/schema/{type}.blade.php`).
- Each partial receives `$component` (the `Component`) and `$render` (a callable
  `fn(Component): string` to render children) in scope.
- Surface/Form/Table layers each ADD their own `{type}.blade.php` partials under
  `ui/schema/` — disjoint filenames, no collisions.
- The `admin::` blade namespace already maps to `Resources/views`. Icons:
  `<x-icon path="sl.linear.scale" />`.

## Integration with legacy (dual runtime)

- Legacy screens route via `Router::macro('screen', ...)` rendering `admin::layouts.screen`
  (Yoyo). The new runtime is OPT-IN per page via a runtime switch
  `config('admin.ui_runtime')` = `legacy|dual|new` (default `legacy`). Do NOT remove or
  break the legacy path.
