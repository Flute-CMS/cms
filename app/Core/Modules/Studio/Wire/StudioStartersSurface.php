<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Wire;

use Flute\Admin\Support\AdminAuditRecorder;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Exceptions\ElevationRequiredException;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Document\StaleRevisionException;
use Flute\Core\Modules\Studio\Starters\StarterApplier;
use Flute\Core\Modules\Studio\Starters\StarterPartialException;
use Flute\Core\Wire\Contracts\StaffSurface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Starters: what a starter would change (`pending`) and applying it (`apply`); `publish=1` also needs the publish right.
 */
final class StudioStartersSurface implements StaffSurface
{
    public const SURFACE_ID = 'studio.starters';

    public const EVENT_STATE = 'studio:starters.state';

    public const PERMISSION = 'sections.edit';

    public const THEME = 'sections.theme';

    public function __construct(
        private readonly StarterApplier $applier,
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
            ->register(ActionDescriptor::make('pending')
                ->readOnly()
                ->handler(fn(PageContext $ctx) => $this->pending($ctx)))
            ->register(ActionDescriptor::make('apply')->handler(fn(PageContext $ctx) => $this->apply($ctx)));
    }

    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        return null;
    }

    private function pending(PageContext $context): ActionResult
    {
        $key = $this->key($context);
        $rows = $this->applier->plan($key);

        return (
            $rows === null
                ? $this->failure('missing', __('studio-kit.starters.missing'))
                : $this->emit([
                    'status' => 'plan',
                    'key' => $key,
                    'pages' => $rows,
                    'theme' => $context->can(self::THEME),
                    'publish' => $context->can(StudioSiteSurface::PUBLISH),
                ])
        );
    }

    /** @mago-ignore analysis:less-specific-nested-argument-type — untyped JSON / container data, narrowed where read */
    private function apply(PageContext $context): ActionResult
    {
        $roles = $context->input('roles', []); // @mago-expect analysis:mixed-assignment — request input is untyped
        $roles = array_values(array_filter(is_array($roles) ? $roles : explode(',', (string) $roles), 'is_string'));
        $theme = $context->can(self::THEME) && (string) $context->input('theme', '') === '1';
        $publish = $context->can(StudioSiteSurface::PUBLISH) && (string) $context->input('publish', '') === '1';

        try {
            $result = $this->applier->apply(
                $this->key($context),
                $roles,
                $theme,
                $publish,
                StudioSiteSurface::allowed('components', $context->can(...)),
            );
        } catch (StarterPartialException $e) {
            $cause = $e->getPrevious() ?? $e;
            logs('sections')->warning('studio.starter_failed', [
                'error' => self::reason($cause),
                'kept' => $e->kept,
                'exception' => $cause,
            ]);

            return $this->failure('partial', self::failed($cause, $context));
        } catch (AccessDeniedHttpException) {
            return $this->failure('forbidden', __('studio.site.errors.forbidden'));
        } catch (StaleRevisionException) {
            return $this->failure('stale', __('studio-kit.starters.stale'));
        } catch (SectionDocumentException $e) {
            logs('sections')->warning('studio.starter_invalid', ['errors' => $e->errors]);

            return $this->failure('invalid', self::failed($e, $context));
        } catch (\InvalidArgumentException $e) {
            logs('sections')->warning('studio.starter_invalid', ['error' => $e->getMessage()]);

            return $this->failure('invalid', self::failed($e, $context));
        } catch (ElevationRequiredException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            logs('sections')->warning('studio.starter_failed', ['error' => $e->getMessage(), 'exception' => $e]);

            return $this->failure(
                'failed',
                $e->getMessage() === StarterApplier::NO_CHECKPOINT
                    ? __('studio-kit.starters.no_checkpoint')
                    : self::failed($e, $context),
            );
        }

        if ($result === null) {
            return $this->failure('missing', __('studio-kit.starters.missing'));
        }

        ( new AdminAuditRecorder() )->record('studio.apply', 'studio_starter', null, [
            'starter' => $this->key($context),
        ]);

        $answer = $this->emit(['status' => 'applied'] + $result);

        return $result['held'] === [] ? $answer : $answer->toast(__('studio-kit.starters.held'), 'warning');
    }

    /** The cause can quote a query or a path, so only the site's owner reads it. */
    private static function failed(\Throwable $cause, PageContext $context): string
    {
        $message = __('studio-kit.starters.failed');

        return $context->can('admin.boss')
            ? $message . ' ' . __('studio-kit.starters.reason', ['reason' => self::reason($cause)])
            : $message;
    }

    private static function reason(\Throwable $cause): string
    {
        $text = $cause instanceof SectionDocumentException
            ? (string) json_encode($cause->errors, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : $cause->getMessage();

        return mb_strimwidth($text !== '' ? $text : $cause::class, 0, 300, '…');
    }

    private function key(PageContext $context): string
    {
        $key = $context->input('key', ''); // @mago-expect analysis:mixed-assignment — request input is untyped

        return is_string($key) ? $key : '';
    }

    private function emit(array $payload): ActionResult
    {
        return ActionResult::make()->event(self::EVENT_STATE, $payload);
    }

    private function failure(string $status, string $message): ActionResult
    {
        return ActionResult::make()
            ->toast($message, 'error')
            ->event(self::EVENT_STATE, [
                'status' => $status,
                'message' => $message,
            ]);
    }
}
