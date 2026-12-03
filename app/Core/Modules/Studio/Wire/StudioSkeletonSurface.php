<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Wire;

use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Sections\Document\StaleRevisionException;
use Flute\Core\Modules\Studio\Content\ContentEditor;
use Flute\Core\Modules\Studio\Frame\FrameEditor;
use Flute\Core\Modules\Studio\Frame\FrameLayer;
use Flute\Core\Modules\Studio\Frame\FrameSchema;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Skeleton\SkeletonLint;
use Flute\Core\Modules\Studio\Skeleton\SkeletonRefused;
use Flute\Core\Modules\Studio\Skeleton\SkeletonRenderer;
use Flute\Core\Modules\Studio\Skeleton\SkeletonSpec;
use Flute\Core\Modules\Studio\Skeleton\SkeletonStore;
use Flute\Core\Wire\Contracts\StaffSurface;

/** Site template editor: the theme's skeleton contract, its default template and the draft override. */
final class StudioSkeletonSurface implements StaffSurface
{
    public const SURFACE_ID = 'studio.skeleton';

    public const EVENT_STATE = 'studio:skeleton.state';

    public const EVENT_LINT = 'studio:skeleton.lint';

    /** The whole sheet as JSON in the body: templates and CSS outgrow a response header. */
    public const FRAGMENT_SHEET = 'sheet';

    /** Rows per field: the answer rides in a response header. */
    public const LINT_MAX = 40;

    /** Code on every page that also rearranges the theme: both rights. */
    public const PERMISSIONS = [ContentEditor::CSS_PERMISSION, 'sections.theme'];

    public function __construct(
        private readonly SkeletonStore $store,
        private readonly SkeletonLint $lint,
        private readonly SkeletonRenderer $renderer,
        private readonly FrameSchema $frame,
        private readonly SiteLayers $layers,
    ) {
    }

    public function id(): string
    {
        return self::SURFACE_ID;
    }

    public function authorize(PageContext $context): bool
    {
        // One by one: an authorizer may read a list as "any of".
        foreach (self::PERMISSIONS as $permission) {
            if (!$context->can($permission)) {
                return false;
            }
        }

        return true;
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return (new ActionRegistry())
            ->register($this->action('read', fn(): ActionResult => $this->emit('ok'))->readOnly())
            // Read-only: what `save` would refuse or change, positioned for the editor; a half not sent is not linted.
            ->register(
                $this->action('lint', fn(PageContext $ctx): ActionResult => ActionResult::make()->event(self::EVENT_LINT, [
                    'diagnostics' => $this->lintOf($ctx),
                ]))->readOnly(),
            )
            ->register(
                $this->action('save', fn(PageContext $ctx): ActionResult => $this->guard(
                    fn(): array => $this->store->save(
                        self::half($ctx, 'template'),
                        self::half($ctx, 'css'),
                        self::half($ctx, 'label') ?? '',
                        self::revision($ctx),
                    ),
                    'studio.skeleton.invalid',
                ))->requiresElevation(),
            )
            ->register(
                $this->action('reset', fn(PageContext $ctx): ActionResult => $this->guard(
                    fn(): array => $this->store->reset(self::revision($ctx)),
                    'studio.skeleton.reset_refused',
                ))->requiresElevation(),
            );
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        if ($fragmentId !== self::FRAGMENT_SHEET || !$this->authorize($context)) {
            return null;
        }

        $json = json_encode(
            $this->sheet(),
            JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
            | JSON_HEX_TAG
            | JSON_HEX_AMP
            | JSON_INVALID_UTF8_SUBSTITUTE,
        );

        return $json === false ? null : $json;
    }

    /**
     * Everything an author of the site template needs; `['available' => false]` alone when the theme has no contract.
     *
     * @return array<string, mixed>
     */
    public function sheet(): array
    {
        $spec = $this->frame->skeleton();

        if ($spec === null) {
            return ['available' => false];
        }

        // A group of one is the only way to satisfy it.
        $required = array_merge(...array_filter($spec->requires, static fn(array $group): bool => count($group) === 1));
        $parts = [];

        foreach ($spec->parts as $name => $part) {
            $parts[] = [
                'name' => $name,
                'about' => $part['about'],
                'zones' => $part['zones'],
                'keep' => $part['keep'],
                'required' => in_array($name, $required, true),
            ];
        }

        return [
            'available' => true,
            'theme' => $spec->theme,
            'parts' => $parts,
            'zones' => array_map(static fn(string $key): array => [
                'key' => $key,
                'regions' => SkeletonSpec::REGIONS,
            ], $spec->zones),
            // The draft frame: a wire request is no Studio view, so frame() would print the published values.
            'model' => $this->renderer->model(FrameEditor::resolve(
                $this->frame->current(),
                FrameLayer::slice(
                    $this->layers->get(FrameEditor::LAYER)['draft'],
                    $this->frame->theme(),
                    $this->frame->active(),
                ),
            )),
            'ids' => $spec->ids,
            'hooks' => $spec->hooks,
            'requires' => $spec->requires,
            'layout' => $this->frame->layout(),
            'template' => $spec->template,
            'draft' => $this->store->draft(),
            'revision' => $this->revisionNow(),
        ];
    }

    public static function message(SkeletonRefused $e): string
    {
        return __('studio.skeleton.refused.' . $e->reason, $e->params);
    }

    /** @param callable(PageContext): ActionResult $handler */
    private function action(string $name, callable $handler): ActionDescriptor
    {
        return ActionDescriptor::make($name)
            ->authorize(self::PERMISSIONS)
            ->handler(fn(PageContext $ctx): ActionResult => $this->authorize($ctx)
                ? $handler($ctx)
                : ActionResult::make()->toast(__('def.permission_denied'), 'error'));
    }

    /** @param callable(): array{theme: string, before: int, after: int} $mutation @param string $refusedToast lang key of the refusal toast */
    private function guard(callable $mutation, string $refusedToast): ActionResult
    {
        try {
            $done = $mutation();
        } catch (StaleRevisionException) {
            return $this->emit('stale')->toast(__('studio.theme.stale'), 'error');
        } catch (SkeletonRefused $e) {
            // `reason` is the code, `detail` stays English (AI tools read it); `message` is for the admin.
            return $this->emit('invalid', [
                'reason' => $e->reason,
                'params' => $e->params,
                'detail' => $e->getMessage(),
                'message' => self::message($e),
            ])->toast(__($refusedToast), 'error');
        }

        return $this->emit('saved', ['before' => $done['before']]);
    }

    /** Lean on purpose: the templates travel in the `sheet` fragment, not in a header. */
    private function emit(string $status, array $extra = []): ActionResult
    {
        $spec = $this->frame->skeleton();

        return ActionResult::make()->event(self::EVENT_STATE, [
            'status' => $status,
            'available' => $spec !== null,
        ]
        + ( $spec === null ? [] : ['theme' => $spec->theme, 'revision' => $this->revisionNow()] )
        + $extra);
    }

    /** @return array{template?: list<array<string, mixed>>, css?: list<array<string, mixed>>} */
    private function lintOf(PageContext $context): array
    {
        $template = self::half($context, 'template');
        $css = self::half($context, 'css');
        $out = [];
        $rows = $template === null ? [] : $this->lint->run($template, null);

        if ($template !== null) {
            $out['template'] = array_slice($rows, 0, self::LINT_MAX);
        }

        if ($css !== null) {
            // With the template beside it: the phone warning depends on what the template places.
            $out['css'] = array_slice($this->lint->run($template, $css), count($rows), self::LINT_MAX);
        }

        return $out;
    }

    private function revisionNow(): int
    {
        return $this->layers->get(SkeletonStore::LAYER)['revision'];
    }

    /** A missing revision is 0: stale on anything but a fresh layer, never an unchecked write. */
    private static function revision(PageContext $context): int
    {
        $revision = $context->input('revision', 0); // @mago-expect analysis:mixed-assignment — request input is untyped

        return is_numeric($revision) ? (int) $revision : 0;
    }

    /** null = not sent: the store keeps that half of the draft. */
    private static function half(PageContext $context, string $key): ?string
    {
        $value = $context->input($key); // @mago-expect analysis:mixed-assignment — request input is untyped

        return is_scalar($value) ? (string) $value : null;
    }
}
