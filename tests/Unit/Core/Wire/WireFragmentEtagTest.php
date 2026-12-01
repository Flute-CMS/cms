<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Wire;

use Flute\Core\Wire\Controllers\WireFragmentController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class WireFragmentEtagTest extends TestCase
{
    public function test_a_fragment_asked_again_with_its_tag_is_answered_304_without_a_body(): void
    {
        $first = WireFragmentController::conditional(new Response('<p>3 online</p>'), Request::create('/wire'));
        $tag = (string) $first->headers->get('ETag');

        self::assertSame(200, $first->getStatusCode());
        self::assertNotSame('', $tag);

        $ask = static function (string $body, string $known): Response {
            $request = Request::create('/wire');
            $request->headers->set('If-None-Match', $known);

            return WireFragmentController::conditional(new Response($body), $request);
        };

        $same = $ask('<p>3 online</p>', $tag);
        self::assertSame(304, $same->getStatusCode());
        self::assertSame('', $same->getContent());
        self::assertSame(
            304,
            $ask('<p>3 online</p>', 'W/' . $tag)->getStatusCode(),
            'a proxy that compressed the body weakens the tag',
        );

        $changed = $ask('<p>4 online</p>', $tag);
        self::assertSame(200, $changed->getStatusCode());
        self::assertSame('<p>4 online</p>', $changed->getContent());
    }

    public function test_a_fragment_never_moves_the_address_bar(): void
    {
        $response = WireFragmentController::conditional(new Response('<p>friends</p>'), Request::create('/wire'));

        self::assertSame('false', $response->headers->get('HX-Push-Url'));
    }

    public function test_an_error_answer_is_never_taken_for_the_fragment(): void
    {
        $request = Request::create('/wire');
        $request->headers->set('If-None-Match', '"' . hash('xxh3', 'gone') . '"');

        $response = WireFragmentController::conditional(new Response('gone', 404), $request);

        self::assertSame(404, $response->getStatusCode());
        self::assertFalse($response->headers->has('ETag'));
    }
}
