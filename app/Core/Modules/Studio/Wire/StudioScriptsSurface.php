<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Wire;

use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Sections\Document\StaleRevisionException;
use Flute\Core\Modules\Studio\Scripts\SiteScript;
use Flute\Core\Modules\Studio\Scripts\SiteScriptLint;
use Flute\Core\Wire\Contracts\StaffSurface;

/**
 * The site script draft for the editor: read, the `sheet` fragment, lint, save and reset.
 * Owner only: checked in authorize and again in every handler.
 */
final class StudioScriptsSurface implements StaffSurface
{
    public const SURFACE_ID = 'studio.scripts';

    public const EVENT_STATE = 'studio:scripts.state';

    public const EVENT_LINT = 'studio:scripts.lint';

    /** `{script, revision, max}` as JSON in the body: 64 KB outgrows a response header. */
    public const FRAGMENT_SHEET = 'sheet';

    public function __construct(
        private readonly SiteScript $script,
    ) {
    }

    public function id(): string
    {
        return self::SURFACE_ID;
    }

    public function authorize(PageContext $context): bool
    {
        return $context->can(SiteScript::PERMISSION);
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return (new ActionRegistry())
            ->register($this->action('read', fn(): ActionResult => $this->emit('ok'))->readOnly())
            ->register(
                $this->action('lint', static fn(PageContext $ctx): ActionResult => ActionResult::make()->event(self::EVENT_LINT, [
                    'diagnostics' => self::diagnostics(self::text($ctx)),
                ]))->readOnly(),
            )
            // Code for every page, even as a draft: a confirmed login, like activating a theme.
            ->register(
                $this->action('save', fn(PageContext $ctx): ActionResult => $this->guard(
                    fn(): array => $this->script->save(self::text($ctx), self::revision($ctx)),
                    self::text($ctx),
                ))->requiresElevation(),
            )
            ->register(
                $this->action('reset', fn(PageContext $ctx): ActionResult => $this->guard(
                    fn(): array => $this->script->reset(self::revision($ctx)),
                    '',
                ))->requiresElevation(),
            );
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        if ($fragmentId !== self::FRAGMENT_SHEET || !$this->authorize($context)) {
            return null;
        }

        $json = json_encode(
            ['script' => $this->script->draft(), 'revision' => $this->script->revision(), 'max' => SiteScript::MAX],
            JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
            | JSON_HEX_TAG
            | JSON_HEX_AMP
            | JSON_INVALID_UTF8_SUBSTITUTE,
        );

        return $json === false ? null : $json;
    }

    /** @return list<array{line: int, code: string, severity: string, message: string}> */
    public static function diagnostics(string $script): array
    {
        return array_map(static fn(array $row): array => [
            'line' => $row['line'],
            'code' => $row['code'],
            'severity' => 'error',
            'message' => __('studio.scripts.lint.' . $row['code'], ['what' => $row['what']]),
        ], SiteScriptLint::run(trim($script)));
    }

    /** @param callable(PageContext): ActionResult $handler */
    private function action(string $name, callable $handler): ActionDescriptor
    {
        return ActionDescriptor::make($name)
            ->authorize(SiteScript::PERMISSION)
            ->handler(fn(PageContext $ctx): ActionResult => $this->authorize($ctx)
                ? $handler($ctx)
                : ActionResult::make()->toast(__('def.permission_denied'), 'error'));
    }

    /** @param callable(): array{before: int, after: int} $mutation */
    private function guard(callable $mutation, string $script): ActionResult
    {
        try {
            $done = $mutation();
        } catch (StaleRevisionException) {
            return $this->emit('stale')->toast(__('studio.theme.stale'), 'error');
        } catch (\InvalidArgumentException $e) {
            // `detail` stays English (AI tools read it); `diagnostics` are for the admin.
            return $this->emit('invalid', [
                'detail' => $e->getMessage(),
                'diagnostics' => self::diagnostics($script),
            ])->toast(__('studio.scripts.invalid'), 'error');
        }

        return $this->emit('saved', ['before' => $done['before']]);
    }

    /** Lean on purpose: the text travels in the `sheet` fragment, not in a header. */
    private function emit(string $status, array $extra = []): ActionResult
    {
        return ActionResult::make()->event(self::EVENT_STATE, [
            'status' => $status,
            'revision' => $this->script->revision(),
            'bytes' => strlen($this->script->draft()),
            'max' => SiteScript::MAX,
        ] + $extra);
    }

    /** A missing revision is 0: stale on anything but a fresh layer, never an unchecked write. */
    private static function revision(PageContext $context): int
    {
        $revision = $context->input('revision', 0); // @mago-expect analysis:mixed-assignment — request input is untyped

        return is_numeric($revision) ? (int) $revision : 0;
    }

    private static function text(PageContext $context): string
    {
        $value = $context->input('script', ''); // @mago-expect analysis:mixed-assignment — request input is untyped

        return is_scalar($value) ? (string) $value : '';
    }
}
