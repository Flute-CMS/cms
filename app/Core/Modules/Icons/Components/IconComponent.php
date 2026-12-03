<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Icons\Components;

use Flute\Core\Modules\Icons\Icon;
use Flute\Core\Modules\Icons\Services\IconFinder;
use Flute\Core\Modules\Icons\Services\IconSprite;
use Flute\Core\Template\FluteBladeApplication;
use Illuminate\Container\Container;
use Illuminate\Support\HtmlString;
use Illuminate\View\Component;
use Illuminate\View\ComponentAttributeBag;

class IconComponent extends Component
{
    private const DEFAULT_ROLE = 'img';

    private const DEFAULT_FILL = 'currentColor';

    /**
     * @var string|null
     */
    public $class;

    /**
     * @var string
     */
    public $width;

    /**
     * @var string
     */
    public $height;

    /**
     * @var string
     */
    public $role;

    /**
     * @var string
     */
    public $fill;

    /**
     * @var string
     */
    public $id;

    /**
     * @var string
     */
    public $path;

    protected IconFinder $finder;

    /** @var array<string, string> markup by icon and attributes; the files do not change while the process lives */
    private static array $drawn = [];

    public function __construct(
        string $path,
        ?string $id = null,
        ?string $class = null,
        ?string $width = null,
        ?string $height = null,
        string $role = self::DEFAULT_ROLE,
        string $fill = self::DEFAULT_FILL,
    ) {
        $finder = app(IconFinder::class);

        $this->path = IconFinder::canonical($path);
        $this->id = $id;
        $this->class = $class;
        $this->width = $width ?? $finder->getDefaultWidth();
        $this->height = $height ?? $finder->getDefaultHeight();
        $this->role = $role;
        $this->fill = $fill;
        $this->finder = $finder;
    }

    /** @return static */
    public static function resolve($data)
    {
        if (
            static::class === self::class
            && static::$componentsResolver === null
            && array_key_exists('path', $data)
            && ( $container = Container::getInstance() ) instanceof FluteBladeApplication
            && $container->usesComponentDefaults(self::class)
        ) {
            // Blade constructs directly when all parameters are present. Supply the optional ones using their defaults.
            $data += [
                'id' => null,
                'class' => null,
                'width' => null,
                'height' => null,
                'role' => self::DEFAULT_ROLE,
                'fill' => self::DEFAULT_FILL,
            ];
        }

        return parent::resolve($data);
    }

    public function render(): callable
    {
        return function (array $data = []): string {
            // Plain arrays: a page draws a hundred icons, and a Collection chain per icon was a measurable part of it.
            $extra = $data['attributes'] ?? [];
            $extra = match (true) {
                $extra instanceof ComponentAttributeBag => $extra->getAttributes(),
                is_array($extra) => $extra,
                default => iterator_to_array($extra),
            };

            $attributes = array_merge([
                'class' => $this->class,
                'width' => $this->width,
                'height' => $this->height,
                'role' => $this->role,
                'fill' => $this->fill,
                'id' => $this->id,
            ], $extra);
            // The same icon with the same attributes repeats down a list (an action per row): drawn once.
            $encoded = json_encode($attributes);
            if ($encoded === false) {
                return (string) ( new Icon($this->finder->loadFile($this->path)) )->setAttributes($attributes);
            }
            $key = IconSprite::context() . "\0" . $this->path . "\0" . $encoded;
            if (isset(self::$drawn[$key])) {
                return self::$drawn[$key];
            }
            if (count(self::$drawn) >= 2000) {
                self::$drawn = [];
            }

            return self::$drawn[$key] = IconSprite::reference((string) ( new Icon($this->finder->loadFile($this->path)) )->setAttributes(
                $attributes,
            ));
        };
    }

    /**
     * The SVG is final markup. Handed back as a string, the base class would look it up as a view name
     * and then compile it as a Blade template, for every icon on the page.
     */
    public function resolveView(): \Closure
    {
        $render = $this->render();

        return static fn(array $data = []): HtmlString => new HtmlString($render($data));
    }
}
