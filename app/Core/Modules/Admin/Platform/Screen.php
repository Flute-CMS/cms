<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform;

use Clickfwd\Yoyo\ClassHelpers;
use Clickfwd\Yoyo\Exceptions\BypassRenderMethod;
use Clickfwd\Yoyo\YoyoHelpers;
use Flute\Admin\Platform\Concerns\HandlesScreenExport;
use Flute\Admin\Platform\Concerns\HandlesScreenModals;
use Flute\Admin\Platform\Concerns\SignsScreenState;
use Flute\Admin\Platform\Contracts\ScreenInterface;
use Flute\Admin\Platform\Layouts\LayoutFactory;
use Flute\Admin\Support\ScreenDownload;
use Flute\Core\Contracts\FluteComponentInterface;
use Flute\Core\Support\FluteComponent;
use Illuminate\Support\Arr;
use ReflectionNamedType;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use TypeError;

/**
 * Base class for creating screens in the admin panel.
 */
abstract class Screen extends FluteComponent implements ScreenInterface
{
    use HandlesScreenExport;
    use HandlesScreenModals;
    use SignsScreenState;

    /**
     * Never restored from request data: they gate access and rendering, so a crafted POST must not overwrite them.
     */
    private const PROTECTED_PROPERTIES = [
        'name',
        'description',
        'permission',
        'modalId',
        'modalParams',
        'slug',
        'js',
        'css',
        'isEditMode',
    ];

    /** @var string|null */
    public $modalId = null;

    /** @var string|null */
    public $slug = null;

    /** @var \Illuminate\Support\Collection<array-key, mixed>|null */
    public $modalParams = null;

    /** @var list<string> */
    public $js = [];

    /** @var list<string> */
    public $css = [];

    protected bool $stateTampered = false;

    /** @var list<mixed> */
    protected $additionalLayouts = [];

    /**
     * Restores public props from Yoyo POST data so mount() sees identifiers like $userId on /admin/live.
     *
     * SECURITY: Properties listed in PROTECTED_PROPERTIES / protectedProperties()
     * are never overwritten from request data to prevent privilege escalation.
     */
    public function boot(array $variables, array $attributes): FluteComponentInterface
    {
        // Yoyo runs mount() and the action right after boot(): a screen the user may not open stops here,
        // before mount() queries anything; the screen route turns this into the 403 page.
        if (!$this->checkAccess()) {
            throw new AccessDeniedHttpException();
        }

        $this->variables = $variables;
        $this->attributes = $attributes;
        $this->validator = validator();

        foreach ($variables as $key => $value) {
            if (property_exists($this, $key)) {
                $this->assignScalarCoerced($key, $value);
            }
        }

        $requestData = $this->request->all();
        if (is_array($requestData)) {
            $protected = array_flip($this->protectedProperties());
            foreach (ClassHelpers::getPublicProperties($this, Screen::class) as $property) {
                if (
                    isset($protected[$property])
                    || array_key_exists($property, $variables)
                    || !array_key_exists($property, $requestData)
                ) {
                    continue;
                }

                $this->assignScalarCoerced($property, $requestData[$property]);
            }

            // Signed props need a valid _stateHmac; omitting it must not bypass the check.
            $signedProps = $this->resolveSignedProperties();
            if (!empty($signedProps)) {
                $hasSignedInPost = false;
                foreach ($signedProps as $prop) {
                    if (array_key_exists($prop, $requestData)) {
                        $hasSignedInPost = true;
                        break;
                    }
                }

                $postedHmac = $requestData['_stateHmac'] ?? null;

                if ($hasSignedInPost && ( $postedHmac === null || !$this->verifyStateHmac($postedHmac) )) {
                    foreach ($signedProps as $prop) {
                        if (property_exists($this, $prop)) {
                            $this->resetSignedProperty($prop);
                        }
                    }

                    logs()->warning(
                        'Screen state HMAC ' . ( $postedHmac === null ? 'missing' : 'verification failed' ),
                        [
                            'screen' => static::class,
                            'ip' => request()->getClientIp(),
                        ],
                    );

                    $this->stateTampered = true;
                }
            }
        }

        $modalId = $this->request->get('modalId');
        if ($modalId !== null && $this->isAllowedModalMethod($modalId)) {
            $this->modalId = $modalId;
        }

        $modalParams = $this->request->get('modalParams');
        if ($modalParams !== null && $modalParams !== 'null' && is_string($modalParams)) {
            try {
                $decoded = encrypt()->decrypt($modalParams);
                $this->modalParams = collect(is_array($decoded) ? $decoded : []);
            } catch (\Throwable $e) {
                $this->modalParams = collect();
            }
        } else {
            $this->modalParams = null;
        }

        return $this;
    }

    /** A tampered signed prop goes back to its declared default; with none to fall back on, the request is refused. */
    private function resetSignedProperty(string $prop): void
    {
        $property = new ReflectionProperty($this, $prop);

        if ($property->hasDefaultValue()) {
            $this->{$prop} = $property->getDefaultValue();

            return;
        }

        if ($property->getType()?->allowsNull() ?? true) {
            $this->{$prop} = null;

            return;
        }

        throw new AccessDeniedHttpException();
    }

    /** @return void */
    public function loadJS(string $js)
    {
        $this->js[] = path($js);
    }

    /** @return void */
    public function loadCSS(string $css)
    {
        $this->css[] = path($css);
    }

    public function screenBaseView(): string
    {
        return 'admin::layouts.base';
    }

    public function name(): ?string
    {
        return property_exists($this, 'name') ? $this->name ?? null : null;
    }

    public function getJs(): array
    {
        return $this->js;
    }

    public function getCss(): array
    {
        return $this->css;
    }

    public function description(): ?string
    {
        return property_exists($this, 'description') ? $this->description ?? null : null;
    }

    public function popover(): ?string
    {
        return $this->get('popover');
    }

    public function permission(): ?iterable
    {
        return property_exists($this, 'permission') && isset($this->permission) ? Arr::wrap($this->permission) : null;
    }

    /** @return array<mixed> */
    public function commandBar()
    {
        return [];
    }

    abstract public function layout(): array;

    /** @return mixed */
    public function build(Repository $repository)
    {
        $repository->set('js', $this->getJs());

        return LayoutFactory::blank([
            $this->layout(),
            $this->additionalLayouts,
        ])->build($repository);
    }

    /** @return mixed */
    public function render()
    {
        if ($this->omitResponse) {
            throw new BypassRenderMethod($this->response->getStatusCode());
        }

        // Hidden inputs in base.blade.php carry these values; boot() checks the HMAC.
        $signedProps = $this->resolveSignedProperties();
        $signedValues = [];
        foreach ($signedProps as $prop) {
            if (property_exists($this, $prop)) {
                $signedValues[$prop] = $this->{$prop};
            }
        }
        $stateHmac = !empty($signedProps) ? $this->buildHmac($signedProps) : null;

        $repository = new Repository($this->viewVars());

        $repository->set('slug', $this->slug);

        if (!$this->checkAccess()) {
            $this->response->status(Response::HTTP_FORBIDDEN);

            return $this->view($this->screenBaseView(), [
                'screenName' => 'def.permission_denied',
                'screenDescription' => null,
                'screenPopover' => null,
                'screenCommandBar' => [],
                'screenLayouts' =>
                    '<section id="page-error-container"><div><h1>403</h1><p>'
                        . htmlspecialchars((string) __('def.permission_denied'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                        . '</p></div></section>',
                'screenStateHmac' => null,
                'screenSignedValues' => [],
                'js' => $this->getJs(),
                'css' => $this->getCss(),
            ]);
        }

        $exportFormat = request()->input('export');
        if ($exportFormat && in_array($exportFormat, ['csv', 'excel'])) {
            $download = $this->handleExport($repository, (string) $exportFormat);
            if ($download !== null) {
                throw new ScreenDownload($download);
            }
        }

        if ($this->modalId !== null) {
            if ($this->modalParams !== null) {
                $repository->set('modalParams', $this->modalParams);

                foreach ($this->modalParams as $key => $val) {
                    $repository->set($key, $val);
                }
            }

            $repository->set('modalId', $this->modalId);

            $modal = $this->{$this->modalId}($repository);

            if ($modal) {
                $this->additionalLayouts[] = $modal;
            }
        }

        return $this->view($this->screenBaseView(), [
            'screenName' => $this->name(),
            'screenDescription' => $this->description(),
            'screenPopover' => $this->popover(),
            'screenCommandBar' => $this->commandBar(),
            'screenLayouts' => $this->build($repository),
            'screenStateHmac' => $stateHmac,
            'screenSignedValues' => $signedValues,
            'js' => $this->getJs(),
            'css' => $this->getCss(),
        ]);
    }

    /** @return mixed */
    public function get(string $property, mixed $default = null)
    {
        $studlyProperty = YoyoHelpers::studly($property);

        if (method_exists($this, $computedMethodName = 'get' . $studlyProperty . 'Property')) {
            if (isset($this->computedPropertyCache[$property])) {
                return $this->computedPropertyCache[$property];
            }

            return $this->computedPropertyCache[$property] = $this->$computedMethodName();
        }

        return $default;
    }

    /** @return void */
    protected function clearOpcache()
    {
        if (function_exists('opcache_reset')) {
            opcache_reset();
        }
    }

    /**
     * Internal admin URLs redirect via Yoyo; script.js turns them into htmx.ajax() to keep the sidebar. Toasts arrive in the X-Toasts header.
     */
    protected function boostRedirect(string $url): void
    {
        $this->redirect($url);
    }

    protected function checkAccess(): bool
    {
        if (!user()->isLoggedIn()) {
            return false;
        }

        $permission = $this->permission();
        if ($permission === null) {
            return true;
        }

        return user()->can(is_array($permission) ? $permission : iterator_to_array($permission, false));
    }

    /**
     * @return string[]
     */
    protected function protectedProperties(): array
    {
        return self::PROTECTED_PROPERTIES;
    }

    /**
     * Route vars and POST values arrive as strings; coerce them as typed properties did before strict_types.
     */
    private function assignScalarCoerced(string $property, mixed $value): void
    {
        try {
            $this->{$property} = $value;
        } catch (TypeError) {
            $type = ( new ReflectionProperty($this, $property) )->getType();
            $name = $type instanceof ReflectionNamedType ? $type->getName() : null;
            if (
                is_scalar($value)
                && in_array($name, ['string', 'int', 'float', 'bool'], true)
                && ( $name === 'string' || $name === 'bool' || is_numeric($value) || is_bool($value) )
            ) {
                settype($value, $name);
                $this->{$property} = $value;
            }
        }
    }
}
