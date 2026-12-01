<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Authorization\ElevationService;
use Flute\Core\Exceptions\ElevationRequiredException;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Document\TreePath;
use Flute\Core\Modules\Sections\Fields\Field;

/**
 * Raw markup, styles and scripts, printed as-is. Only `admin.boss` with a confirmed
 * login may create one or change its code, like the site scripts layer. Others may
 * keep, move or delete existing blocks: every write and publish path runs guard().
 */
final class HtmlSection extends BuiltinSection
{
    public const KEY = 'ui.html';

    public const PERMISSION = 'admin.boss';

    public const CODE_MAX = 20000;

    protected const ICON = 'sl.linear.code';

    protected const CATEGORY = 'content';

    public static function key(): string
    {
        return self::KEY;
    }

    public static function fields(): array
    {
        return [
            // Literal: a translation of the code would bypass guard() and print raw under the page nonce.
            Field::textarea('code')->max(self::CODE_MAX)->code('html')->literal(),
        ];
    }

    public static function axes(): array
    {
        return [];
    }

    public static function mayWrite(): bool
    {
        return function_exists('user') && user()->can(self::PERMISSION);
    }

    /**
     * Every HTML block after the write must already exist before it with the same
     * id and the same code — no new, copied or edited code — unless the writer holds
     * the right and has confirmed their login. Removing and moving stay allowed.
     *
     * @param array<array-key, mixed> $before nodes (children included)
     * @param array<array-key, mixed> $after
     * @throws SectionDocumentException|ElevationRequiredException
     */
    public static function guard(array $before, array $after, bool $mayWrite): void
    {
        if (self::changes($before, $after)) {
            self::demand($mayWrite);
        }
    }

    /**
     * What writing HTML code takes: the right and a confirmed login.
     *
     * @throws SectionDocumentException|ElevationRequiredException
     */
    public static function demand(bool $mayWrite): void
    {
        if (!$mayWrite) {
            throw SectionDocumentException::of(['html' => 'forbidden']);
        }

        // Helpers are absent only outside a booted app (unit tests); every request loads them.
        if (function_exists('app')) {
            app(ElevationService::class)->requireElevated();
        }
    }

    /**
     * @param array<array-key, mixed> $before
     * @param array<array-key, mixed> $after
     */
    private static function changes(array $before, array $after): bool
    {
        $allowed = [];

        foreach (self::blocks($before) as $key) {
            $allowed[$key] = ( $allowed[$key] ?? 0 ) + 1;
        }

        foreach (self::blocks($after) as $key) {
            if (( $allowed[$key] ?? 0 ) < 1) {
                return true;
            }

            $allowed[$key]--;
        }

        return false;
    }

    /**
     * @param array<array-key, mixed> $nodes
     * @return list<string> `id\0code` of every HTML block in the tree
     */
    public static function blocks(array $nodes): array
    {
        $out = [];

        // @mago-expect analysis:mixed-assignment — stored documents are untyped
        foreach ($nodes as $node) {
            if (!is_array($node)) {
                continue;
            }

            if (( $node['type'] ?? null ) === self::KEY) {
                $settings = is_array($node['settings'] ?? null) ? $node['settings'] : [];
                $out[] =
                    ( is_scalar($node['id'] ?? null) ? (string) $node['id'] : '' )
                    . "\0"
                    . ( is_string($settings['code'] ?? null) ? $settings['code'] : '' );
            }

            // `slots` is where a v2 node kept its children; an opaque node of an unknown type may still hold them.
            foreach ([TreePath::CHILDREN, 'slots'] as $key) {
                if (is_array($node[$key] ?? null)) {
                    $out = [...$out, ...self::blocks($node[$key])];
                }
            }
        }

        return $out;
    }
}
