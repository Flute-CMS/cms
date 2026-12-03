<?php

declare(strict_types = 1);

namespace Flute\Core\Authorization;

/**
 * Read/write permission SDK: a domain `X` has write permission `X`, which implies its read sibling `X.view`.
 */
final class Perm
{
    /** Read-sibling permission name for a domain (idempotent). */
    public static function view(string $domain): string
    {
        return str_ends_with($domain, '.view') ? $domain : $domain . '.view';
    }

    /** Write (base) permission name for a domain (idempotent). */
    public static function write(string $domain): string
    {
        return str_ends_with($domain, '.view') ? substr($domain, 0, -5) : $domain;
    }

    /**
     * Declarations for a read/write-tiered domain: the write permission (which
     * implies its `.view` read sibling) followed by the read permission.
     *
     * @return list<array{name:string,desc:string,group:string,implies:list<string>,source:string}>
     */
    public static function readWrite(
        string $domain,
        string $group = 'admin',
        string $source = 'module',
        string $descPrefix = 'permissions.',
    ): array {
        $write = self::write($domain);
        $view = self::view($domain);

        return [
            [
                'name' => $write,
                'desc' => $descPrefix . $write,
                'group' => $group,
                'implies' => [$view],
                'source' => $source,
            ],
            [
                'name' => $view,
                'desc' => $descPrefix . $view,
                'group' => $group,
                'implies' => [],
                'source' => $source,
            ],
        ];
    }
}
