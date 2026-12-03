<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Debug\Exception;

use Cycle\Database\Exception\StatementException;
use Flute\Core\Debug\Exception\FluteExceptionContext;
use Flute\Core\Debug\Exception\FluteExceptionHints;
use Flute\Core\Debug\Exception\FluteExceptionLang;
use Illuminate\View\ViewException;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class FluteExceptionBladeTest extends TestCase
{
    private const SQL_ERROR = "SQLSTATE[42S22]: Column not found: 1054 Unknown column 'gateway.methods' in 'SELECT'";

    public function test_view_wrappers_fold_into_the_error_they_repeat(): void
    {
        $error = new StatementException(
            new PDOException(self::SQL_ERROR),
            'SELECT `gateway`.`methods` FROM `gateways`',
        );
        $message = $error->getMessage();

        for ($i = 0; $i < 4; $i++) {
            $message .= ' (View: /site/views/tab-bar.blade.php)';
            $error = new ViewException($message, 0, 1, __FILE__, __LINE__, $error);
        }

        $context = FluteExceptionContext::fromThrowable($error);

        self::assertCount(1, $context['chain']);
        self::assertSame(self::SQL_ERROR, $context['message']);
        self::assertSame(['/site/views/tab-bar.blade.php'], $context['chain'][0]['views']);
        self::assertSame('SELECT `gateway`.`methods` FROM `gateways`', $context['chain'][0]['query']);
        self::assertContains('ViewException', $context['chain'][0]['wrapped_by']);
    }

    public function test_a_cause_with_its_own_message_stays_in_the_chain(): void
    {
        $context = FluteExceptionContext::fromThrowable(
            new RuntimeException('Saving failed', 0, new RuntimeException('Disk full')),
        );

        self::assertCount(2, $context['chain']);
        self::assertSame('Saving failed', $context['message']);
    }

    public function test_a_missing_column_points_to_the_migrations(): void
    {
        $hint = FluteExceptionHints::for(self::SQL_ERROR, new FluteExceptionLang());

        self::assertNotNull($hint);
        self::assertSame('php flute migrate', $hint['command']);
        self::assertNull(FluteExceptionHints::for('Undefined variable $user', new FluteExceptionLang()));
    }
}
