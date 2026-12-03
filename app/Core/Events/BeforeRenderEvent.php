<?php

declare(strict_types = 1);

namespace Flute\Core\Events;

use Symfony\Contracts\EventDispatcher\Event;

class BeforeRenderEvent extends Event
{
    public const NAME = 'view.before_render';

    private string $view;

    /** @var array<string, mixed> */
    private array $data;

    /** @param array<string, mixed> $data */
    public function __construct(string $view, array $data)
    {
        $this->view = $view;
        $this->data = $data;
    }

    public function getView(): string
    {
        return $this->view;
    }

    /**
     * Render another view instead — the seam a module uses to replace a page
     * view without editing the theme it ships in (top-level renders only).
     */
    public function setView(string $view): void
    {
        $this->view = $view;
    }

    /** @return array<string, mixed> */
    public function getData(): array
    {
        return $this->data;
    }

    public function setData(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
    }
}
