<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Skeleton;

use Flute\Core\Modules\Studio\Frame\FrameSchema;

/**
 * The page skeleton a theme opts into under `skeleton` in theme.json: placeable parts, the ids and hooks its JS binds to,
 * the groups a template must satisfy and the default template. Core knows the shape only.
 */
final class SkeletonSpec
{
    public const PART_PATTERN = '/^[a-z][a-z0-9-]{0,30}$/';

    public const REGIONS = ['start', 'center', 'end', 'controls'];

    public const TEMPLATE_MAX = 12_288;

    /** Pre-publish rules a theme may declare; each has a message in `studio.checks.skeleton.*`. */
    public const CHECKS = ['no_navigation', 'no_phone_menu', 'side_styles_on'];

    private const PARTS_MAX = 12;

    private const ATTRS_MAX = 16;

    private const ABOUT_MAX = 320;

    private const VIEW_PATTERN = '/^[a-z0-9_:.\-]{1,120}$/';

    private const ID_PATTERN = '/^[a-z][a-z0-9-]{0,40}$/';

    private const HOOK_PATTERN = '/^data-[a-z][a-z0-9-]{0,40}$/';

    private const FILE_PATTERN = '#^[a-z0-9_\-/]+\.html$#';

    /**
     * @param array<string, array{view: string, zones: list<string>, keep: bool, about: string}> $parts
     * @param list<string> $ids
     * @param list<string> $hooks
     * @param list<list<string>> $requires
     * @param list<string> $zones every zone the theme declares
     * @param array<string, array{when: array<string, string>, any: list<string>}> $checks pre-publish rules by code:
     *     while every `when` frame value holds, one of `any` (a part, a zone or `#id`) should be on the page
     * @param string $owner the theme that declares the contract (`$theme` itself or an ancestor); '' = unknown
     */
    public function __construct(
        public readonly string $theme,
        public readonly array $parts,
        public readonly array $ids,
        public readonly array $hooks,
        public readonly array $requires,
        public readonly array $zones,
        public readonly string $template,
        public readonly array $checks = [],
        public readonly string $owner = '',
    ) {
    }

    /**
     * Fail-soft per entry, all-or-nothing for the contract: a theme without a `main`
     * part or a readable default template cannot opt in half-way.
     *
     * @param callable(string $relative): ?string $read the default template file along `extends`
     * @param string $locale picks a part's `about` from a `{locale: text}` map
     */
    public static function parse(string $theme, array $manifest, callable $read, string $locale = 'en'): ?self
    {
        $declared = $manifest['skeleton'] ?? null;

        if (!is_array($declared)) {
            return null;
        }

        $zones = array_map('strval', array_keys(FrameSchema::zones($manifest)));
        $parts = self::parts($declared['parts'] ?? null, $zones, $locale);
        $file = is_string($declared['template'] ?? null) ? $declared['template'] : '';

        if (!isset($parts['main']) || str_contains($file, '..') || preg_match(self::FILE_PATTERN, $file) !== 1) {
            return null;
        }

        $template = $read($file);

        if (!is_string($template) || $template === '' || strlen($template) > self::TEMPLATE_MAX) {
            return null;
        }

        $ids = self::names(
            $declared['ids'] ?? null,
            static fn(string $id): bool => preg_match(self::ID_PATTERN, $id) === 1,
        );
        $placeable = self::placeableOf($parts, $zones);
        $known = static fn(string $entry): bool => (
            in_array($entry, $placeable, true)
            || str_starts_with($entry, '#') && in_array(substr($entry, 1), $ids, true)
        );
        $groups = is_array($declared['requires'] ?? null) ? $declared['requires'] : [];
        // An unknown entry drops the entry; a group left empty drops the group.
        $requires = array_values(array_filter(array_map(static fn(mixed $group): array => self::names(
            $group,
            $known,
        ), $groups)));

        return new self(
            $theme,
            $parts,
            $ids,
            self::names(
                $declared['hooks'] ?? null,
                static fn(string $hook): bool => preg_match(self::HOOK_PATTERN, $hook) === 1,
            ),
            $requires,
            $zones,
            $template,
            self::checks($declared['checks'] ?? null, $known),
            is_string($manifest['skeletonTheme'] ?? null) ? $manifest['skeletonTheme'] : '',
        );
    }

    /**
     * @param callable(string): bool $known
     * @return array<string, array{when: array<string, string>, any: list<string>}>
     * @mago-ignore analysis:mixed-assignment
     */
    private static function checks(mixed $raw, callable $known): array
    {
        $checks = [];

        foreach (is_array($raw) ? $raw : [] as $code => $rule) {
            $any = self::names(is_array($rule) ? $rule['any'] ?? null : null, $known);

            // A rule nothing can satisfy would warn on every template.
            if (!in_array($code, self::CHECKS, true) || $any === []) {
                continue;
            }

            $when = [];

            foreach (is_array($rule['when'] ?? null) ? $rule['when'] : [] as $key => $value) {
                if (is_string($key) && is_string($value)) {
                    $when[$key] = $value;
                }
            }

            $checks[$code] = ['when' => $when, 'any' => $any];
        }

        return $checks;
    }

    /** @return list<string> every placeable part name: theme parts, `zone:<k>` and `zone:<k>:<region>` */
    public function placeable(): array
    {
        return self::placeableOf($this->parts, $this->zones);
    }

    /** @return list<string> the attributes a template may write besides the markup defaults */
    public function attributes(): array
    {
        return $this->ids === [] ? $this->hooks : ['id', ...$this->hooks];
    }

    /**
     * @param array<string, mixed> $parts
     * @param list<string> $zones
     *
     * @return list<string>
     */
    private static function placeableOf(array $parts, array $zones): array
    {
        $names = array_map('strval', array_keys($parts));

        foreach ($zones as $zone) {
            $names[] = 'zone:' . $zone;

            foreach (self::REGIONS as $region) {
                $names[] = 'zone:' . $zone . ':' . $region;
            }
        }

        return $names;
    }

    /**
     * @param list<string> $zones
     *
     * @return array<string, array{view: string, zones: list<string>, keep: bool, about: string}>
     *
     * @mago-ignore analysis:mixed-assignment
     */
    private static function parts(mixed $raw, array $zones, string $locale): array
    {
        $parts = [];

        foreach (is_array($raw) ? $raw : [] as $name => $entry) {
            if (count($parts) >= self::PARTS_MAX) {
                break;
            }

            $view = is_array($entry) && is_string($entry['view'] ?? null) ? $entry['view'] : '';

            if (
                !is_string($name)
                || $name === 'zone'
                || preg_match(self::PART_PATTERN, $name) !== 1
                || preg_match(self::VIEW_PATTERN, $view) !== 1
            ) {
                continue;
            }

            $parts[$name] = [
                'view' => $view,
                'zones' => self::names($entry['zones'] ?? null, static fn(string $zone): bool => in_array(
                    $zone,
                    $zones,
                    true,
                )),
                'keep' => ( $entry['keep'] ?? false ) === true,
                'about' => mb_substr(trim(FrameSchema::text($entry['about'] ?? null, '', $locale)), 0, self::ABOUT_MAX),
            ];
        }

        return $parts;
    }

    /**
     * Distinct accepted strings, capped.
     *
     * @param callable(string): bool $accept
     *
     * @return list<string>
     *
     * @mago-ignore analysis:mixed-assignment
     */
    private static function names(mixed $raw, callable $accept): array
    {
        $names = [];

        foreach (is_array($raw) ? $raw : [] as $name) {
            if (
                count($names) < self::ATTRS_MAX
                && is_string($name)
                && $accept($name)
                && !in_array($name, $names, true)
            ) {
                $names[] = $name;
            }
        }

        return $names;
    }
}
