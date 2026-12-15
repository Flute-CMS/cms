<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Logs\Support;

use DateTimeImmutable;
use DateTimeZone;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Admin\UI\Shell\ProductShell;
use Flute\Admin\UI\Shell\ShellCrumbs;
use Flute\Core\Localization\LocaleText;

/**
 * Turns raw journal data into the parts a table row shows: event label and tone, and a readable object name.
 *
 * @phpstan-import-type NavGroup from ProductShell
 */
final class JournalPresenter
{
    private const FALLBACK_ICON = 'sl.linear.pulse';

    /** Entity kinds offered in the section filter, most written first. */
    private const ENTITIES = [
        'admin',
        'user',
        'player',
        'role',
        'server',
        'settings',
        'page',
        'navigation',
        'translations',
        'notification_template',
        'redirect',
        'payment.invoice',
        'payment.gateway',
        'payment.promo',
        'currency',
        'module',
        'marketplace.module',
        'theme',
        'backup',
        'update',
        'api_key',
        'ai.tool',
    ];

    /** operation => [event key, tone, icon] */
    private const OPERATIONS = [
        'create' => ['created', 'success', 'sl.linear.add-circle'],
        'user_roles_changed' => ['roles_changed', 'accent', 'sl.linear.shield-check'],
        'password_changed' => ['password_changed', 'warning', 'sl.linear.key'],
        'registered' => ['created', 'success', 'sl.linear.add-circle'],
        'session_terminated' => ['logged_out', 'muted', 'sl.linear.logout-2'],
        'failure' => ['failed', 'danger', 'sl.linear.danger-triangle'],
        'erase_requested' => ['erase_requested', 'warning', 'sl.linear.trash-bin-minimalistic'],
        'erase_completed' => ['erase_completed', 'danger', 'sl.linear.trash-bin-minimalistic'],
        'add' => ['created', 'success', 'sl.linear.add-circle'],
        'store' => ['created', 'success', 'sl.linear.add-circle'],
        'install' => ['installed', 'success', 'sl.linear.box'],
        'enable' => ['enabled', 'success', 'sl.linear.check-circle'],
        'unban' => ['unbanned', 'success', 'sl.linear.lock-unlocked'],
        'update' => ['updated', 'accent', 'sl.linear.pen-new-square'],
        'edit' => ['updated', 'accent', 'sl.linear.pen-new-square'],
        'save' => ['updated', 'accent', 'sl.linear.diskette'],
        'upload' => ['uploaded', 'accent', 'sl.linear.upload'],
        'sync' => ['synced', 'accent', 'sl.linear.refresh'],
        'restore' => ['restored', 'accent', 'sl.linear.restart'],
        'discard' => ['discarded', 'warning', 'sl.linear.eraser'],
        'run' => ['ran', 'accent', 'sl.linear.play'],
        'clear' => ['cleared', 'warning', 'sl.linear.eraser'],
        'disable' => ['disabled', 'warning', 'sl.linear.minus-circle'],
        'uninstall' => ['uninstalled', 'warning', 'sl.linear.trash-bin-minimalistic'],
        'delete' => ['deleted', 'danger', 'sl.linear.trash-bin-trash'],
        'remove' => ['deleted', 'danger', 'sl.linear.trash-bin-trash'],
        'destroy' => ['deleted', 'danger', 'sl.linear.trash-bin-trash'],
        'ban' => ['banned', 'danger', 'sl.linear.lock'],
        'denied' => ['denied', 'danger', 'sl.linear.shield-cross'],
        'failed' => ['failed', 'danger', 'sl.linear.danger-triangle'],
        'login' => ['logged_in', 'muted', 'sl.linear.user-check'],
        'logout' => ['logged_out', 'muted', 'sl.linear.logout-2'],
        'select' => ['selected', 'muted', 'sl.linear.cursor'],
        'set' => ['updated', 'accent', 'sl.linear.pen-new-square'],
        'apply' => ['applied', 'accent', 'sl.linear.check-square'],
        'replace' => ['updated', 'accent', 'sl.linear.pen-new-square'],
        'toggle' => ['toggled', 'accent', 'sl.linear.transmission'],
        'reorder' => ['reordered', 'accent', 'sl.linear.sort-vertical'],
        'move' => ['moved', 'accent', 'sl.linear.move-to-folder'],
        'publish' => ['published', 'success', 'sl.linear.square-share-line'],
        'activate' => ['enabled', 'success', 'sl.linear.check-circle'],
        'connect' => ['connected', 'success', 'sl.linear.link-round'],
        'merge' => ['merged', 'accent', 'sl.linear.arrow-to-down-left'],
        'import' => ['imported', 'accent', 'sl.linear.import'],
        'export' => ['exported', 'accent', 'sl.linear.export'],
        'fetch' => ['fetched', 'muted', 'sl.linear.download-minimalistic'],
        'send' => ['sent', 'accent', 'sl.linear.plain'],
        'reset' => ['reset', 'warning', 'sl.linear.restart'],
        'revoke' => ['revoked', 'warning', 'sl.linear.forbidden-circle'],
        'blocked' => ['denied', 'danger', 'sl.linear.shield-cross'],
        'executed' => ['ran', 'accent', 'sl.linear.play'],
        'requested' => ['requested', 'muted', 'sl.linear.hand-stars'],
        'state' => ['state', 'muted', 'sl.linear.monitor'],
        'op' => ['op', 'muted', 'sl.linear.slider-horizontal'],
        'step_up' => ['confirmed', 'muted', 'sl.linear.shield-check'],
        'elevate' => ['confirmed', 'muted', 'sl.linear.shield-check'],
        // Past tenses modules log in (`<module>.<thing>.approved`): read as the same words as the core's.
        'submitted' => ['submitted', 'accent', 'sl.linear.plain'],
        'approved' => ['approved', 'success', 'sl.linear.check-circle'],
        'rejected' => ['rejected', 'danger', 'sl.linear.forbidden-circle'],
        'issued' => ['issued', 'warning', 'sl.linear.add-circle'],
        'issue' => ['issued', 'warning', 'sl.linear.add-circle'],
        'granted' => ['granted', 'success', 'sl.linear.add-circle'],
        'opened' => ['opened', 'success', 'sl.linear.lock-unlocked'],
        'started' => ['started', 'accent', 'sl.linear.play'],
        'start' => ['started', 'accent', 'sl.linear.play'],
        'configured' => ['updated', 'accent', 'sl.linear.pen-new-square'],
        'adjusted' => ['updated', 'accent', 'sl.linear.pen-new-square'],
        'applied' => ['applied', 'accent', 'sl.linear.check-square'],
        'paid' => ['paid', 'success', 'sl.linear.check-circle'],
        'replied' => ['replied', 'accent', 'sl.linear.plain'],
        'resolved' => ['resolved', 'success', 'sl.linear.check-circle'],
        'take' => ['claimed', 'muted', 'sl.linear.hand-stars'],
        'claim' => ['claimed', 'muted', 'sl.linear.hand-stars'],
        'seen' => ['viewed', 'muted', 'sl.linear.eye'],
        'view' => ['viewed', 'muted', 'sl.linear.eye'],
        'read' => ['viewed', 'muted', 'sl.linear.eye'],
        'action' => ['acted', 'accent', 'sl.linear.check-square'],
        'request' => ['requested', 'muted', 'sl.linear.hand-stars'],
        'decide' => ['decided', 'accent', 'sl.linear.check-square'],
        'decided' => ['decided', 'accent', 'sl.linear.check-square'],
        'rotate' => ['rotated', 'warning', 'sl.linear.restart'],
        'closed' => ['closed', 'muted', 'sl.linear.lock'],
        'expired' => ['expired', 'muted', 'sl.linear.clock-circle'],
        'drawn' => ['drawn', 'success', 'sl.linear.cup-star'],
        'pinned' => ['pinned', 'accent', 'sl.linear.pin'],
        'hide' => ['hidden', 'warning', 'sl.linear.eye-closed'],
        'hidden' => ['hidden', 'warning', 'sl.linear.eye-closed'],
        'recheck' => ['rechecked', 'muted', 'sl.linear.refresh'],
        'channel_switched' => ['channel_switched', 'accent', 'sl.linear.refresh'],
    ];

    /**
     * Verb plus muted detail. Matches the last word of camelCase module actions too, not only the whole tail.
     *
     * @param ?string $fallbackLabel what the source calls an action no verb here matches, in the site's language
     * @return array{label: string, detail: string, tone: string, icon: string}
     */
    public static function event(string $action, string $fallbackTone = 'muted', ?string $fallbackLabel = null): array
    {
        $raw = self::operation($action);
        $key = mb_strtolower($raw);
        $detail = '';

        $known = self::OPERATIONS[$key] ?? self::OPERATIONS[self::compoundOperation($raw)] ?? null;

        if ($known === null) {
            [$verb, $rest] = self::splitVerb($raw);
            $known = $verb === null ? null : self::OPERATIONS[$verb];
            // An object nobody translated would read as English words beside a translated verb.
            $named = $known === null ? '' : self::object(mb_strtolower(str_replace(' ', '_', $rest)))['label'];
            $detail = mb_strtolower($named) === mb_strtolower($rest) ? '' : $named;
        }

        // A screen action nobody named reads as one, not as its identifier in English.
        if ($known === null && ( $fallbackLabel ?? '' ) === '' && str_starts_with($action, 'admin.action.')) {
            $known = self::OPERATIONS['op'];
        }

        if ($known === null) {
            return [
                'label' =>
                    self::ownLabel($action)
                        ?? ( $fallbackLabel !== null && $fallbackLabel !== '' ? $fallbackLabel : self::humanize($raw) ),
                'detail' => '',
                'tone' => $fallbackTone,
                'icon' => self::FALLBACK_ICON,
            ];
        }

        [$key, $tone, $icon] = $known;
        $own = self::ownLabel($action);

        return [
            'label' => $own ?? self::translate('admin-journal.events.' . $key, $key),
            'detail' => $own === null ? $detail : '',
            'tone' => $tone,
            'icon' => $icon,
        ];
    }

    /**
     * A module names an action the generic verb reads wrong in its own domain: `example.thing.done` is `example.journal.actions.thing_done`.
     */
    private static function ownLabel(string $action): ?string
    {
        $dot = strpos($action, '.');
        if ($dot === false) {
            return null;
        }
        $label = self::translate(
            substr($action, 0, $dot) . '.journal.actions.' . str_replace('.', '_', substr($action, $dot + 1)),
            '',
        );

        return $label === '' ? null : $label;
    }

    /**
     * First word of a compound action, and the humanised remainder.
     * @return array{0: string|null, 1: string}
     */
    private static function splitVerb(string $operation): array
    {
        $words = preg_split('/\s+/', self::humanize($operation)) ?: [];

        if (count($words) < 2) {
            return [null, ''];
        }

        $verb = mb_strtolower(array_shift($words));

        if (!isset(self::OPERATIONS[$verb])) {
            return [null, ''];
        }

        return [$verb, implode(' ', $words)];
    }

    /**
     * A module's `owner_kind` target is translated from `owner.journal.kind`.
     *
     * @return array{label: string, id: string}
     */
    public static function object(string $target): array
    {
        $target = trim($target);
        if ($target === '') {
            return ['label' => '', 'id' => ''];
        }

        // `kind`, `kind #id` or `kind:name` (an AI tool); anything else is free text.
        if (preg_match('/^([A-Za-z0-9_.\-]+)(?::([A-Za-z0-9_.\-]+))?(?: #(.+))?$/', $target, $m) !== 1) {
            return ['label' => $target, 'id' => ''];
        }

        $name = ( $m[2] ?? '' ) !== '' ? self::humanize($m[2]) : '';

        // A module names its kinds in its own domain: `example_thing` is `example.journal.thing`, `example_thing_part` may be `example_thing.journal.part`, a kind that is the whole name is `example.journal.example`; the domain may be the plural (`examples`, `boxes`).
        $words = preg_split('/[._]/', $m[1]) ?: [];
        $owned = self::humanize($m[1]);
        for ($i = count($words); $i >= 1; $i--) {
            $owner = implode('_', array_slice($words, 0, $i));
            $kind = implode('_', array_slice($words, $i)) ?: $owner;
            foreach (['es', 's', ''] as $plural) {
                $owned = self::translate("{$owner}{$plural}.journal.{$kind}", $owned);
            }
        }

        return [
            'label' => self::translate('admin-journal.entities.' . $m[1], $owned),
            'id' => ( $m[3] ?? '' ) !== '' ? '#' . $m[3] : $name,
        ];
    }

    /**
     * The object as both journal screens name it: the admin screen for a generic target, the saved record's name over its number.
     *
     * @param array<string, mixed> $meta
     * @param \Closure(): list<NavGroup> $navigation
     * @return array{label: string, id: string}
     */
    public static function named(string $target, array $meta, ?string $url, bool $audit, \Closure $navigation): array
    {
        $object = self::object($target);

        if (in_array(mb_strtolower($target), ['', 'admin', 'auth'], true)) {
            $page = is_string($meta['page'] ?? null) ? $meta['page'] : $url;
            $object = ['label' => self::screen($page, $navigation()), 'id' => ''];

            return $object['label'] === '' ? self::submittedRecord($meta) : $object;
        }

        if ($audit && str_starts_with($target, 'settings #')) {
            $object['id'] = self::settings(substr($target, 10))['section'] ?: $object['id'];
        } elseif (str_starts_with($object['id'], '#')) {
            // A record named in the payload reads better than its number: «QA Role», not #7.
            $object['id'] = self::submittedRecord($meta)['label'] ?: $object['id'];
        }

        return $object;
    }

    /**
     * For generic 'admin' targets: the screen the request came from, named as the top bar names it; its path when no nav row owns it.
     *
     * @param list<NavGroup> $navigation
     */
    public static function screen(?string $url, array $navigation): string
    {
        $path = parse_url(trim((string) $url), PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return '';
        }

        $labels = array_column(ShellCrumbs::trail($navigation, $path, null, null), 'label');
        if ($labels === []) {
            // An endpoint the screens post to names no screen.
            return str_starts_with($path, '/admin/ui/') ? '' : $path;
        }

        return implode(' › ', $labels);
    }

    /**
     * Filter options for the object kind: raw audit keys as values, readable
     * names as labels — one dictionary for both journal screens.
     *
     * @return array<string, string>
     */
    public static function entityOptions(): array
    {
        $options = [];

        foreach (self::ENTITIES as $entity) {
            $options[$entity] = self::object($entity . ' #0')['label'];
        }

        return $options;
    }

    /** A payload key in the site's language when the journal knows the word, the key itself otherwise. */
    public static function field(string $key): string
    {
        return self::translate('admin-journal.fields.' . $key, $key);
    }

    /**
     * A settings save names its section and fields by id: the registry turns them back into what the admin saw.
     *
     * @param list<mixed> $inputs
     * @return array{section: string, fields: list<string>}
     */
    public static function settings(string $sectionId, array $inputs = []): array
    {
        $registry = app(SettingsRegistry::class);
        $section = $registry->section($sectionId);

        $labels = [];
        foreach ($registry->definitionsFor($sectionId) as $definition) {
            if ($definition->label !== '') {
                $labels[$definition->inputBaseName()] = (string) __($definition->label);
            }
        }

        return [
            'section' => $section !== null && $section->label !== '' ? (string) __($section->label) : '',
            'fields' => array_map(
                static fn(mixed $input): string => $labels[(string) $input] ?? (string) $input,
                $inputs,
            ),
        ];
    }

    /** A stored status (`pending`, `approved`) in the site's language when the journal knows it, as stored otherwise. */
    public static function word(string $value): string
    {
        return preg_match('/\A[a-z_]+\z/', $value) === 1
            ? self::translate('admin-journal.values.' . $value, $value)
            : $value;
    }

    public static function hasField(string $key): bool
    {
        return __('admin-journal.fields.' . $key) !== 'admin-journal.fields.' . $key;
    }

    /**
     * What a screen action saved, by the title or name it submitted: a generic `admin` row has no other object to show.
     *
     * @param array<string, mixed> $meta
     * @return array{label: string, id: string}
     */
    public static function submittedRecord(array $meta, ?string $locale = null): array
    {
        $input = is_array($meta['input'] ?? null) ? $meta['input'] : $meta;
        $id = (string) ( $input['id'] ?? '' );

        foreach (['title', 'name', 'label'] as $key) {
            $value = $input[$key] ?? null;
            $name = trim(is_array($value) ? LocaleText::pick($value, $locale) : ( is_string($value) ? $value : '' ));
            if ($name !== '') {
                // A renamed record keeps the name it was known by, or the row could not be traced back.
                $before = $input[$key . '_before'] ?? null;
                $before = is_string($before) ? trim($before) : '';

                return [
                    'label' =>
                        ( $before !== '' && $before !== $name ? '«' . self::clip($before, 80) . '» → ' : '' )
                            . '«'
                            . self::clip($name, 80)
                            . '»',
                    'id' => ctype_digit($id) && $id !== '0' ? '#' . $id : '',
                ];
            }
        }

        return ['label' => '', 'id' => ''];
    }

    /**
     * Payload fields worth showing. Credential-shaped keys never leave this class: payloads hold whole request inputs.
     *
     * @param  array<string, mixed> $meta
     * @return array<string, string>
     */
    public static function meaningfulMeta(array $meta): array
    {
        $noise = ['request_id', 'ip', 'user_agent', 'url', 'method', 'referrer', 'page'];

        $input = $meta['input'] ?? null;
        if (is_array($input)) {
            unset($meta['input']);
            $meta += $input;
        }

        $out = [];
        foreach ($meta as $key => $value) {
            $name = (string) $key;

            // `<field>__present` marks a submitted checkbox group, not data.
            if (
                str_starts_with($name, '_')
                || str_ends_with($name, '__present')
                || in_array($name, $noise, true)
                || self::isSecret($name)
            ) {
                continue;
            }

            $out[$name] = self::clip(self::scalarize(self::withoutSecrets($value)));
        }

        return $out;
    }

    private static function withoutSecrets(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        $clean = [];
        foreach ($value as $key => $item) {
            if (!is_string($key) || !self::isSecret($key)) {
                $clean[$key] = self::withoutSecrets($item);
            }
        }

        return $clean;
    }

    /**
     * Long payload values are clipped: a fact row is one line, not a document.
     */
    private static function clip(string $value, int $limit = 220): string
    {
        return mb_strlen($value) <= $limit ? $value : mb_substr($value, 0, $limit) . '…';
    }

    public static function isSecret(string $key): bool
    {
        return (bool) preg_match(
            '/(token|csrf|password|passwd|secret|api[_-]?key|authorization|cookie|session|signature)/i',
            $key,
        );
    }

    public static function scalarize(mixed $value): string
    {
        if (is_bool($value)) {
            return (string) __($value ? 'def.yes' : 'def.no');
        }

        if (is_scalar($value) || $value === null) {
            return (string) $value;
        }

        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return is_string($encoded) ? $encoded : '';
    }

    /**
     * @return array{time: string, day: string, full: string}
     */
    public static function when(DateTimeImmutable $moment): array
    {
        // Rows come from the database in its UTC; one written in this request is still in the site's zone.
        $moment = $moment->setTimezone(new DateTimeZone(date_default_timezone_get()));
        $day = $moment->format('Y-m-d');

        $label = match ($day) {
            ( new DateTimeImmutable('today') )->format('Y-m-d') => __('admin-journal.days.today'),
            ( new DateTimeImmutable('yesterday') )->format('Y-m-d') => __('admin-journal.days.yesterday'),
            default => $moment->format('d.m.Y'),
        };

        return [
            'time' => $moment->format('H:i'),
            'day' => $label,
            'full' => $moment->format('d.m.Y H:i:s'),
        ];
    }

    private static function translate(string $key, string $fallback): string
    {
        $label = __($key);

        return $label === $key ? $fallback : $label;
    }

    /**
     * Splits camelCase before flattening separators, so an unknown module action reads as words.
     */
    private static function humanize(string $value): string
    {
        $spaced = preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', ' ', $value) ?? $value;
        $spaced = str_replace(['_', '-', '.'], ' ', $spaced);
        $spaced = trim(preg_replace('/\s+/', ' ', $spaced) ?? $spaced);

        return $spaced === '' ? $value : mb_strtoupper(mb_substr($spaced, 0, 1)) . mb_substr($spaced, 1);
    }

    /**
     * Maps only past-tense last words (roleCreated, profile_updated); matching any word turns toggleDiscordSync into "Synced".
     */
    private static function compoundOperation(string $operation): string
    {
        $words = preg_split('/[\s_\-]+/', self::humanize($operation)) ?: [];
        $last = mb_strtolower(trim((string) ( end($words) ?: '' )));

        if ($last === '' || !str_ends_with($last, 'd')) {
            return $operation;
        }

        foreach ([preg_replace('/ed$/', '', $last), rtrim($last, 'd')] as $candidate) {
            if (is_string($candidate) && isset(self::OPERATIONS[$candidate])) {
                return $candidate;
            }
        }

        return $operation;
    }

    /**
     * Last segment with case kept: humanize() needs the camelCase.
     */
    private static function operation(string $action): string
    {
        $dot = strrpos($action, '.');
        $tail = trim($dot === false ? $action : substr($action, $dot + 1));

        return $tail === '' ? trim($action) : $tail;
    }
}
