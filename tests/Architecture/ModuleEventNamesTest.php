<?php

declare(strict_types = 1);

namespace Flute\Tests\Architecture;

use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\ProjectFiles;

/**
 * A provider that names an event by its text keeps the event class unloaded; the text must still be an event's name.
 */
final class ModuleEventNamesTest extends FluteTestCase
{
    public function test_every_literal_event_name_belongs_to_an_event(): void
    {
        $unknown = [];
        $known = $this->namesOfEvents();
        foreach (glob(self::projectPath('app/Modules/*/Providers/*.php')) ?: [] as $provider) {
            preg_match_all("~->addListener\\(\\s*'([^']+)'~", (string) file_get_contents($provider), $names);
            foreach (array_diff($names[1], $known) as $name) {
                $unknown[] = basename($provider) . ": {$name}";
            }
        }

        self::assertSame([], $unknown);
    }

    /** @return list<string> */
    private function namesOfEvents(): array
    {
        $names = [];
        foreach (ProjectFiles::under(self::projectPath('app')) as $path) {
            if (!str_contains($path, '/Events/')) {
                continue;
            }
            preg_match_all("~const (?:string )?[A-Z_]+ = '([^']+)'~", (string) file_get_contents($path), $found);
            array_push($names, ...$found[1]);
        }

        return $names;
    }
}
