<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform;

use Closure;
use Flute\Admin\Platform\Contracts\Fieldable;
use Flute\Admin\Platform\Exceptions\FieldRequiredAttributeException;
use Flute\Admin\Platform\Traits\IsVisible;
use Flute\Core\Traits\Makeable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\Factory;
use Illuminate\Support\Str;
use Illuminate\Support\Traits\Conditionable;
use Illuminate\Support\Traits\Macroable;
use Illuminate\View\ComponentAttributeBag;
use Illuminate\View\View;
use Throwable;

class Field implements Fieldable, Htmlable
{
    use IsVisible, Conditionable, Macroable, Makeable {
        Macroable::__call as macroCall;
    }

    /**
     * @var string
     */
    protected $view;

    /**
     * @var array
     */
    protected $attributes = [
        'value' => null,
        'yoyo' => false,
    ];

    /**
     * @var array
     */
    protected $required = [
        'name',
    ];

    /**
     * @var Closure|string|null
     */
    protected $typeForm;

    /**
     * @var array
     */
    protected $translations = [
        'title',
        'placeholder',
        'help',
    ];

    /**
     * @var array
     */
    protected $universalAttributes = [
        'accesskey',
        'class',
        'dir',
        'hidden',
        'id',
        'lang',
        'spellcheck',
        'style',
        'tabindex',
        'title',
        'xml:lang',
        'autocomplete',
        'data-*',
        'aria-*',
        'yoyo:*',
        'yoyo',
        'target',
    ];

    /**
     * @var array
     */
    protected $inlineAttributes = [];

    /**
     * @var Closure[]
     */
    private $beforeRender = [];

    /**
     * @return $this|mixed|static
     */
    public function __call(string $method, array $parameters)
    {
        if (static::hasMacro($method)) {
            return $this->macroCall($method, $parameters);
        }

        $arguments = collect($parameters)->map(static fn($argument) => $argument instanceof Closure
            ? $argument()
            : $argument);

        if (method_exists($this, $method)) {
            $this->$method($arguments);
        }

        return $this->set($method, $arguments->first() ?? true);
    }

    public function value(mixed $value): self
    {
        return $this->set('value', $value);
    }

    public function set(string $key, $value = true): self
    {
        $this->attributes[$key] = $value;

        return $this;
    }

    /**
     * Renders the field.
     *
     * @throws Throwable
     *
     * @return Factory|View|mixed|void
     */
    public function render()
    {
        if (!$this->isVisible()) {
            return;
        }

        $this
            ->ensureRequiredAttributesArePresent()
            ->customizeFieldName()
            ->updateFieldValue()
            ->runBeforeRender()
            ->translateAttributes()
            ->generateId();

        return view($this->view, array_merge($this->getAttributes(), [
            'attributes' => $this->getAllowAttributes(),
            'dataAttributes' => $this->getAllowDataAttributes(),
            'typeForm' => $this->typeForm ?? $this->vertical()->typeForm,
        ]));
    }

    public function getAttributes(): array
    {
        return $this->attributes;
    }

    /**
     * Generates a field ID if not already set.
     *
     * @return static Returns the current instance for method chaining.
     */
    public function generateId(): self
    {
        if (!empty($this->get('id'))) {
            return $this;
        }

        $slug = collect([
            'field',
            $this->get('lang'),
            $this->get('name'),
            sha1((string) json_encode($this->getAttributes())),
        ])->implode('-');

        return $this->set('id', Str::slug($slug));
    }

    /**
     * @param mixed|null $value
     *
     * @return static|mixed|null
     */
    public function get(string $key, $value = null)
    {
        return $this->attributes[$key] ?? $value;
    }

    /**
     * @return static
     */
    public function vertical(): self
    {
        $this->typeForm = 'admin::partials.fields.vertical';

        return $this;
    }

    /**
     * Use clear layout for the field.
     * @return static
     */
    public function clear(): self
    {
        $this->typeForm = 'admin::partials.fields.clear';

        return $this;
    }

    /**
     * Use horizontal layout for the field.
     * @return static
     */
    public function horizontal(): self
    {
        $this->typeForm = 'admin::partials.fields.horizontal';

        return $this;
    }

    /**
     * Displaying an item without titles or additional information.
     *
     * @return $this
     */
    public function withoutFormType(): self
    {
        $this->typeForm = static fn(array $attributes) => $attributes['slot'];

        return $this;
    }

    public function hr(): self
    {
        $this->set('hr');

        return $this;
    }

    /**
     * @param Closure $closure The closure to be executed before rendering.
     *
     * @return static
     */
    public function addBeforeRender(Closure $closure)
    {
        $this->beforeRender[] = $closure;

        return $this;
    }

    /**
     * Runs the addBeforeRender() closures, bound to this field.
     */
    public function runBeforeRender(): self
    {
        foreach ($this->beforeRender as $before) {
            $before->call($this);
        }

        return $this;
    }

    public function popover(string $text): self
    {
        $this->set('popover', $text);

        return $this;
    }

    /** @return $this */
    public function yoyo()
    {
        $this->set('yoyo', true);

        return $this;
    }

    /**
     * @throws Throwable
     */
    public function __toString(): string
    {
        $view = $this->render();

        if (is_string($view)) {
            return $view;
        }

        if (is_a($view, View::class)) {
            return (string) $view->render();
        }

        return '';
    }

    /**
     * @throws Throwable
     *
     * @return string
     */
    public function toHtml()
    {
        return $this->render()->toHtml();
    }

    /**
     * @throws FieldRequiredAttributeException if any required attribute is missing.
     *
     * @return static Returns the current instance for method chaining.
     */
    protected function ensureRequiredAttributesArePresent(): self
    {
        collect($this->required)
            ->filter(fn($attribute) => !array_key_exists($attribute, $this->attributes))
            ->each(static function ($attribute) {
                throw new FieldRequiredAttributeException($attribute);
            });

        return $this;
    }

    /**
     * Memoized allow-list matches: Str::is() compiles a regex per call, and listing screens repeat the same pairs hundreds of times.
     *
     * @var array<string, bool>
     */
    private static array $allowAttributeCache = [];

    protected function getAllowAttributes(): ComponentAttributeBag
    {
        $allow = array_merge($this->universalAttributes, $this->inlineAttributes);
        $allowKey = implode('|', $allow);

        $attributes = collect($this->getAttributes())
            ->filter(
                static fn($value, $attribute) => self::$allowAttributeCache[$allowKey . "\0" . $attribute] ??= Str::is(
                    $allow,
                    $attribute,
                ),
            )
            ->toArray();

        return ( new ComponentAttributeBag() )->merge($attributes);
    }

    protected function getAllowDataAttributes(): ComponentAttributeBag
    {
        return $this->getAllowAttributes()->filter(static fn($value, $key) => Str::startsWith($key, 'data-'));
    }

    /**
     * Name becomes "prefix[lang]name", "prefixname" or "lang[name]", depending on which of prefix and language are set.
     *
     * @return static Returns the current instance for method chaining.
     */
    protected function customizeFieldName(): self
    {
        $name = $this->get('name');
        $prefix = $this->get('prefix');
        $lang = $this->get('lang');

        if ($prefix !== null && $lang !== null) {
            return $this->set('name', $prefix . '[' . $lang . ']' . $name);
        }

        if ($prefix !== null) {
            return $this->set('name', $prefix . $name);
        }

        if ($lang !== null) {
            return $this->set('name', $lang . '[' . $name . ']');
        }

        return $this;
    }

    /**
     * @return static Returns the current instance for method chaining.
     */
    protected function updateFieldValue(): self
    {
        $value = $this->get('value');

        if ($value instanceof Closure) {
            $value = $value($this->attributes);
        }

        return $this->set('value', $value);
    }

    /**
     * @return static
     */
    private function translateAttributes(): self
    {
        $lang = $this->get('lang');

        collect($this->attributes)
            ->intersectByKeys(array_flip($this->translations))
            ->each(function ($value, $key) use ($lang) {
                $this->set($key, is_string($value) ? __($value, [], $lang) : $value);
            });

        return $this;
    }
}
