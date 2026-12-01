<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Fields\Concerns;

/**
 * Fluent layout and alignment setters for a table column.
 */
trait HasColumnLayout
{
    /**
     * @var string|int|null
     */
    protected $width;

    /**
     * @var string|null
     */
    protected $style;

    /**
     * @var string|null
     */
    protected $class;

    /**
     * @var string
     */
    protected $align = self::ALIGN_LEFT;

    /**
     * @var int
     */
    protected $colspan = 1;

    /**
     * @var string|null
     */
    protected $minWidth;

    /**
     * @param string|int $width
     */
    public function width($width): self
    {
        $this->width = $width;

        return $this;
    }

    public function minWidth(mixed $width): self
    {
        $this->minWidth = $width;

        return $this;
    }

    public function style(string $style): self
    {
        $this->style = $style;

        return $this;
    }

    public function class(string $class): self
    {
        $this->class = $class;

        return $this;
    }

    public function align(string $align): self
    {
        $this->align = $align;

        return $this;
    }

    public function alignLeft(): self
    {
        $this->align = self::ALIGN_LEFT;

        return $this;
    }

    public function alignRight(): self
    {
        $this->align = self::ALIGN_RIGHT;

        return $this;
    }

    public function alignCenter(): self
    {
        $this->align = self::ALIGN_CENTER;

        return $this;
    }

    public function colspan(int $colspan): self
    {
        $this->colspan = $colspan;

        return $this;
    }
}
