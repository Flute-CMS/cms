<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Wire;

use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Document\StaleRevisionException;
use Flute\Core\Modules\Studio\Content\ContentState;
use Flute\Core\Modules\Studio\Inserts\InsertDocument;
use Flute\Core\Modules\Studio\Inserts\InsertStore;
use Flute\Core\Wire\Contracts\StaffSurface;

/**
 * Inserts from the canvas. Rights live in InsertStore; this translates input and failures.
 * Lost inserts are not an action: only the render knows them, so the canvas response carries their ids.
 */
final class StudioInsertsSurface implements StaffSurface
{
    public const SURFACE_ID = 'studio.inserts';

    public const EVENT_STATE = 'studio:inserts.state';

    public function __construct(
        private readonly InsertStore $store,
        private readonly ContentState $content,
    ) {
    }

    /**
     * The draft inserts this page shows (hidden ones too) as one outline, plus which insert holds each top block.
     * `view:` inserts are left out: the shell does not know which views the page rendered.
     *
     * @return array<string, mixed>
     */
    public function state(string $path): array
    {
        $document = $this->document($path);

        return ['owners' => (object) $document->owners()] + $this->content->of($document);
    }

    private function document(string $path): InsertDocument
    {
        $page = InsertStore::path($path);
        $items = array_values(array_filter(
            $this->store->draft(),
            static fn(array $insert): bool => (
                !str_starts_with($insert['scope'], 'view:')
                && InsertStore::applicable([['enabled' => true] + $insert], $page, []) !== []
            ),
        ));

        return new InsertDocument($items, $this->store->revision());
    }

    public function id(): string
    {
        return self::SURFACE_ID;
    }

    public function authorize(PageContext $context): bool
    {
        return function_exists('user') && user()->can(InsertStore::PERMISSION);
    }

    public function actions(PageContext $context): ActionRegistry
    {
        $registry = new ActionRegistry();

        foreach (['add', 'update', 'scope', 'move', 'reanchor', 'remove', 'toggle'] as $action) {
            $registry->register(ActionDescriptor::make($action)
                ->authorize(InsertStore::PERMISSION)
                ->handler(fn(PageContext $ctx) => $this->run($action, $ctx)));
        }

        return $registry->register(ActionDescriptor::make('state')
            ->readOnly()
            ->authorize(InsertStore::PERMISSION)
            ->handler(fn(PageContext $ctx) => ActionResult::make()->event(self::EVENT_STATE, [
                'status' => 'state',
                'state' => $this->state($this->text($ctx, 'path')),
            ])));
    }

    /** `block`: the inspector payload of one block of this page's inserts, as JSON in the body like `studio.content`. */
    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        if ($fragmentId !== 'block') {
            return null;
        }

        $document = $this->document($this->text($context, 'path'));
        $block = $this->content->block($document, $this->text($context, 'section'));

        if ($block !== null) {
            // InsertStore writes settings only: looks, variants and code stay with page blocks.
            $block = ['axes' => [], 'values' => [], 'changed' => [], 'variants' => [], 'forked' => []] + $block;
        }

        return (string) json_encode(
            ['revision' => $document->revision(), 'block' => $block],
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
        );
    }

    private function run(string $action, PageContext $ctx): ActionResult
    {
        $id = $this->text($ctx, 'id');
        $revision = $this->revision($ctx);

        try {
            if ($action === 'add') {
                ['id' => $id, 'revision' => $revision] = $this->store->add(
                    $this->json($ctx, 'anchor'),
                    $this->text($ctx, 'position'),
                    $this->text($ctx, 'scope'),
                    $this->text($ctx, 'path'),
                    $this->text($ctx, 'type'),
                    $revision,
                );
            }

            $revision = match ($action) {
                'add' => $revision,
                'update' => $this->store->settings(
                    $id,
                    $this->text($ctx, 'node'),
                    $this->json($ctx, 'settings'),
                    $revision,
                ),
                'scope' => $this->store->scopeTo($id, $this->text($ctx, 'scope'), $this->text($ctx, 'path'), $revision),
                'move' => $this->store->move(
                    $id,
                    $this->text($ctx, 'position'),
                    $this->text($ctx, 'anchor') === '' ? null : $this->json($ctx, 'anchor'),
                    $revision,
                ),
                'reanchor' => $this->store->reanchor($id, $this->json($ctx, 'anchor'), $revision),
                'remove' => $this->store->remove($id, $revision),
                default => $this->store->toggle($id, $revision),
            };
        } catch (StaleRevisionException) {
            return $this->failure('stale', __('studio.theme.stale'));
        } catch (SectionDocumentException $e) {
            $reason = array_key_exists('html', $e->errors) ? 'html' : 'invalid';

            return $this->failure($reason, __('studio.inserts.error_' . $reason));
        } catch (\InvalidArgumentException $e) {
            $reason = in_array($e->getMessage(), ['anchor', 'position', 'scope', 'missing'], true)
                ? $e->getMessage()
                : 'invalid';

            return $this->failure($reason, __('studio.inserts.error_' . $reason));
        }

        $state = $this->state($this->text($ctx, 'path'));

        return ActionResult::make()->event(self::EVENT_STATE, [
            'status' => 'draft',
            'revision' => $revision,
            'id' => $id,
            'node' => (string) ( array_search($id, (array) $state['owners'], true) ?: '' ),
            'state' => $state,
        ]);
    }

    private function failure(string $status, string $message): ActionResult
    {
        return ActionResult::make()
            ->toast($message, 'error')
            ->event(self::EVENT_STATE, [
                'status' => $status,
                'message' => $message,
                'revision' => $this->store->revision(),
            ]);
    }

    /** @throws \InvalidArgumentException */
    private function json(PageContext $ctx, string $key): array
    {
        $raw = $ctx->input($key, ''); // @mago-expect analysis:mixed-assignment — request input is untyped
        // @mago-expect analysis:mixed-assignment — decoded JSON, shape checked below
        $value = is_string($raw) && strlen($raw) <= 65536 ? json_decode($raw, true) : $raw;

        if (!is_array($value)) {
            throw new \InvalidArgumentException($key === 'anchor' ? 'anchor' : 'invalid');
        }

        return $value;
    }

    private function revision(PageContext $ctx): int
    {
        $revision = $ctx->input('revision', 0); // @mago-expect analysis:mixed-assignment — request input is untyped

        return is_numeric($revision) ? (int) $revision : 0;
    }

    private function text(PageContext $ctx, string $key): string
    {
        $value = $ctx->input($key, ''); // @mago-expect analysis:mixed-assignment — request input is untyped

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
