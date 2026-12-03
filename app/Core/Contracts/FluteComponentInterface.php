<?php

declare(strict_types = 1);

namespace Flute\Core\Contracts;

interface FluteComponentInterface
{
    /**
     * Initialize the component with variables and attributes.
     *
     * @param array $variables  Component variables.
     * @param array $attributes HTML attributes for the component.
     * @return self
     */
    public function boot(array $variables, array $attributes);

    /** @return mixed */
    public function render();

    /**
     * @param string|array $key
     * @param mixed|null $value
     * @return self
     */
    public function set($key, $value = null);

    /**
     * @param array      $rules    Validation rules.
     * @param array|null $data     Data to validate.
     * @param array      $messages Custom error messages.
     * @return bool True if valid, false otherwise.
     */
    public function validate(array $rules, ?array $data = null, array $messages = []);

    /**
     * @param string $event Event name.
     * @param mixed  $data  Data to pass with the event.
     * @return void
     */
    public function dispatchBrowserEvent($event, $data = null);
}
