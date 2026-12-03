<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Events;

/**
 * Dispatched while the registration form renders; listeners push views into its slots.
 */
class RegisterFormRenderingEvent
{
    public const NAME = 'auth.register.form.rendering';

    public array $beforeFields = [];

    public array $afterFields = [];

    public array $beforeSubmit = [];

    public array $afterSubmit = [];

    public array $data = [];

    public function __construct(array $data = [])
    {
        $this->data = $data;
    }

    public function addBeforeFields(string $view, array $data = [], int $priority = 100): self
    {
        $this->beforeFields[] = ['view' => $view, 'data' => $data, 'priority' => $priority];

        return $this;
    }

    public function addAfterFields(string $view, array $data = [], int $priority = 100): self
    {
        $this->afterFields[] = ['view' => $view, 'data' => $data, 'priority' => $priority];

        return $this;
    }

    public function addBeforeSubmit(string $view, array $data = [], int $priority = 100): self
    {
        $this->beforeSubmit[] = ['view' => $view, 'data' => $data, 'priority' => $priority];

        return $this;
    }

    public function addAfterSubmit(string $view, array $data = [], int $priority = 100): self
    {
        $this->afterSubmit[] = ['view' => $view, 'data' => $data, 'priority' => $priority];

        return $this;
    }

    public function renderSlot(string $slot): string
    {
        $views = $this->{$slot} ?? [];

        usort($views, static fn($a, $b) => $a['priority'] <=> $b['priority']);

        $html = '';
        foreach ($views as $item) {
            $html .= render($item['view'], array_merge($this->data, $item['data']))->render();
        }

        return $html;
    }
}
