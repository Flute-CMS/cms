<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Inserts;

/**
 * What identifies a picked element well enough to find it again after the theme
 * changes. The canvas sends raw features; everything is filtered here, and the
 * matcher filters page elements with the same functions, so both sides compare
 * like with like. A client sending features must apply the same state-class and volatility rules.
 */
final class ElementFingerprint
{
    public const PATH_MAX = 16;

    /** Elements that cannot carry visible content around them. */
    private const REFUSED = [
        'html',
        'head',
        'script',
        'style',
        'meta',
        'link',
        'title',
        'base',
        'template',
        'noscript',
    ];

    private const STATE_CLASS = '/^(?:is-|has-|js-|studio-|htmx-|yoyo-)|^(?:active|open|opened|show|shown|hover|focus|focused|selected|current|visible|hidden|collapsed|expanded|disabled|loading|scrolled|sticky|dragging)$/';

    private const STATE_ATTR = '/^data-(?:fs-view|fs-insert|studio-.*|state|selected|active|open|hover|focus.*|pressed|expanded|highlighted|hidden|loading|current|visible|show|scrolled|sticky|placement|theme|translate.*|turbo.*|hx-.*)$/';

    private const ATTRS_MAX = 12;

    private const VALUE_MAX = 160;

    /**
     * @param array<string, string> $attrs sorted by name
     * @param list<string> $classes sorted
     * @param list<string> $path `tag:n` steps from below `$root` down to the parent
     */
    public function __construct(
        public readonly string $tag,
        public readonly string $id = '',
        public readonly array $attrs = [],
        public readonly array $classes = [],
        public readonly string $root = '',
        public readonly array $path = [],
        public readonly string $text = '',
        public readonly string $view = '',
        public readonly int $ordinal = 0,
    ) {
    }

    /** @throws \InvalidArgumentException `anchor` when there is no usable tag */
    public static function fromArray(array $raw): self
    {
        $tag = is_string($raw['tag'] ?? null) ? strtolower(trim($raw['tag'])) : '';

        if (preg_match('/^[a-z][a-z0-9-]{0,30}$/', $tag) !== 1 || in_array($tag, self::REFUSED, true)) {
            throw new \InvalidArgumentException('anchor');
        }

        $classes = '';

        // @mago-expect analysis:mixed-assignment — untyped client payload
        foreach (is_array($raw['classes'] ?? null) ? $raw['classes'] : [] as $class) {
            $classes .= is_string($class) ? ' ' . $class : '';
        }

        $attrs = is_array($raw['attrs'] ?? null) ? $raw['attrs'] : [];
        $ordinal = $raw['ordinal'] ?? 0; // @mago-expect analysis:mixed-assignment — untyped client payload

        return new self(
            tag: $tag,
            id: self::stableId(self::string($raw['id'] ?? '')),
            attrs: self::stableAttrs($tag, $attrs),
            classes: self::stableClasses($classes),
            root: self::root(self::string($raw['root'] ?? '')),
            path: self::path($raw['path'] ?? null),
            text: HtmlTagScanner::normalizeText(self::string($raw['text'] ?? '')),
            view: self::view(self::string($raw['view'] ?? '')),
            ordinal: is_numeric($ordinal) ? max(0, min(9999, (int) $ordinal)) : 0,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'tag' => $this->tag,
            'id' => $this->id,
            'attrs' => $this->attrs,
            'classes' => $this->classes,
            'root' => $this->root,
            'path' => $this->path,
            'text' => $this->text,
            'view' => $this->view,
            'ordinal' => $this->ordinal,
        ];
    }

    /** Human label for the editor: `div#id.class` */
    public function label(): string
    {
        return (
            $this->tag
            . ( $this->id === '' ? '' : '#' . $this->id )
            . ( $this->classes === [] ? '' : '.' . implode('.', array_slice($this->classes, 0, 2)) )
        );
    }

    /** @param list<string> $classes */
    public static function signature(string $tag, array $classes): string
    {
        return $tag . '|' . implode(' ', $classes);
    }

    /** @return list<string> */
    public static function stableClasses(string $classAttr): array
    {
        $out = [];

        foreach (preg_split('/\s+/', trim($classAttr)) ?: [] as $class) {
            if (
                $class !== ''
                && strlen($class) <= 80
                && preg_match(self::STATE_CLASS, $class) !== 1
                && !self::volatile($class)
            ) {
                $out[$class] = true;
            }
        }

        $out = array_map(strval(...), array_keys($out));
        sort($out, SORT_STRING);

        return array_slice($out, 0, 20);
    }

    /**
     * @param array<array-key, mixed> $attrs
     * @return array<string, string>
     */
    public static function stableAttrs(string $tag, array $attrs): array
    {
        $out = [];

        // @mago-expect analysis:mixed-assignment — attribute values are untyped
        foreach ($attrs as $name => $value) {
            $name = strtolower((string) $name);

            if (!is_scalar($value) || !self::stableAttr($tag, $name)) {
                continue;
            }

            $value = trim((string) $value);

            if (strlen($value) <= self::VALUE_MAX && !self::volatile($value)) {
                $out[$name] = $value;
            }
        }

        ksort($out);

        return array_slice($out, 0, self::ATTRS_MAX, true);
    }

    public static function stableId(string $id): string
    {
        $id = trim($id);

        return $id !== '' && strlen($id) <= 100 && !self::volatile($id) ? $id : '';
    }

    /**
     * Hash- or counter-like: a token of 6+ characters mixing letters and digits,
     * or a run of 5+ digits. Such values change between renders.
     */
    public static function volatile(string $value): bool
    {
        foreach (preg_split('/[^A-Za-z0-9]+/', $value) ?: [] as $token) {
            if (strlen($token) >= 5 && ctype_digit($token)) {
                return true;
            }

            if (strlen($token) >= 6 && preg_match('/\d/', $token) === 1 && preg_match('/[A-Za-z]/', $token) === 1) {
                return true;
            }
        }

        return false;
    }

    /** Root = nearest ancestor with a stable id (`#id`) or a `data-fs-*` marker (`data-fs-x=value`). */
    public static function root(string $root): string
    {
        return preg_match('/^(?:#[^\s"\'<>]{1,100}|data-fs-[a-z0-9-]{1,40}=[^"\'<>]{0,120})$/', $root) === 1
            ? $root
            : '';
    }

    public static function rootAttr(string $name): bool
    {
        return str_starts_with($name, 'data-fs-') && $name !== 'data-fs-view' && $name !== 'data-fs-insert';
    }

    private static function stableAttr(string $tag, string $name): bool
    {
        if (str_starts_with($name, 'data-')) {
            return preg_match(self::STATE_ATTR, $name) !== 1 && preg_match('/^data-[a-z0-9-]{1,40}$/', $name) === 1;
        }

        return in_array($name, ['role', 'aria-label', 'name'], true) || $name === 'href' && $tag === 'a';
    }

    /** @return list<string> */
    private static function path(mixed $raw): array
    {
        $out = [];

        // @mago-expect analysis:mixed-assignment — untyped client payload
        foreach (is_array($raw) ? $raw : [] as $step) {
            if (is_string($step) && preg_match('/^[a-z][a-z0-9-]{0,30}:[1-9]\d{0,3}$/', $step) === 1) {
                $out[] = $step;
            }
        }

        return array_slice($out, -self::PATH_MAX);
    }

    private static function view(string $view): string
    {
        return preg_match('/^[A-Za-z0-9_:.\-\/]{1,190}$/', $view) === 1 ? $view : '';
    }

    private static function string(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
