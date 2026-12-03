<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform;

use Flute\Admin\Platform\Contracts\Actionable;
use Flute\Admin\Platform\Support\Color;
use Throwable;

class Action extends Field implements Actionable
{
    /**
     * @var \Closure|string|null
     */
    protected $typeForm = 'admin::partials.fields.clear';

    /**
     * @var array
     */
    protected $inlineAttributes = [
        'type',
        'autofocus',
        'disabled',
        'tabindex',
        'target',
    ];

    /**
     * @var array
     */
    protected $translations = [
        'name',
    ];

    public function name(?string $name = null): self
    {
        return $this->set('name', $name ?? '');
    }

    /**
     * @return static
     */
    public function type(Color $visual): self
    {
        return $this->set('type', $visual->name());
    }

    /**
     * @throws Throwable
     *
     * @return \Illuminate\Contracts\View\Factory|\Illuminate\View\View|mixed
     */
    public function build(?Repository $repository = null)
    {
        return $this->render();
    }

    protected function getId(): ?string
    {
        return $this->get('id');
    }
}
