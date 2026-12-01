<?php

use Flute\Core\Authorization\Perm;

if (!function_exists('can_read')) {
    /**
     * True when the user may READ a domain: holds its .view or write permission, which implies view.
     */
    function can_read(string $domain): bool
    {
        return user()->can(Perm::view($domain));
    }
}

if (!function_exists('can_write')) {
    /**
     * True when the user may WRITE (manage) a domain: holds its write permission.
     */
    function can_write(string $domain): bool
    {
        return user()->can(Perm::write($domain));
    }
}
