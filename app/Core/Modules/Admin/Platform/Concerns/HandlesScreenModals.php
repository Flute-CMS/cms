<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Concerns;

use Exception;
use Flute\Admin\Platform\Repository;
use ReflectionException;
use ReflectionMethod;
use ReflectionNamedType;

trait HandlesScreenModals
{
    /** @return void */
    public function openModal(string $modalFunc, mixed $params = null)
    {
        if (!$this->isAllowedModalMethod($modalFunc)) {
            throw new Exception('Modal ' . $modalFunc . ' is not a valid modal method on this screen');
        }

        $decryptedParams = is_string($params) ? encrypt()->decrypt($params) : $params;

        $this->modalId = $modalFunc;
        $this->modalParams = collect(is_array($decryptedParams) ? $decryptedParams : []);
    }

    /** @return void */
    public function closeModal()
    {
        $this->modalId = null;
        $this->modalParams = null;
    }

    protected function isAllowedModalMethod(string $methodName): bool
    {
        if (!is_callable([$this, $methodName])) {
            return false;
        }

        try {
            $ref = new ReflectionMethod($this, $methodName);
        } catch (ReflectionException) {
            return false;
        }

        if ($ref->getDeclaringClass()->getName() !== static::class) {
            return false;
        }

        // modalId arrives from the request, also on GET: only a modal builder (Repository first) may be named,
        // never an action or a helper of the screen.
        $type = $ref->getParameters()[0] ?? null;
        $type = $type?->getType();

        return $type instanceof ReflectionNamedType && is_a($type->getName(), Repository::class, true);
    }
}
