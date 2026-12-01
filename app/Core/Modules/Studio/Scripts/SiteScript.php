<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Scripts;

use Flute\Core\Http\CspNonce;
use Flute\Core\Modules\Sections\Document\StaleRevisionException;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Skin\SkinCompiler;

/**
 * The site's own JavaScript: one text in the `scripts` layer, draft until published like every layer.
 * Arbitrary code on every visitor's page, so reading and writing it take the owner right.
 */
final class SiteScript
{
    public const LAYER = 'scripts';

    public const MAX = 65_536;

    public const PERMISSION = 'admin.boss';

    public const PREFIX = 'site-';

    private const RUNTIME = __DIR__ . '/../Resources/assets/site/studio-site-script.js';

    public function __construct(
        private readonly SiteLayers $layers,
    ) {
    }

    public function draft(): string
    {
        $draft = $this->layers->get(self::LAYER)['draft'];

        return is_string($draft) ? $draft : '';
    }

    public function revision(): int
    {
        return $this->layers->get(self::LAYER)['revision'];
    }

    /**
     * @return array{before: int, after: int}
     * @throws \InvalidArgumentException|StaleRevisionException
     */
    public function save(string $script, ?int $revision = null): array
    {
        $before = $revision ?? $this->revision();

        return ['before' => $before, 'after' => $this->restore($script, $before)];
    }

    /**
     * @return array{before: int, after: int}
     * @throws StaleRevisionException
     */
    public function reset(?int $revision = null): array
    {
        return $this->save('', $revision);
    }

    /**
     * Every way into the draft (save, journal undo, version restore) passes the same lint.
     *
     * @throws \InvalidArgumentException|StaleRevisionException
     */
    public function restore(array|string $script, int $revision): int
    {
        $script = is_string($script) ? trim($script) : '';
        $error = SiteScriptLint::run($script)[0] ?? null;

        if ($error !== null) {
            throw new \InvalidArgumentException($error['message'] . ' (line ' . $error['line'] . ')');
        }

        $written = $this->layers->write(self::LAYER, $script, $revision);
        $this->sweep();

        return $written;
    }

    /** The one deferred `<script>` for this text, '' for none. `data-line` = file lines before the author's first. */
    public static function tag(string $script): string
    {
        $file = self::file($script);

        if ($file === null) {
            return '';
        }

        $directory = self::directory();

        if (!is_file($directory . '/' . $file['name'])) {
            self::write($directory, $file['name'], $file['body']);
        }

        return (
            '<script defer src="'
            . e((string) url(SkinCompiler::DIRECTORY . '/' . $file['name']))
            . '" data-studio-site-script data-line="'
            . $file['lines']
            . '"'
            . CspNonce::attribute()
            . '></script>'
        );
    }

    /**
     * Removes every script file but the live one and the current draft's. A file name is 64 bits of the text's hash,
     * so a draft file is readable only by whoever was handed its URL, and only until the draft changes.
     */
    public function sweep(): void
    {
        $row = $this->layers->get(self::LAYER);
        $keep = [];

        foreach ([$row['draft'], $row['published']] as $text) {
            $file = is_string($text) ? self::file($text) : null;

            if ($file !== null) {
                $keep[] = $file['name'];
            }
        }

        foreach (glob(self::directory() . '/' . self::PREFIX . '*.js') ?: [] as $path) {
            if (!in_array(basename($path), $keep, true)) {
                @unlink($path);
            }
        }
    }

    /** @return array{name: string, body: string, lines: int}|null null = no script to serve */
    private static function file(string $script): ?array
    {
        if (trim($script) === '' || strlen($script) > self::MAX) {
            return null;
        }

        $head = (string) file_get_contents(self::RUNTIME) . "\ntry{\n";
        $body = $head . $script . "\n}catch(e){window.flute.site.fail(e)}\n";

        return [
            'name' => self::PREFIX . substr(hash('sha256', $body), 0, 16) . '.js',
            'body' => $body,
            'lines' => substr_count($head, "\n"),
        ];
    }

    private static function directory(): string
    {
        return SkinCompiler::root();
    }

    private static function write(string $directory, string $name, string $body): void
    {
        if (!is_dir($directory) && !mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new \RuntimeException("Unable to create '{$directory}'.");
        }

        $temporary = $directory . '/.' . $name . '.' . bin2hex(random_bytes(4));

        if (file_put_contents($temporary, $body, LOCK_EX) === false || !rename($temporary, $directory . '/' . $name)) {
            throw new \RuntimeException("Unable to write '{$name}'.");
        }
    }
}
