<?php

declare(strict_types = 1);

namespace Flute\Core\Store\Schemas;

/**
 * Marker for a typed store shape: the public typed properties of an implementor are the contract.
 * Describes state only; actions live in the JS define().
 */
interface StoreSchema
{
    /**
     * Client store name (the key used in `@store('name', …)` and FluteStore.define).
     */
    public static function storeName(): string;
}
