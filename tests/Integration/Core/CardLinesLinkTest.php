<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Players\Values\CardLine;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** `<x-card-lines>` prints a line's link by the site's one link rule. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CardLinesLinkTest extends IntegrationTestCase
{
    public function test_a_line_link_follows_the_site_link_rule(): void
    {
        $this->bootApp('/');
        $tmp = sys_get_temp_dir() . '/flute-card-lines-' . bin2hex(random_bytes(6));
        mkdir($tmp, 0o777, true);
        template()->addNamespace('zzcardlines', $tmp);
        file_put_contents($tmp . '/probe.blade.php', '<x-card-lines :lines="$lines" />');

        try {
            $hrefs = [];
            foreach (['t.me/site', 'steam://connect/1.2.3.4', '/players/1', "java\tscript:alert(1)"] as $url) {
                $html = view('zzcardlines::probe', ['lines' => [new CardLine('x', 'v', url: $url)]])->render();
                preg_match('~<a [^>]*class="link" href="([^"]*)"(\s+target="_blank")?~', $html, $m);
                $hrefs[] = [html_entity_decode($m[1] ?? ''), isset($m[2])];
            }

            self::assertSame(['https://t.me/site', true], $hrefs[0]);
            self::assertSame(['steam://connect/1.2.3.4', false], $hrefs[1]);
            self::assertSame([(string) url('/players/1'), false], $hrefs[2]);
            self::assertStringStartsWith((string) url('/'), $hrefs[3][0]);
        } finally {
            exec('rm -rf ' . escapeshellarg($tmp));
        }
    }
}
