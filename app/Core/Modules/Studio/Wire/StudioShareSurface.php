<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Wire;

use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Studio\Revisions\ShareLinks;
use Flute\Core\Modules\Studio\Wire\Concerns\ReadsInput;
use Flute\Core\Wire\Contracts\StaffSurface;

/**
 * Share the draft: a link (1 h, 24 h or 7 days) to the live draft or one pinned version, listed and revocable.
 * A shared draft shows unpublished work, so it takes the publish right; the full link is in the `create` answer only.
 */
final class StudioShareSurface implements StaffSurface
{
    use ReadsInput;

    public const SURFACE_ID = 'studio.share';

    public const EVENT = 'studio:share.state';

    public function __construct(
        private readonly ShareLinks $links,
    ) {
    }

    public function id(): string
    {
        return self::SURFACE_ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can(StudioSiteSurface::PUBLISH);
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return (new ActionRegistry())
            ->register(ActionDescriptor::make('state')->handler(fn(PageContext $ctx) => $this->state()))
            ->register(ActionDescriptor::make('create')->handler(fn(PageContext $ctx) => $this->create($ctx)))
            ->register(ActionDescriptor::make('revoke')->handler(fn(PageContext $ctx) => $this->revoke($ctx)));
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        return null;
    }

    private function state(string $status = 'ok', array $extra = []): ActionResult
    {
        $rows = array_map(static fn(array $link): array => [
            'id' => $link['id'],
            'what' => $link['versionId'] === null
                ? __('studio-versions.share.what_draft')
                : __('studio-versions.share.what_version', ['id' => $link['versionId']]),
            'meta' =>
                __('studio-versions.share.until', ['when' => VersionRows::when($link['expiresAt'])])
                    . ' · '
                    . $link['path'],
        ], $this->links->list());

        return ActionResult::make()->event(self::EVENT, ['status' => $status, 'links' => $rows] + $extra);
    }

    private function create(PageContext $context): ActionResult
    {
        $ttl = self::text($context, 'ttl');
        $version = (int) self::text($context, 'version');

        try {
            $link = $this->links->create(
                $ttl,
                $version > 0 ? $version : null,
                self::text($context, 'path'),
                user()->getCurrentUser()?->id,
            );
        } catch (\InvalidArgumentException $e) {
            return $this->state('invalid', [
                'message' => __(
                    $e->getMessage() === 'version' ? 'studio-versions.gone' : 'studio-versions.share.invalid',
                ),
            ]);
        }

        return $this->state('created', ['url' => (string) url('share/' . $link['token'])]);
    }

    private function revoke(PageContext $context): ActionResult
    {
        $this->links->revoke((int) self::text($context, 'id'));

        return $this->state('revoked')->toast(__('studio-versions.share.revoked'), 'success');
    }
}
