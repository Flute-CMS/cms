<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\ServerQuery;

use Flute\Core\ServerQuery\QueryFailure;
use Flute\Core\ServerQuery\QueryResult;
use Flute\Core\ServerQuery\Transport\HttpJson;
use Flute\Tests\Support\FluteTestCase;
use ReflectionMethod;

/** The transport used where curl is missing: status from the response headers, body as sent. */
final class HttpJsonStreamTest extends FluteTestCase
{
    public function test_the_status_line_and_body_come_back(): void
    {
        self::assertSame(
            [403, '{"error":1}'],
            $this->stream(new FakeHttpAnswer('HTTP/1.1 403 Forbidden', '{"error":1}')),
        );
        self::assertSame([200, '{"ok":true}'], $this->stream(new FakeHttpAnswer('HTTP/1.1 200 OK', '{"ok":true}')));
    }

    public function test_an_unreachable_host_is_no_answer(): void
    {
        try {
            $this->stream(null);
            self::fail('a host that never answered was read');
        } catch (QueryFailure $e) {
            self::assertSame(QueryResult::ERROR_NO_ANSWER, $e->reason);
        }
    }

    /** @return array{0: int, 1: string} */
    private function stream(?FakeHttpAnswer $answer): array
    {
        FakeHttpAnswer::$next = $answer;
        stream_wrapper_unregister('http');
        stream_wrapper_register('http', FakeHttpAnswer::class);

        try {
            return ( new ReflectionMethod(HttpJson::class, 'stream') )->invoke(
                null,
                'http://203.0.113.5/status',
                1.0,
                ['Accept' => 'application/json'],
                null,
                false,
            );
        } finally {
            stream_wrapper_restore('http');
        }
    }
}

/** Stands in for the http:// wrapper; a userland stream's meta data is this object, cast to the header lines it holds. */
final class FakeHttpAnswer extends \ArrayObject
{
    public static ?self $next = null;

    private static string $unread = '';

    /** @var resource|null set by PHP on every userland wrapper */
    public $context;

    public function __construct(
        string $statusLine = '',
        private string $body = '',
    ) {
        parent::__construct($statusLine === '' ? [] : [$statusLine]);
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$opened): bool
    {
        if (self::$next === null) {
            return false;
        }
        $this->exchangeArray(self::$next->getArrayCopy());
        self::$unread = self::$next->body;

        return true;
    }

    public function stream_read(int $count): string
    {
        $chunk = substr(self::$unread, 0, $count);
        self::$unread = substr(self::$unread, strlen($chunk));

        return $chunk;
    }

    public function stream_eof(): bool
    {
        return self::$unread === '';
    }
}
