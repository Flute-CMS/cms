<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Actions;

use Flute\Admin\Platform\Action;
use Flute\Admin\UI\Support\UrlSanitizer;
use InvalidArgumentException;

class Button extends Action
{
    /**
     * @var string
     */
    protected $view = 'admin::components.button';

    /**
     * @var array
     */
    protected $attributes = [
        'class' => null,
        'type' => null,
        'yoyo:on' => null,
        'yoyo:ignore' => false,
        'hx-params' => null,
        'novalidate' => false,
        'method' => null,
        'modal' => null,
        'icon' => null,
        'action' => null,
        'confirm' => null,
        'parameters' => [],
        'withLoading' => true,
        'href' => null,
        'isLink' => false,
        'submit' => false,
        'disabled' => false,
        'size' => 'medium',
        'tooltip' => null,
        'baseClasses' => 'btn',
    ];

    /**
     * @var array
     */
    protected $inlineAttributes = [
        'form',
        'formaction',
        'formenctype',
        'formmethod',
        'formnovalidate',
        'formtarget',
        'type',
        'autofocus',
        'disabled',
        'tabindex',
        'hx-params',
        'hx-*',
    ];

    /**
     * @var string
     */
    protected $slot = '';

    public function slot(string $content): self
    {
        $this->slot = $content;

        return $this;
    }

    public function baseClasses(string $classes): self
    {
        return $this->set('baseClasses', $classes);
    }

    public function set(string $key, $value = true): self
    {
        if (in_array($key, $this->inlineAttributes)) {
            $this->attributes[$key] = $value;
        } else {
            $this->attributes[$key] = $value;
        }

        return $this;
    }

    public function novalidate(bool $novalidate = true): self
    {
        return $this->set('formnovalidate', $novalidate ? 'formnovalidate' : null);
    }

    public function method(string $name, array $parameters = []): self
    {
        $this->set('yoyo:post', $name);
        if (!empty($parameters)) {
            $this->parameters($parameters);
        }

        return $this;
    }

    public function redirect(string $url, string $target = '_self'): self
    {
        $this->yoyoIgnore(true);
        $this->href($url);
        $this->set('target', $target);
        $this->set('yoyo:on', 'click');
        $this->set('hx-include', 'none');
        $this->set('hx-params', 'not yoyo-id');
        $this->set('swap', true);

        return $this;
    }

    public function yoyoSwap(bool $swap = true): self
    {
        $this->set('swap', $swap);

        return $this;
    }

    public function yoyoIgnore(bool $ignore = true): self
    {
        $this->set('yoyo:ignore', $ignore);

        return $this;
    }

    public function modal(string $modalFunc, array $parameters = []): self
    {
        $encryptedParams = encrypt()->encrypt($parameters);
        $this->set('yoyo:post', "openModal('{$modalFunc}', '{$encryptedParams}')");

        return $this;
    }

    public function parameters(array|object $parameters): self
    {
        $parameters = is_array($parameters)
            ? array_filter($parameters, static fn($value) => $value !== null && $value !== '')
            : $parameters;

        return $this->set('yoyo:vals', json_encode($parameters));
    }

    public function icon(string $icon): self
    {
        return $this->set('icon', $icon);
    }

    public function action(string $action): self
    {
        return $this->set('action', $action);
    }

    public function confirm(string $message, string $type = 'error'): self
    {
        return $this->set('confirm', $message)->set('yoyo:on', 'confirmed')->set('confirmType', $type);
    }

    public function withLoading(bool $withLoading = true): self
    {
        return $this->set('withLoading', $withLoading);
    }

    public function addClass(mixed $classes): self
    {
        if (is_array($classes)) {
            $classes = implode(' ', $classes);
        }

        $existing = $this->attributes['class'] ?? '';
        $this->attributes['class'] = trim($existing . ' ' . $classes);

        return $this;
    }

    public function disabled(bool $disabled = true): self
    {
        return $this->set('disabled', $disabled);
    }

    public function href(string $href): self
    {
        $this->assertSafeHref($href);

        return $this->set('href', $href)->set('target', '_blank')->yoyoIgnore(true)->set('isLink', true);
    }

    public function size(string $size): self
    {
        return $this->set('size', $size);
    }

    public function tooltip(string $tooltip): self
    {
        return $this->set('tooltip', $tooltip);
    }

    public function fullWidth(): self
    {
        return $this->addClass('w-100');
    }

    private function assertSafeHref(string $href): void
    {
        if (trim($href) !== '' && !UrlSanitizer::isSafe($href)) {
            throw new InvalidArgumentException('Unsafe button href scheme.');
        }
    }
}
