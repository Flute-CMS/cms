<?php

declare(strict_types = 1);

namespace Flute\Tests\Architecture;

use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\ProjectFiles;

/**
 * Every __('domain.key') literal of a module's own domain needs a text in every shipped language.
 */
final class ModuleTextKeysTest extends FluteTestCase
{
    private const CALL = "~(?<![A-Za-z0-9_>:$])(?:__|t|trans)\\(\\s*'([a-z0-9_-]+)\\.([a-z0-9_.]*[a-z0-9_])'\\s*[,)]~";

    public function test_every_literal_key_of_a_module_is_translated(): void
    {
        $missing = [];
        foreach (glob(self::projectPath('app/Modules/*'), GLOB_ONLYDIR) ?: [] as $module) {
            $files = [];
            foreach (glob($module . '/Resources/lang/*/*.php') ?: [] as $file) {
                $files[basename(dirname($file))][basename($file, '.php')] = $file;
            }
            if ($files === []) {
                continue;
            }
            $texts = [];
            foreach (ProjectFiles::under($module) as $path) {
                if (preg_match('~/(Tests|Resources/lang)/~', $path)) {
                    continue;
                }
                preg_match_all(self::CALL, (string) file_get_contents($path), $calls, PREG_SET_ORDER);
                foreach ($calls as [, $domain, $key]) {
                    foreach ($files as $locale => $domains) {
                        if (!isset($domains[$domain])) {
                            continue;
                        }
                        $text = $texts[$domains[$domain]] ??= require $domains[$domain];
                        foreach (explode('.', $key) as $segment) {
                            $text = is_array($text) ? $text[$segment] ?? null : null;
                        }
                        if ($text === null) {
                            $missing[] = basename($module) . " {$locale}: {$domain}.{$key}";
                        }
                    }
                }
            }
        }

        self::assertSame([], array_values(array_unique($missing)));
    }
}
