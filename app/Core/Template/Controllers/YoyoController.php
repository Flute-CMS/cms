<?php

declare(strict_types = 1);

namespace Flute\Core\Template\Controllers;

use Clickfwd\Yoyo\Component;
use Clickfwd\Yoyo\Yoyo;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\ExceptionReporter;
use Flute\Core\Template\Template;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class YoyoController extends BaseController
{
    public function handle(Template $template): Response
    {
        // Live components bypass csrf on GET/HEAD, and GET actions are CSRF-able: only read-only render and refresh are allowed off POST.
        if (!request()->isMethod('POST')) {
            $parts = array_filter(explode('/', (string) $this->param('component', '')));
            $action = $parts[1] ?? 'render';

            if (!in_array($action, ['render', 'refresh'], true)) {
                return response()->error(405, 'Method Not Allowed');
            }
        }

        // Only registered component classes may be reached over the wire: any Blade view would become a reflected-XSS vector.
        $name = explode('/', (string) $this->param('component', ''))[0];
        if (!self::isRegisteredComponent($name)) {
            return response()->error(404, __('def.page_not_found'));
        }

        try {
            $this->normalizeYoyoRequest();

            return response()->make($template->getYoyo()->update());
        } catch (HttpExceptionInterface $e) {
            return response()->error($e->getStatusCode(), $e->getMessage() ?: __('def.permission_denied'));
        } catch (Throwable $e) {
            if (is_debug()) {
                throw $e;
            }

            $msg = $e->getMessage();
            if (stripos($msg, 'component name or action') !== false) {
                return response()->error(400, 'Bad request');
            }

            ExceptionReporter::report($e, 'yoyo.update');

            return response()->error(500, __('def.unknown_error'));
        }
    }

    public static function isRegisteredComponent(string $name): bool
    {
        // ponytail: Yoyo keeps its registry private with no getter; reflection reads it.
        $registered = ( new ReflectionProperty(Yoyo::class, 'registeredComponents') )->getValue();
        $class = is_array($registered) ? $registered[$name] ?? null : null;

        return is_string($class) && is_subclass_of($class, Component::class);
    }

    private function normalizeYoyoRequest(): void
    {
        $this->normalizeJsonParam('actionArgs');
        $this->normalizeJsonParam('eventParams');
    }

    /** Route attribute, then query, then body. */
    private function param(string $key, mixed $default = null): mixed
    {
        $request = request();

        return (
            $request->attributes->get($key) ?? $request->query->all()[$key] ?? $request->request->all()[$key]
            ?? $default
        );
    }

    private function normalizeJsonParam(string $key): void
    {
        $value = $this->param($key);

        if (!is_string($value)) {
            return;
        }

        $value = trim($value);

        if ($value === '') {
            request()->request->set($key, []);

            return;
        }

        $decoded = json_decode($value, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return;
        }

        if (!is_array($decoded)) {
            $decoded = $decoded === null ? [] : [$decoded];
        }

        request()->request->set($key, $decoded);
    }
}
