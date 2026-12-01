<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

use Clickfwd\Yoyo\ClassHelpers;
use Clickfwd\Yoyo\Component;
use Clickfwd\Yoyo\Exceptions\BypassRenderMethod;
use Clickfwd\Yoyo\Interfaces\ViewProviderInterface;
use Clickfwd\Yoyo\Services\Response;
use Flute\Core\Contracts\FluteComponentInterface;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Validator\FluteValidator;
use Illuminate\Support\MessageBag;
use ReflectionException;
use ReflectionNamedType;
use ReflectionProperty;
use TypeError;

abstract class FluteComponent extends Component implements FluteComponentInterface
{
    public array $confirmedActions = [];

    protected array $excludesVariables = ['redirectTo', 'confirmedActions'];

    protected function view(mixed $template, mixed $vars = []): ViewProviderInterface
    {
        $template = template()->resolveViewReplacement($template);

        return parent::view($template, $vars);
    }

    protected ?FluteValidator $validator = null;

    private static array $propertyTypeCache = [];

    public function confirmAction(array $params = []): void
    {
        $actionKey = $params['actionKey'] ?? null;

        if (is_string($actionKey) && $actionKey !== '') {
            $this->recordConfirmedAction($actionKey);
        }
    }

    public function recordConfirmedAction(string $actionKey): void
    {
        if ($actionKey === '' || in_array($actionKey, $this->confirmedActions, true)) {
            return;
        }

        $this->confirmedActions[] = $actionKey;
    }

    public function hasConfirmedAction(string $actionKey): bool
    {
        return $this->confirmed($actionKey);
    }

    public function boot(array $variables, array $attributes)
    {
        $requestData = $this->request->all();
        if (!is_array($requestData)) {
            $requestData = [];
        }

        $data = array_merge($variables, $requestData);

        $this->variables = $variables;

        $this->attributes = $attributes;

        $publicProperties = ClassHelpers::getPublicProperties($this, __CLASS__);
        $bindableProperties = $this->bindableProperties();

        foreach ($publicProperties as $property) {
            if (in_array($property, $this->excludesVariables)) {
                continue;
            }

            if (is_array($bindableProperties) && !in_array($property, $bindableProperties, true)) {
                continue;
            }

            if (!array_key_exists($property, $data)) {
                continue;
            }

            $value = $data[$property];

            if ($value !== null && !$this->isPropertyAssignable($property, $value)) {
                continue;
            }

            try {
                $this->{$property} = $value ?? $this->{$property};
            } catch (TypeError $e) {
                // Request params arrive as int/string mixed; keep the pre-strict_types scalar coercion.
                $type = ( new ReflectionProperty($this, $property) )->getType();
                if (
                    is_scalar($value)
                    && $type instanceof ReflectionNamedType
                    && in_array($type->getName(), ['string', 'int', 'float', 'bool'], true)
                    && ( $type->getName() === 'string' || is_numeric($value) || is_bool($value) )
                ) {
                    settype($value, $type->getName());
                    $this->{$property} = $value;
                }
            }
        }

        foreach ($this->getDynamicProperties() as $property) {
            if (is_array($bindableProperties) && !in_array($property, $bindableProperties, true)) {
                continue;
            }

            if (!in_array($property, $this->excludesVariables)) {
                $this->{$property} = $data[$property] ?? null;
            }
        }

        return $this;
    }

    /**
     * @return bool
     */
    public function validate(array $rules, ?array $data = null, array $messages = [])
    {
        $data ??= $this->getPublicProperties();

        return $this->getValidator()->validate($data, $rules, $messages, null);
    }

    public function getValidatorErrors(): MessageBag
    {
        return $this->getValidator()->getErrors();
    }

    public function getValidator(): FluteValidator
    {
        return $this->validator ??= validator();
    }

    public function response(): Response
    {
        return $this->response;
    }

    /**
     * @param string $actionKey The action key
     * @param string $type The confirmation type (accent, primary, error, warning, info)
     * @param string $message The confirmation message
     * @param string|null $title The confirmation dialog title
     * @param string|null $confirmText The text for the confirm button
     * @param string|null $cancelText The text for the cancel button
     * @param bool|null $withoutTrigger Whether to hide the trigger element
     * @return void
     */
    protected function confirm(
        string $actionKey,
        string $type,
        string $message,
        ?string $title = null,
        ?string $confirmText = null,
        ?string $cancelText = null,
        ?bool $withoutTrigger = false,
    ) {
        $action = $this->request->get('component') ?? '';
        $action = explode('/', $action)[1] ?? '';

        $this->emitSelf('confirm', [
            'actionKey' => $actionKey,
            'message' => $message,
            'title' => $title,
            'confirmText' => $confirmText,
            'cancelText' => $cancelText,
            'type' => $type,
            'action' => $action,
            'originalRequestData' => $this->request->all(),
            'withoutTrigger' => $withoutTrigger,
        ]);
    }

    /**
     * @param string $actionKey A unique key to identify this confirmed action
     */
    protected function confirmed(string $actionKey): bool
    {
        // Legacy request confirm keys plus $this->confirmedActions, which survive to the next render without hidden fields.
        $fromRequest = isset($this->request) ? $this->request->get('confirmed_action', '') : '';
        $fromRequest = is_string($fromRequest) ? explode(',', $fromRequest) : (array) $fromRequest;

        return \in_array($actionKey, $fromRequest, true) || \in_array($actionKey, $this->confirmedActions, true);
    }

    /**
     * @return void
     */
    protected function redirectTo(string $url, int $delay = 0)
    {
        if ($delay > 0) {
            $this->dispatchBrowserEvent('delayed-redirect', [
                'url' => $url,
                'delay' => $delay,
            ]);
        } else {
            $this->redirect($url);
        }
    }

    /**
     * @return void
     */
    protected function flashMessage(string $message, string $type = 'success')
    {
        toast()->$type($message)->push();
    }

    protected function inputError(string $name, string $error): void
    {
        template()->addError($name, $error);
    }

    /**
     * @throws BypassRenderMethod
     * @return static
     */
    protected function skipRenderWithStatus(int $statusCode = 204)
    {
        $this->response->status($statusCode);
        $this->omitResponse = true;

        return $this;
    }

    /**
     * @param mixed  ...$args
     * @return void
     */
    protected function emitEvent(string $event, ...$args)
    {
        $this->emit($event, ...$args);
    }

    protected function setProperties(array $properties): static
    {
        foreach ($properties as $key => $value) {
            $this->$key = $value;
        }

        return $this;
    }

    /**
     * @param string $modalId The ID of the modal to open.
     */
    protected function modalOpen(string $modalId): void
    {
        $this->dispatchBrowserEvent('open-modal', [
            'modalId' => $modalId,
        ]);
    }

    /**
     * @param string $modalId The ID of the modal to close.
     * @return void
     */
    protected function modalClose(string $modalId)
    {
        $this->dispatchBrowserEvent('close-modal', [
            'modalId' => $modalId,
        ]);
    }

    /**
     * Runs $action only once confirmed; otherwise shows the confirmation dialog.
     *
     * @param string $actionKey The unique action key
     * @param string $type The confirmation type (accent, primary, error, warning, info)
     * @param string $message The confirmation message
     * @param callable $action The action to execute when confirmed
     * @param string|null $title The confirmation dialog title
     * @param string|null $confirmText The text for the confirm button
     * @param string|null $cancelText The text for the cancel button
     *
     * @return mixed The result of the action if confirmed
     */
    protected function withConfirmation(
        string $actionKey,
        string $type,
        string $message,
        callable $action,
        ?string $title = null,
        ?string $confirmText = null,
        ?string $cancelText = null,
    ) {
        if (!$this->confirmed($actionKey)) {
            $this->confirm($actionKey, $type, $message, $title, $confirmText, $cancelText);

            return null;
        }

        return $action();
    }

    /**
     * Prevents assigning scalars/arrays to object-typed properties.
     */
    protected function isPropertyAssignable(string $property, mixed $value): bool
    {
        $cacheKey = static::class . '::' . $property;

        if (!isset(self::$propertyTypeCache[$cacheKey])) {
            try {
                $refProp = new ReflectionProperty(static::class, $property);
                $type = $refProp->getType();

                if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                    self::$propertyTypeCache[$cacheKey] = $type->getName();
                } else {
                    self::$propertyTypeCache[$cacheKey] = true;
                }
            } catch (ReflectionException $e) {
                self::$propertyTypeCache[$cacheKey] = true;
            }
        }

        $typeInfo = self::$propertyTypeCache[$cacheKey];

        if ($typeInfo === true) {
            return true;
        }

        return $value instanceof $typeInfo;
    }

    /**
     * @param string $key The action key.
     * @param int $maxRequest The maximum number of requests allowed.
     * @param int $perMinute The time period in minutes.
     * @param int $burstiness The maximum number of requests in a burst.
     * @throws TooManyRequestsException
     */
    protected function throttle(string $key, int $maxRequest = 5, int $perMinute = 60, int $burstiness = 5): void
    {
        throttler()->throttle(['action' => $key, request()->ip()], $maxRequest, $perMinute, $burstiness);
    }

    protected function getPublicProperties(): array
    {
        return $this->viewVars();
    }

    protected function bindableProperties(): ?array
    {
        return null;
    }
}
