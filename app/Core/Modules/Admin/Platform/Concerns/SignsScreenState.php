<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Concerns;

use Flute\Admin\Platform\Screen;

/**
 * HMAC state signing for screen identifier properties (`id` / `*Id`), so a crafted POST cannot retarget the record acted upon.
 */
trait SignsScreenState
{
    /**
     * @return string[]
     */
    protected function signedProperties(): array
    {
        return [];
    }

    /**
     * Opt out of auto-detected signing, e.g. a user-editable dropdown named like `$categoryId`.
     *
     * @return string[]
     */
    protected function unsignedProperties(): array
    {
        return [];
    }

    /**
     * @return string[]
     */
    private function resolveSignedProperties(): array
    {
        $protected = array_flip($this->protectedProperties());
        $unsigned = array_flip($this->unsignedProperties());
        $signed = [];

        $ref = new \ReflectionClass($this);
        foreach ($ref->getProperties(\ReflectionProperty::IS_PUBLIC) as $prop) {
            if ($prop->getDeclaringClass()->getName() === Screen::class) {
                continue; // skip Screen's own properties
            }

            $name = $prop->getName();
            if (isset($protected[$name]) || isset($unsigned[$name])) {
                continue;
            }

            if ($name === 'id' || str_ends_with($name, 'Id')) {
                $type = $prop->getType();
                if (
                    $type === null // untyped — sign conservatively
                    || $type instanceof \ReflectionNamedType
                    && ( $type->getName() === 'int' || $type->getName() === 'string' )
                ) {
                    $signed[] = $name;
                }
            }
        }

        return array_values(array_unique(array_merge($signed, $this->signedProperties())));
    }

    private function verifyStateHmac(string $postedHmac): bool
    {
        $props = $this->resolveSignedProperties();
        if (empty($props)) {
            return true;
        }

        return hash_equals($this->buildHmac($props), $postedHmac);
    }

    private function buildHmac(array $properties): string
    {
        $payload = [];
        foreach ($properties as $prop) {
            $payload[$prop] = property_exists($this, $prop) ? $this->{$prop} : null;
        }

        // Include screen class to prevent cross-screen replay attacks
        $payload['__screen'] = static::class;

        return hash_hmac('sha256', json_encode($payload, JSON_THROW_ON_ERROR), encrypt()->getKey());
    }
}
