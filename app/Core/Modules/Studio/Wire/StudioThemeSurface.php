<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Wire;

use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Sections\Document\StaleRevisionException;
use Flute\Core\Modules\Studio\Fonts\FontCatalog;
use Flute\Core\Modules\Studio\Fonts\FontRegistry;
use Flute\Core\Modules\Studio\Fonts\FontUploader;
use Flute\Core\Modules\Studio\Fonts\FontUploadException;
use Flute\Core\Modules\Studio\Skin\SkinEditor;
use Flute\Core\Modules\Studio\Skin\SkinSchema;
use Flute\Core\Wire\Contracts\StaffSurface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class StudioThemeSurface implements StaffSurface
{
    public const SURFACE_ID = 'studio.theme';

    public const PERMISSIONS = ['sections.edit', 'sections.theme'];

    public const EVENT_STATE = 'studio:theme.state';

    public const EVENT_FONT = 'studio:theme.font';

    public const FILE_FIELD = 'font';

    public function __construct(
        private readonly SkinEditor $editor,
        private readonly FontUploader $uploader,
        private readonly FontCatalog $catalog,
    ) {
    }

    public static function isEditor(): bool
    {
        return !is_cli() && function_exists('user') && user()->isLoggedIn() && user()->canAny(self::PERMISSIONS);
    }

    public function id(): string
    {
        return self::SURFACE_ID;
    }

    public function authorize(PageContext $context): bool
    {
        return function_exists('user') && user()->canAny(self::PERMISSIONS);
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return (new ActionRegistry())
            ->register(ActionDescriptor::make('update')
                ->authorize('sections.theme')
                ->handler(fn(PageContext $ctx) => $this->update($ctx)))
            ->register(ActionDescriptor::make('reset')
                ->authorize('sections.theme')
                ->handler(fn(PageContext $ctx) => $this->reset($ctx)))
            ->register(ActionDescriptor::make('upload-font')
                ->authorize('sections.theme')
                ->handler(fn(PageContext $ctx) => $this->uploadFont($ctx)))
            ->register(ActionDescriptor::make('delete-font')
                ->authorize('sections.theme')
                ->handler(fn(PageContext $ctx) => $this->deleteFont($ctx)))
            ->register(ActionDescriptor::make('state')
                ->readOnly()
                ->handler(fn() => $this->state()));
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        return null;
    }

    private function update(PageContext $context): ActionResult
    {
        return $this->guard(function () use ($context): array {
            $revision = $this->revision($context);
            $preset = $this->text($context, 'preset');

            if ($preset !== '') {
                $this->editor->selectPreset($preset, $revision, keepEdits: false);
            } else {
                $this->editor->patch(
                    $this->text($context, 'control'),
                    $this->text($context, 'value'),
                    $this->scheme($context),
                    $revision,
                );
            }

            return ['status' => 'draft'];
        });
    }

    private function reset(PageContext $context): ActionResult
    {
        return $this->guard(function () use ($context): array {
            $control = $this->text($context, 'control');
            $this->editor->reset($control === '' ? null : $control, $this->scheme($context), $this->revision($context));

            return ['status' => 'draft'];
        });
    }

    /** Re-read after an undo rewound the layer from outside this surface. */
    private function state(): ActionResult
    {
        return ActionResult::make()->event(self::EVENT_STATE, $this->payload('draft'));
    }

    private function uploadFont(PageContext $context): ActionResult
    {
        $file = $this->file();

        if ($file === null) {
            return $this->fontError(FontUploadException::REASON_FORMAT);
        }

        $name = $this->text($context, 'family');
        $name = $name === '' ? pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME) : $name;

        try {
            $family = $this->uploader->upload(
                $file,
                FontRegistry::sanitizeFamily($name),
                $this->text($context, 'weight'),
                $this->text($context, 'style'),
            );
        } catch (FontUploadException $exception) {
            return $this->fontError($exception->reason());
        }

        return ActionResult::make()->event(self::EVENT_FONT, [
            'action' => 'added',
            'family' => $this->catalog->item($family),
            'css' => $this->catalog->face($family),
        ]);
    }

    private function deleteFont(PageContext $context): ActionResult
    {
        $slug = $this->text($context, 'slug');

        if ($slug === '' || !$this->uploader->remove($slug)) {
            return $this->fontError('missing');
        }

        return ActionResult::make()
            ->event(self::EVENT_FONT, ['action' => 'removed', 'slug' => $slug])
            ->toast(__('studio.fonts.removed'), 'success');
    }

    private function fontError(string $reason): ActionResult
    {
        return ActionResult::make()->event(self::EVENT_FONT, [
            'action' => 'failed',
            'reason' => $reason,
            'message' => __('studio.fonts.errors.' . $reason),
        ]);
    }

    private function file(): ?UploadedFile
    {
        if (!function_exists('request')) {
            return null;
        }

        $file = request()->files->get(self::FILE_FIELD);

        return $file instanceof UploadedFile && $file->isValid() ? $file : null;
    }

    private function guard(callable $mutation): ActionResult
    {
        try {
            $outcome = $mutation();
        } catch (StaleRevisionException) {
            return ActionResult::make()
                ->toast(__('studio.theme.stale'), 'error')
                ->event(self::EVENT_STATE, $this->payload('stale'));
        }

        $result = ActionResult::make()->event(self::EVENT_STATE, $this->payload((string) $outcome['status']));

        return isset($outcome['toast']) ? $result->toast((string) $outcome['toast'], 'success') : $result;
    }

    private function payload(string $status): array
    {
        $payload = $this->editor->payload();
        $payload['status'] = $status;
        $payload['time'] = date('H:i');

        return $payload;
    }

    private function revision(PageContext $context): int
    {
        $revision = $context->input('revision', 0);

        return is_numeric($revision) ? (int) $revision : 0;
    }

    private function scheme(PageContext $context): ?string
    {
        $scheme = $this->text($context, 'scheme');

        return in_array($scheme, SkinSchema::SCHEMES, true) ? $scheme : null;
    }

    private function text(PageContext $context, string $key): string
    {
        $value = $context->input($key, '');

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
