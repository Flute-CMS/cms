<?php

declare(strict_types = 1);

namespace Flute\Core\Theme\Authoring;

use Flute\Core\Modules\Studio\Fonts\FontRegistry;
use Flute\Core\Resilience\OutboundHttp;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;

/**
 * The `fonts` a generated theme names, turned into theme.json entries: a family the site has is used as it is,
 * any other is downloaded from Google Fonts now, by the server, into the theme's own folder.
 */
final class ThemeFontDownload
{
    public const MAX_FAMILIES = 4;

    public const MAX_FILE_BYTES = 400_000;

    public const MAX_FAMILY_BYTES = 2_500_000;

    public const DEADLINE_SECONDS = 40;

    public const SUBSETS = ['latin', 'latin-ext', 'cyrillic', 'cyrillic-ext'];

    private const STYLESHEET = 'https://fonts.googleapis.com/css2';

    private const FILE_HOST = 'fonts.gstatic.com';

    /** Google answers with woff2 only to a browser it knows takes it. */
    private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    private const WEIGHTS = [400, 500, 600, 700, 800];

    private float $deadline = 0.0;

    public function __construct(
        private ?ClientInterface $http = null,
        private ?FontRegistry $registry = null,
    ) {
    }

    /**
     * @param string $base the theme folder relative to the site root, with a trailing slash
     * @param array<array-key, mixed> $families family names
     * @param array<array-key, mixed> $kept the theme's current `fonts` entries; a family whose files are all there is not fetched again
     * @return array{0: list<array<string, mixed>>, 1: array<string, string>} theme.json entries, font file path => bytes
     *
     * @throws \InvalidArgumentException a name that is not a family, or a family that could not be downloaded
     */
    public function entries(string $base, array $families, array $kept = []): array
    {
        $entries = [];
        $files = [];
        $this->deadline = microtime(true) + self::DEADLINE_SECONDS;

        foreach (array_slice($families, 0, self::MAX_FAMILIES) as $family) {
            $family = trim(is_string($family) ? $family : '');

            if (preg_match('/^[A-Za-z0-9 ]{2,40}$/', $family) !== 1) {
                throw new \InvalidArgumentException("font '{$family}': a font family name, e.g. \"Russo One\"");
            }

            $own = $this->kept($base, $family, $kept) ?? $this->site($family);

            if ($own !== null) {
                array_push($entries, ...$own);

                continue;
            }

            [$fetched, $bytes] = $this->download($base, $family);
            array_push($entries, ...$fetched);
            $files += $bytes;
        }

        return [$entries, $files];
    }

    /** @return ?list<array<string, mixed>> */
    private function kept(string $base, string $family, array $kept): ?array
    {
        $entries = array_values(array_filter(
            $kept,
            static fn(mixed $entry): bool => (
                is_array($entry)
                && strcasecmp((string) ( $entry['family'] ?? '' ), $family) === 0
                && is_array($entry['files'] ?? null)
                && $entry['files'] !== []
            ),
        ));

        foreach ($entries as $entry) {
            foreach ($entry['files'] as $file) {
                if (!is_string($file) || !is_file(path($base . FontRegistry::THEME_SOURCE . '/' . basename($file)))) {
                    return null;
                }
            }
        }

        return $entries === [] ? null : $entries;
    }

    /** @return ?list<array<string, mixed>> a family the site already serves: bundled or uploaded */
    private function site(string $family): ?array
    {
        $known = $this->registry()->match($family);

        return (
            $known !== null
            && $known['available']
            && in_array($known['source'], [FontRegistry::SOURCE_CORE, FontRegistry::SOURCE_USER], true)
                ? [['family' => (string) $known['family']]]
                : null
        );
    }

    /**
     * @return array{0: list<array<string, mixed>>, 1: array<string, string>}
     *
     * @throws \InvalidArgumentException
     */
    private function download(string $base, string $family): array
    {
        try {
            $faces = $this->faces($family);
            $entries = [];
            $files = [];
            $total = 0;
            $slug = FontRegistry::slug($family);
            $seen = [];

            foreach ($faces as $face) {
                $low = explode(' ', $face['weight'])[0];

                // A variable family asked weight by weight answers one file for all of them: one face, widened.
                if (isset($seen[$face['url']])) {
                    [$index, $from] = $seen[$face['url']];
                    $entries[$index]['weight'] = FontRegistry::weight($from . ' ' . $low);

                    continue;
                }

                $name = $slug . '-' . $low . '-' . $face['subset'] . '.woff2';
                $bytes = $this->file($face['url']);
                $total += strlen($bytes);

                if ($total > self::MAX_FAMILY_BYTES) {
                    throw new \RuntimeException('its files are larger than ' . self::MAX_FAMILY_BYTES . ' bytes');
                }

                $files[$base . FontRegistry::THEME_SOURCE . '/' . $name] = $bytes;
                $seen[$face['url']] = [count($entries), $low];
                $entries[] = [
                    'family' => $family,
                    'weight' => $face['weight'],
                    'style' => 'normal',
                    'unicode-range' => $face['range'],
                    'files' => [$name],
                ];
            }

            return [$entries, $files];
        } catch (\RuntimeException|GuzzleException $e) {
            throw new \InvalidArgumentException(
                "font '{$family}' could not be downloaded ("
                    . $e->getMessage()
                    . ') — name one of the site\'s own '
                    . 'families instead: '
                    . implode(', ', $this->own()),
                0,
                $e,
            );
        }
    }

    /**
     * Variable families answer the range in one stylesheet; static ones refuse it, so each weight is asked alone.
     *
     * @return list<array{weight: string, subset: string, url: string, range: string}>
     */
    private function faces(string $family): array
    {
        $name = str_replace(' ', '+', $family);
        $css = $this->stylesheet($name . ':wght@400..800');
        $faces = $css === null ? [] : $this->parse($css);

        if ($faces === []) {
            foreach (self::WEIGHTS as $weight) {
                $css = $this->stylesheet($name . ':wght@' . $weight);
                array_push($faces, ...$css === null ? [] : $this->parse($css));
            }
        }

        if ($faces === []) {
            throw new \RuntimeException(
                'Google Fonts has no such family with Latin or Cyrillic between weights 400 and 800',
            );
        }

        return $faces;
    }

    private function stylesheet(string $family): ?string
    {
        return $this->fetch(self::STYLESHEET . '?family=' . $family . '&display=swap', 200_000);
    }

    /** @return list<array{weight: string, subset: string, url: string, range: string}> */
    private function parse(string $css): array
    {
        preg_match_all('#/\*\s*([a-z0-9-]+)\s*\*/\s*@font-face\s*\{([^}]*)\}#i', $css, $blocks, PREG_SET_ORDER);
        $faces = [];

        foreach ($blocks as [, $subset, $body]) {
            $subset = strtolower($subset);

            if (
                !in_array($subset, self::SUBSETS, true)
                || preg_match('/font-style:\s*normal\b/i', $body) !== 1
                || preg_match('/font-weight:\s*(\d{3}(?: \d{3})?)\s*;/', $body, $weight) !== 1
                || preg_match('/src:\s*url\(([^)\s]+)\)\s*format\([\'"]woff2[\'"]\)/i', $body, $url) !== 1
                || preg_match('/unicode-range:\s*([^;]+);/i', $body, $range) !== 1
            ) {
                continue;
            }

            $faces[] = [
                'weight' => FontRegistry::weight($weight[1]),
                'subset' => $subset,
                'url' => trim($url[1], '\'"'),
                'range' => FontRegistry::unicodeRange($range[1]) ?? throw new \RuntimeException(
                    'a malformed unicode-range',
                ),
            ];
        }

        return $faces;
    }

    private function file(string $url): string
    {
        $parts = parse_url($url);

        if (
            !is_array($parts)
            || ( $parts['scheme'] ?? '' ) !== 'https'
            || strtolower((string) ( $parts['host'] ?? '' )) !== self::FILE_HOST
            || isset($parts['port'])
            || isset($parts['user'])
            || isset($parts['pass'])
        ) {
            throw new \RuntimeException('the stylesheet points at another host');
        }

        $bytes = $this->fetch($url, self::MAX_FILE_BYTES) ?? throw new \RuntimeException('a font file was refused');

        if (!str_starts_with($bytes, 'wOF2')) {
            throw new \RuntimeException('an answer is not a woff2 font');
        }

        return $bytes;
    }

    /** null for any answer but 200 */
    private function fetch(string $url, int $limit): ?string
    {
        $left = $this->deadline - microtime(true);

        if ($left <= 0) {
            throw new \RuntimeException('it took longer than ' . self::DEADLINE_SECONDS . ' seconds');
        }

        $this->http ??= OutboundHttp::client('theme_fonts', ['connect_timeout' => 5, 'timeout' => 15]);
        $response = $this->http->request('GET', $url, [
            'headers' => ['User-Agent' => self::USER_AGENT],
            'allow_redirects' => false,
            'http_errors' => false,
            'connect_timeout' => 5,
            'timeout' => min(15.0, $left),
            'curl' => defined('CURLOPT_MAXFILESIZE') ? [CURLOPT_MAXFILESIZE => $limit] : [],
        ]);

        if ($response->getStatusCode() !== 200) {
            return null;
        }

        $bytes = (string) $response->getBody();

        if (strlen($bytes) > $limit) {
            throw new \RuntimeException("an answer is larger than {$limit} bytes");
        }

        return $bytes;
    }

    /** @return list<string> */
    private function own(): array
    {
        $names = [];

        foreach ($this->registry()->all() as $family) {
            if (
                $family['available']
                && in_array($family['source'], [FontRegistry::SOURCE_CORE, FontRegistry::SOURCE_USER], true)
            ) {
                $names[] = (string) $family['family'];
            }
        }

        return $names;
    }

    private function registry(): FontRegistry
    {
        return $this->registry ??= new FontRegistry();
    }
}
