<?php

declare(strict_types = 1);

namespace Flute\Core\Legal;

use DateTimeImmutable;
use Flute\Core\Database\Entities\CookieConsentRecord;
use Flute\Core\Localization\LocaleText;

/**
 * Cookie-consent state. The cookie holds `all` or `necessary`, followed by `.<random id>`
 * once the choice was journaled; no cookie means the visitor has not decided yet. With the banner off, every category counts as granted.
 *
 * Server-side checks only work on uncached responses — anonymous GETs can be
 * served from the page cache. Gate third-party scripts with `@consent('x')`
 * instead: it defers them in the markup and consent.js runs them on the client.
 */
final class CookieConsent
{
    public const COOKIE = 'flute_consent';

    public const CATEGORIES = ['necessary', 'analytics', 'marketing'];

    public static function enabled(): bool
    {
        return filter_var(config('legal.cookie_consent.enabled', true), FILTER_VALIDATE_BOOLEAN);
    }

    /** The admin's banner text in the visitor's language, else the built-in one. */
    public static function text(): string
    {
        $text = LocaleText::configMap('legal.cookie_consent.text')[LocaleText::currentLocale()] ?? '';

        return trim($text) !== '' ? $text : (string) __('legal.cookie.text');
    }

    /**
     * Granted categories for a raw cookie value; empty list = undecided.
     *
     * @return list<string>
     */
    public static function parse(?string $raw): array
    {
        return match (explode('.', strtolower(trim((string) $raw)), 2)[0]) {
            'all' => self::CATEGORIES,
            'necessary' => ['necessary'],
            default => [],
        };
    }

    /**
     * Counts one choice: a statistic, not proof of consent. Only a hash of the visitor id is stored, never an IP or account.
     *
     * @return bool false when the choice or the id is malformed, or there is no banner
     */
    public static function log(string $choice, string $visitor): bool
    {
        if (
            !self::enabled()
            || !in_array($choice, ['all', 'necessary'], true)
            || preg_match('/\A[a-f0-9]{32}\z/', $visitor) !== 1
        ) {
            return false;
        }

        $visitorHash = hash('sha256', $visitor);
        $version = hash('sha256', self::text());
        $last = CookieConsentRecord::query()->where('visitorHash', $visitorHash)->orderBy('id', 'DESC')->fetchOne();
        if ($last !== null && $last->version === $version && $last->categories === self::parse($choice)) {
            return true;
        }

        $record = new CookieConsentRecord();
        $record->visitorHash = $visitorHash;
        $record->categories = self::parse($choice);
        $record->version = $version;
        $record->acceptedAt = new DateTimeImmutable();
        $record->saveOrFail();

        return true;
    }

    public static function allows(string $category, ?string $raw, bool $enabled = true): bool
    {
        if (!$enabled || $category === 'necessary') {
            return true;
        }

        return in_array($category, self::parse($raw), true);
    }

    /**
     * Turn every `<script>` in $html into an inert `text/plain` block tagged with
     * its category; consent.js restores and runs it once that category is granted.
     * A duplicate `type` attribute is harmless: HTML keeps the first occurrence.
     */
    public static function defer(string $html, string $category, bool $enabled = true): string
    {
        if (!$enabled || $category === 'necessary') {
            return $html;
        }

        $category = preg_replace('/[^a-z0-9_-]/', '', strtolower($category)) ?: 'analytics';

        return (string) preg_replace(
            '/<script\b/i',
            '<script type="text/plain" data-consent="' . $category . '"',
            $html,
        );
    }
}
