<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Layouts;

use Flute\Admin\Platform\Commander;
use Flute\Admin\Platform\Layout;
use Flute\Admin\Platform\Repository;
use Flute\Core\Support\FluteStr;

class Modal extends Layout
{
    use Commander;

    public const SIZE_XL = 'xl';

    public const SIZE_LG = 'lg';

    public const SIZE_SM = 'sm';

    public const TYPE_CENTER = '';

    public const TYPE_RIGHT = 'right';

    /**
     * @var string
     */
    protected $type = self::TYPE_CENTER;

    /**
     * @var string
     */
    protected $size;

    /**
     * @var string
     */
    protected $template = 'admin::partials.layouts.modal';

    /** @var Repository */
    protected $repository;

    public function __construct(Repository $repository, array $layouts = [])
    {
        $this->variables = [
            'apply' => __('def.apply'),
            'close' => __('def.close'),
            'size' => '',
            'type' => self::TYPE_CENTER,
            'modalId' => $repository->get('modalId'),
            'key' => FluteStr::slug($repository->get('modalId')),
            'params' => $repository->get('modalParams') !== null ? $repository->get('modalParams')->toArray() : [],
            'title' => $repository->get('modalId'),
            'commandBar' => [],
            'withoutApplyButton' => false,
            'withoutCloseButton' => false,
            'removeOnClose' => true,
            'open' => true,
            'method' => null,
        ];

        $this->layouts = $layouts;
        $this->query = $repository;
    }

    public function getSlug(): string
    {
        return $this->variables['key'];
    }

    public function right(): self
    {
        $this->variables['type'] = self::TYPE_RIGHT;

        return $this;
    }

    /**
     * @return mixed
     */
    public function build(Repository $repository)
    {
        return $this->buildAsDeep($repository);
    }

    public function applyButton(string $text): self
    {
        $this->variables['apply'] = $text;

        return $this;
    }

    public function removeOnClose(bool $close = true): self
    {
        $this->variables['removeOnClose'] = $close;

        return $this;
    }

    public function withoutApplyButton(bool $withoutApplyButton = true): self
    {
        $this->variables['withoutApplyButton'] = $withoutApplyButton;

        return $this;
    }

    public function withoutCloseButton(bool $withoutCloseButton = true): self
    {
        $this->variables['withoutCloseButton'] = $withoutCloseButton;

        return $this;
    }

    public function closeButton(string $text): self
    {
        $this->variables['close'] = $text;

        return $this;
    }

    public function size(string $class): self
    {
        $this->variables['size'] = $class;

        return $this;
    }

    public function type(string $class): self
    {
        $this->variables['type'] = $class;

        return $this;
    }

    public function method(string $method): self
    {
        $this->variables['method'] = $method;

        return $this;
    }

    public function title(string $title): self
    {
        $this->variables['title'] = $title;

        return $this;
    }

    public function params(array $params): self
    {
        $this->variables['params'] = $params;

        return $this;
    }

    /**
     * @return $this
     */
    public function open(bool $status = true): self
    {
        $this->variables['open'] = $status;

        return $this;
    }
}
