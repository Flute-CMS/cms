<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Wire;

use Cycle\Database\Injection\Parameter;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\SectionPage;
use Flute\Core\Database\Entities\SiteVersion;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Modules\Studio\Revisions\SiteVersions;
use Flute\Core\Modules\Studio\Wire\Concerns\ReadsInput;
use Flute\Core\Wire\Contracts\StaffSurface;

/**
 * Version history in Studio: the list, save a version, the automatic checkpoint before Flute AI acts, and back to draft.
 * A restore writes the draft only and answers with the checkpoint it took first, which the client's undo restores.
 */
final class StudioVersionsSurface implements StaffSurface
{
    use ReadsInput;

    public const SURFACE_ID = 'studio.versions';

    public const EVENT = 'studio:versions.state';

    public const NAMED_PER_HOUR = 30;

    public function __construct(
        private readonly SiteVersions $versions,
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
            ->register(ActionDescriptor::make('history')
                ->readOnly()
                ->handler(fn(PageContext $ctx) => $this->history()))
            ->register(ActionDescriptor::make('checkpoint')->handler(fn(PageContext $ctx) => $this->checkpoint($ctx)))
            ->register(ActionDescriptor::make('auto')->handler(fn(PageContext $ctx) => $this->auto()))
            ->register(ActionDescriptor::make('restore')
                ->requiresElevation(
                    fn(PageContext $ctx): bool => (
                        $this->versions->changes(
                            self::int($ctx, 'id'),
                            array_values(array_filter(StudioSiteSurface::CODE_LAYERS, static fn(string $layer): bool => StudioSiteSurface::allowed(
                                $layer,
                                $ctx->can(...),
                            ))),
                        ) !== []
                    ),
                )
                ->handler(fn(PageContext $ctx) => $this->restore($ctx)));
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        return null;
    }

    private function history(): ActionResult
    {
        return self::emit('ok', ['versions' => VersionRows::of($this->versions->store()->list())]);
    }

    private function checkpoint(PageContext $context): ActionResult
    {
        $name = trim(self::text($context, 'name'));

        // A named version is never trimmed: bounded per editor instead, far above real work.
        if ($name !== '') {
            try {
                throttler()->throttle(
                    ['action' => 'studio.checkpoint', 'user' => (string) user()->id],
                    self::NAMED_PER_HOUR,
                    3600,
                );
            } catch (TooManyRequestsException) {
                $message = __('def.too_many_requests');

                return self::emit('throttled', ['message' => $message])->toast($message, 'error');
            }
        }

        $id = $this->versions->checkpoint(SiteVersion::CHECKPOINT, $name === '' ? null : $name);

        return self::emit('saved', ['id' => $id])->toast(__('studio-versions.saved'), 'success');
    }

    private function auto(): ActionResult
    {
        return self::emit('ok', ['id' => $this->versions->auto('ai')]);
    }

    private function restore(PageContext $context): ActionResult
    {
        $result = $this->versions->restore(
            self::int($context, 'id'),
            static fn(string $layer): bool => StudioSiteSurface::allowed($layer, $context->can(...)),
            $context->can(StudioSiteSurface::PAGES),
            self::text($context, 'checkpoint') !== '0',
        );

        if ($result === null) {
            $message = __('studio-versions.gone');

            return self::emit('gone', ['message' => $message])->toast($message, 'error');
        }

        return self::emit(
            'restored',
            $result
            + [
                'changed' => count($result['layers']) + count($result['pages']),
                'notes' => self::notes($result['skipped'], $result['reasons']),
            ],
        );
    }

    /**
     * What the restore left as it was, one line each: "Вид блоков: <reason>".
     *
     * @param list<string> $skipped `layer:<name>` / `page:<id>`
     * @param array<string, string> $reasons
     * @return list<string>
     */
    private static function notes(array $skipped, array $reasons): array
    {
        $ids = [];

        foreach ($skipped as $key) {
            if (str_starts_with($key, 'page:')) {
                $ids[] = (int) substr($key, 5);
            }
        }

        $names = [];

        foreach ($ids === [] ? [] : SectionPage::query()->where('id', 'IN', new Parameter($ids))->fetchAll() as $page) {
            if ($page instanceof SectionPage) {
                $names[$page->id] = $page->name;
            }
        }

        return array_map(static function (string $key) use ($reasons, $names): string {
            [$kind, $id] = explode(':', $key, 2) + ['', ''];
            $label = $kind === 'layer'
                ? __('studio.site.layers.' . $id)
                : __('studio.site.page', ['name' => $names[(int) $id] ?? '#' . $id]);

            $reason = ( $reasons[$key] ?? '' ) === SiteVersions::DENIED
                ? __('studio.site.errors.forbidden')
                : $reasons[$key] ?? '';

            return $reason !== '' ? $label . ': ' . $reason : $label;
        }, $skipped);
    }

    private static function emit(string $status, array $extra = []): ActionResult
    {
        return ActionResult::make()->event(self::EVENT, ['status' => $status] + $extra);
    }
}
