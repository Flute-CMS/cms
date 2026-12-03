<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Wire;

use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Sections\Document\StaleRevisionException;
use Flute\Core\Modules\Sections\Support\CustomCssSanitizer;
use Flute\Core\Modules\Studio\Components\ComponentStore;
use Flute\Core\Modules\Studio\Components\ComponentUsage;
use Flute\Core\Modules\Studio\Content\ContentEditor;
use Flute\Core\Modules\Studio\Overrides\BlockOverrideLint;
use Flute\Core\Modules\Studio\Overrides\BlockOverrideRefused;
use Flute\Core\Modules\Studio\Overrides\BlockOverrideRenderer;
use Flute\Core\Modules\Studio\Overrides\BlockOverrideStore;
use Flute\Core\Wire\Contracts\StaffSurface;

/** Block look editor: a block's model, contract and default template, its overrides and forks, and the names of the site's own components. */
final class StudioBlocksSurface implements StaffSurface
{
    public const SURFACE_ID = 'studio.blocks';

    public const EVENT_STATE = 'studio:blocks.state';

    public const EVENT_LINT = 'studio:blocks.lint';

    public const EVENT_COMPONENT = 'studio:blocks.component';

    /** Rows per field: the answer rides in a response header. */
    public const LINT_MAX = 40;

    public const PERMISSION = ContentEditor::CSS_PERMISSION;

    public function __construct(
        private readonly BlockOverrideStore $store,
        private readonly BlockOverrideRenderer $renderer,
        private readonly BlockOverrideLint $lint,
        private readonly ?ComponentStore $components = null,
        private readonly ?ComponentUsage $usage = null,
    ) {
    }

    public function id(): string
    {
        return self::SURFACE_ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can(self::PERMISSION);
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return (new ActionRegistry())
            ->register(ActionDescriptor::make('read')
                ->readOnly()
                ->authorize(self::PERMISSION)
                ->handler(fn(PageContext $ctx) => ActionResult::make()->event(self::EVENT_STATE, $this->payload(
                    trim($this->text($ctx, 'type')),
                    'ok',
                ))))
            // Read-only: what `save` would refuse or change, positioned for the editor. `template` and `css`
            // are linted only when sent; `scope=block` lints a block instance's own CSS (its smaller cap).
            ->register(ActionDescriptor::make('lint')
                ->readOnly()
                ->authorize(self::PERMISSION)
                ->handler(fn(PageContext $ctx) => ActionResult::make()->event(self::EVENT_LINT, $this->lintOf($ctx))))
            ->register(ActionDescriptor::make('save')
                ->authorize(self::PERMISSION)
                ->handler(fn(PageContext $ctx) => $this->guard(
                    $ctx,
                    fn(
                        string $key,
                        int $revision,
                    ): array => $this->store->save(
                        $key,
                        $this->text($ctx, 'template'),
                        $this->text($ctx, 'css'),
                        $this->text($ctx, 'label'),
                        $revision,
                        $this->text($ctx, 'fresh') === '1',
                    ),
                    'studio.blocks.invalid',
                )))
            ->register(ActionDescriptor::make('reset')
                ->authorize(self::PERMISSION)
                ->handler(fn(PageContext $ctx) => $this->guard(
                    $ctx,
                    fn(
                        string $key,
                        int $revision,
                    ): array => $this->store->reset($key, $revision),
                    'studio.blocks.reset_refused',
                )))
            // The components layer has the same right as a component write; the editor says why a refusal happened.
            ->register(ActionDescriptor::make('list')
                ->readOnly()
                ->authorize(self::PERMISSION)
                ->handler(fn() => ActionResult::make()->event(self::EVENT_COMPONENT, [
                    'status' => 'ok',
                    'labels' => array_map(
                        static fn(array $component): string => $component['label'],
                        ( $this->components ?? app(ComponentStore::class) )->drafts(),
                    ),
                ])))
            ->register(ActionDescriptor::make('component-rename')
                ->authorize(self::PERMISSION)
                ->handler(fn(PageContext $ctx) => $this->component($ctx, false)))
            ->register(ActionDescriptor::make('component-remove')
                ->authorize(self::PERMISSION)
                ->handler(fn(PageContext $ctx) => $this->component($ctx, true)));
    }

    private function component(PageContext $context, bool $remove): ActionResult
    {
        $store = $this->components ?? app(ComponentStore::class);
        $key = trim($this->text($context, 'key'));
        $label = $this->text($context, 'label');
        $answer = ['key' => $key, 'before' => $this->revision($context)];

        try {
            $places = $remove ? ( $this->usage ?? app(ComponentUsage::class) )->places($key) : 0;

            if ($places > 0) {
                return ActionResult::make()->event(self::EVENT_COMPONENT, ['status' => 'refused', 'places' => $places]
                + $answer);
            }

            $done = $store->relabel($key, $remove ? null : $label, $answer['before']);
        } catch (StaleRevisionException) {
            return ActionResult::make()->event(self::EVENT_COMPONENT, ['status' => 'stale'] + $answer);
        } catch (\InvalidArgumentException $e) {
            return ActionResult::make()->event(self::EVENT_COMPONENT, [
                'status' => 'invalid',
                'reason' => $e->getMessage(),
            ] + $answer);
        }

        return ActionResult::make()->event(self::EVENT_COMPONENT, [
            'status' => 'saved',
            'revision' => $done['after'],
            'label' => $remove ? '' : mb_substr(trim($label), 0, 60),
        ] + $answer);
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        return null;
    }

    /** @param callable(string, int): array $mutation @param string $refusedToast lang key of the refusal toast */
    private function guard(PageContext $context, callable $mutation, string $refusedToast): ActionResult
    {
        $key = trim($this->text($context, 'key'));
        $type = explode('@', $key, 2)[0];

        try {
            $mutation($key, $this->revision($context));
        } catch (StaleRevisionException) {
            return ActionResult::make()
                ->toast(__('studio.theme.stale'), 'error')
                ->event(self::EVENT_STATE, $this->payload($type, 'stale'));
        } catch (\InvalidArgumentException $e) {
            // `reason` stays English (AI tools read it); `message` is for the admin.
            return ActionResult::make()
                ->toast(__($refusedToast), 'error')
                ->event(self::EVENT_STATE, [
                    'reason' => $e->getMessage(),
                    'message' => self::message($e),
                ] + $this->payload($type, 'invalid'));
        }

        return ActionResult::make()->event(self::EVENT_STATE, $this->payload($type, 'saved'));
    }

    /** @return array{template?: list<array<string, mixed>>, css?: list<array<string, mixed>>} */
    private function lintOf(PageContext $context): array
    {
        $out = [];
        $block = $this->text($context, 'scope') === 'block';

        if (!$block && $context->input('template') !== null) {
            $type = explode('@', trim($this->text($context, 'key')), 2)[0];
            $out['template'] = array_slice(
                $this->lint->template($type, $this->text($context, 'template')),
                0,
                self::LINT_MAX,
            );
        }

        if ($context->input('css') !== null) {
            $max = $block ? CustomCssSanitizer::MAX_BLOCK : BlockOverrideStore::MAX_CSS;
            $out['css'] = BlockOverrideLint::css($this->text($context, 'css'), $max);
        }

        return $out;
    }

    public static function message(\InvalidArgumentException $e): string
    {
        return (
            $e instanceof BlockOverrideRefused
                ? __('studio.blocks.refused.' . $e->kind, $e->params)
                : __('studio.blocks.refused.other', ['why' => $e->getMessage()])
        );
    }

    private function payload(string $type, string $status): array
    {
        $sheet = $this->store->sheet($type);

        if ($sheet === null) {
            return [
                'status' => $status === 'ok' ? 'invalid' : $status,
                'type' => $type,
                'revision' => $this->store->revision(),
            ];
        }

        return [
            'status' => $status,
            'type' => $type,
            'revision' => $this->store->revision(),
            'model' => array_keys($sheet['model']),
            'variants' => $this->renderer->variants($type),
        ] + $sheet;
    }

    private function revision(PageContext $context): int
    {
        $revision = $context->input('revision', 0); // @mago-expect analysis:mixed-assignment — request input is untyped

        return is_numeric($revision) ? (int) $revision : 0;
    }

    private function text(PageContext $context, string $key): string
    {
        $value = $context->input($key, ''); // @mago-expect analysis:mixed-assignment — request input is untyped

        return is_scalar($value) ? (string) $value : '';
    }
}
