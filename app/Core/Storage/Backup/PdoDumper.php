<?php

declare(strict_types = 1);

namespace Flute\Core\Storage\Backup;

use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/**
 * A plain-SQL dump through PDO alone, for hosts where mysqldump/pg_dump cannot run. Rows go in chunks by primary
 * key (`WHERE pk > ? ORDER BY pk`), never by OFFSET, which loses rows when the start of a table is deleted from.
 * Chunks dumped by separate requests share no snapshot: run them while writes are stopped, or use dumpConsistent().
 * A target ending in `.gz` is written as gzip members, one per write.
 */
final class PdoDumper
{
    private const CHUNK = 1000;

    private const CHUNK_BYTES = 8 << 20;

    private const ROWS_PER_INSERT = 100;

    private const INSERT_BYTES = 1 << 20;

    private const MYSQL_ESCAPES = [
        '\\' => '\\\\',
        "\0" => '\\0',
        "\n" => '\\n',
        "\r" => '\\r',
        "'" => "\\'",
        '"' => '\\"',
        "\x1a" => '\\Z',
    ];

    /** @var array<string, int>|null table => rows per chunk */
    private ?array $chunkRows = null;

    public function __construct(
        private readonly PDO $pdo,
        private readonly BackupExclusions $exclusions = new BackupExclusions(),
    ) {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        // The header declares UTF-8: rows must arrive in it whatever the connection was opened with.
        $this->pdo->exec($this->isMysql() ? 'SET NAMES utf8mb4' : "SET client_encoding = 'UTF8'");
    }

    public function start(string $target): DumpCursor
    {
        $dir = dirname($target);
        if (!is_dir($dir) && !@mkdir($dir, 0o775, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create ' . $dir . '.');
        }

        $handle = $this->open($target, 0, truncate: true);
        $this->write(
            $handle,
            $target,
            $this->isMysql()
                ? "SET NAMES utf8mb4;\nSET SESSION SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n"
                . "SET FOREIGN_KEY_CHECKS=0;\nSET UNIQUE_CHECKS=0;\n"
                : "SET client_encoding = 'UTF8';\nSET standard_conforming_strings = on;\n",
        );
        $bytes = $this->close($handle);

        return new DumpCursor($target, $this->tables(), bytes: $bytes);
    }

    public function step(DumpCursor $cursor, float $deadline): DumpCursor
    {
        if ($cursor->done) {
            return $cursor;
        }

        $handle = $this->open($cursor->file, $cursor->bytes, truncate: false);
        $index = $cursor->index;
        $lastKey = $cursor->lastKey;

        try {
            // At least one chunk per call, so a step always moves the dump forward.
            do {
                if (!isset($cursor->tables[$index])) {
                    break;
                }
                $table = $cursor->tables[$index];

                if ($lastKey === null) {
                    $this->write($handle, $cursor->file, $this->definition($table));
                    $lastKey = '';
                }

                $key = $this->singleKey($table);
                if ($key === null) {
                    $this->dumpWhole($handle, $cursor->file, $table);
                    $finished = true;
                } else {
                    [$lastKey, $finished] = $this->dumpChunk($handle, $cursor->file, $table, $key, $lastKey);
                }

                if ($finished) {
                    $this->write($handle, $cursor->file, $this->afterData($table));
                    $index++;
                    $lastKey = null;
                }
            } while (microtime(true) < $deadline);

            $done = !isset($cursor->tables[$index]);
            if ($done && $this->isMysql()) {
                $this->write($handle, $cursor->file, "SET UNIQUE_CHECKS=1;\nSET FOREIGN_KEY_CHECKS=1;\n");
            }
        } catch (Throwable $e) {
            fclose($handle);

            throw $e;
        }

        return new DumpCursor($cursor->file, $cursor->tables, $index, $lastKey, $done, $this->close($handle));
    }

    /** The whole dump on one connection in one snapshot: consistent across tables while the site keeps writing. */
    public function dumpConsistent(string $target): void
    {
        if ($this->isMysql()) {
            $this->pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $this->pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        } else {
            $this->pdo->exec('BEGIN ISOLATION LEVEL REPEATABLE READ READ ONLY');
        }

        try {
            $cursor = $this->start($target);
            while (!$cursor->done) {
                $cursor = $this->step($cursor, \INF);
            }
        } finally {
            $this->pdo->exec('COMMIT');
        }
    }

    /**
     * @param float $stepBudget seconds one web step may take: a table without a key dumps in a single step
     * @return array{seconds: int, bytes: int, unkeyed_too_big: bool}
     */
    public function forecast(float $stepBudget = 8.0): array
    {
        $sizes = [];
        $rows = [];
        foreach ($this->tableStats() as $table => [$bytes, $count]) {
            if (!$this->exclusions->excludes($table)) {
                $sizes[$table] = $bytes;
                $rows[$table] = $count;
            }
        }

        if ($rows === []) {
            return ['seconds' => 0, 'bytes' => 0, 'unkeyed_too_big' => false];
        }

        arsort($rows);
        $largest = (string) array_key_first($rows);
        $perSecond = $this->rowsPerSecond($largest);

        $unkeyedTooBig = false;
        foreach ($rows as $table => $count) {
            if ($this->singleKey($table) === null && ( $count / $perSecond ) > $stepBudget) {
                $unkeyedTooBig = true;
            }
        }

        return [
            'seconds' => (int) ceil(array_sum($rows) / $perSecond),
            'bytes' => (int) array_sum($sizes),
            'unkeyed_too_big' => $unkeyedTooBig,
        ];
    }

    /** @return list<string> */
    private function tables(): array
    {
        $names = $this->isMysql()
            ? $this->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN, 0)
            : $this->query(
                'SELECT tablename FROM pg_tables WHERE schemaname = current_schema() ORDER BY tablename',
            )->fetchAll(PDO::FETCH_COLUMN, 0);

        $tables = array_values(array_filter(
            array_map(strval(...), $names),
            fn(string $table): bool => !$this->exclusions->excludes($table),
        ));
        sort($tables, SORT_STRING);

        return $tables;
    }

    /** @return array<string, array{int, int}> table => [bytes, rows] */
    private function tableStats(): array
    {
        $statement = $this->isMysql()
            ? $this->query(
                'SELECT TABLE_NAME, COALESCE(DATA_LENGTH, 0) + COALESCE(INDEX_LENGTH, 0), COALESCE(TABLE_ROWS, 0) '
                . "FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'",
            )
            : $this->query(
                'SELECT c.relname, pg_total_relation_size(c.oid), GREATEST(c.reltuples, 0)::bigint FROM pg_class c '
                . "JOIN pg_namespace n ON n.oid = c.relnamespace WHERE c.relkind = 'r' AND n.nspname = current_schema()",
            );

        $stats = [];
        foreach ($statement->fetchAll(PDO::FETCH_NUM) as [$table, $bytes, $rows]) {
            $stats[(string) $table] = [(int) $bytes, (int) $rows];
        }

        return $stats;
    }

    private function rowsPerSecond(string $table): float
    {
        $started = microtime(true);
        $sink = fopen('php://memory', 'w+b');
        if ($sink === false) {
            throw new RuntimeException('Cannot time the dump.');
        }
        [$count] = $this->streamRows(
            $sink,
            'forecast.sql',
            $table,
            'SELECT * FROM ' . $this->quoteName($table) . ' LIMIT ' . $this->chunkRows($table),
            [],
        );
        fclose($sink);
        $elapsed = max(microtime(true) - $started, 0.0001);

        return max($count, 1) / $elapsed;
    }

    private function definition(string $table): string
    {
        $name = $this->quoteName($table);
        if ($this->isMysql()) {
            $create = (string) $this->query('SHOW CREATE TABLE ' . $name)->fetchColumn(1);

            return "DROP TABLE IF EXISTS {$name};\n{$create};\n";
        }

        $columns = [];
        $sequences = '';
        $statement = $this->pdo->prepare(
            'SELECT a.attname, format_type(a.atttypid, a.atttypmod), a.attnotnull, pg_get_expr(d.adbin, d.adrelid) '
            . 'FROM pg_attribute a LEFT JOIN pg_attrdef d ON d.adrelid = a.attrelid AND d.adnum = a.attnum '
            . 'WHERE a.attrelid = ?::regclass AND a.attnum > 0 AND NOT a.attisdropped ORDER BY a.attnum',
        );
        $statement->execute([$name]);
        foreach ($statement->fetchAll(PDO::FETCH_NUM) as [$column, $type, $notNull, $default]) {
            if (is_string($default) && preg_match("/nextval\\('([^']+)'/", $default, $match) === 1) {
                $sequences .= 'CREATE SEQUENCE IF NOT EXISTS ' . $match[1] . ";\n";
            }
            $columns[] =
                $this->quoteName((string) $column)
                . ' '
                . $type
                . ( $default !== null ? ' DEFAULT ' . $default : '' )
                . ( $notNull ? ' NOT NULL' : '' );
        }

        $key = $this->primaryKey($table);
        if ($key !== []) {
            $columns[] = 'PRIMARY KEY (' . implode(', ', array_map($this->quoteName(...), $key)) . ')';
        }

        return (
            "DROP TABLE IF EXISTS {$name};\n{$sequences}CREATE TABLE {$name} (\n  "
            . implode(",\n  ", $columns)
            . "\n);\n"
        );
    }

    private function afterData(string $table): string
    {
        if ($this->isMysql()) {
            return '';
        }

        $sql = '';
        $statement = $this->pdo->prepare(
            'SELECT indexdef FROM pg_indexes WHERE schemaname = current_schema() AND tablename = ? '
            . 'AND indexname NOT IN (SELECT conname FROM pg_constraint WHERE contype = \'p\')',
        );
        $statement->execute([$table]);
        foreach ($statement->fetchAll(PDO::FETCH_COLUMN, 0) as $index) {
            $sql .= $index . ";\n";
        }

        $key = $this->singleKey($table);
        $sequence = $key === null
            ? null
            : $this->query(
                'SELECT pg_get_serial_sequence('
                . $this->pdo->quote($this->quoteName($table))
                . ', '
                . $this->pdo->quote($key)
                . ')',
            )->fetchColumn();
        if (is_string($sequence) && $sequence !== '') {
            $sql .=
                'SELECT setval('
                . $this->text($sequence)
                . ', COALESCE((SELECT MAX('
                . $this->quoteName((string) $key)
                . ') FROM '
                . $this->quoteName($table)
                . '), 0) + 1, false);'
                . "\n";
        }

        return $sql;
    }

    /** The primary key column when the key is one column; null for none or a composite one. */
    private function singleKey(string $table): ?string
    {
        $columns = $this->primaryKey($table);

        return count($columns) === 1 ? $columns[0] : null;
    }

    /** @return list<string> */
    private function primaryKey(string $table): array
    {
        if ($this->isMysql()) {
            $statement = $this->pdo->prepare(
                'SELECT COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() '
                . "AND TABLE_NAME = ? AND CONSTRAINT_NAME = 'PRIMARY' ORDER BY ORDINAL_POSITION",
            );
        } else {
            $statement = $this->pdo->prepare(
                'SELECT a.attname FROM pg_index i JOIN pg_attribute a ON a.attrelid = i.indrelid AND a.attnum = ANY(i.indkey) '
                . 'WHERE i.indrelid = ?::regclass AND i.indisprimary ORDER BY array_position(i.indkey::int2[], a.attnum)',
            );
            $table = $this->quoteName($table);
        }
        $statement->execute([$table]);

        return array_values(array_map(strval(...), $statement->fetchAll(PDO::FETCH_COLUMN, 0)));
    }

    /**
     * @param resource $handle
     * @return array{string, bool} the last key written, and whether the table is done
     */
    private function dumpChunk($handle, string $file, string $table, string $key, string $after): array
    {
        $column = $this->quoteName($key);
        $limit = $this->chunkRows($table);
        [$count, $last] = $this->streamRows(
            $handle,
            $file,
            $table,
            'SELECT * FROM '
            . $this->quoteName($table)
            . ( $after === '' ? '' : ' WHERE ' . $column . ' > ?' )
            . ' ORDER BY '
            . $column
            . ' LIMIT '
            . $limit,
            $after === '' ? [] : [$after],
        );

        return [$last === null ? $after : (string) $last[$key], $count < $limit];
    }

    /** @param resource $handle */
    private function dumpWhole($handle, string $file, string $table): void
    {
        $this->streamRows($handle, $file, $table, 'SELECT * FROM ' . $this->quoteName($table), []);
    }

    /** Rows per chunk: a fixed count of large rows would take a web step far past its budget. */
    private function chunkRows(string $table): int
    {
        $this->chunkRows ??= array_map(static fn(array $stat): int => $stat[0] > 0 && $stat[1] > 0
            ? max(1, min(self::CHUNK, intdiv(self::CHUNK_BYTES * $stat[1], $stat[0])))
            : self::CHUNK, $this->tableStats());

        return $this->chunkRows[$table] ?? self::CHUNK;
    }

    /**
     * Writes what the query returns as INSERT statements while reading it, unbuffered on MySQL: memory holds one
     * statement, never the whole result. Nothing else may query this connection until the rows are read out.
     *
     * @param resource $handle
     * @param list<string> $params
     * @return array{int, array<string, mixed>|null} rows written and the last of them
     */
    private function streamRows($handle, string $file, string $table, string $sql, array $params): array
    {
        $buffered = $this->isMysql() && (bool) $this->pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
        if ($buffered) {
            $this->pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        }
        $head = '';
        $values = [];
        $bytes = 0;
        $count = 0;
        $last = null;

        try {
            $statement = $this->pdo->prepare($sql);
            $statement->execute($params);
            while (( $row = $statement->fetch(PDO::FETCH_ASSOC) ) !== false) {
                $head = $head !== '' ? $head : $this->insertHead($table, $row);
                $value = '(' . implode(', ', array_map($this->literal(...), $row)) . ')';
                $values[] = $value;
                $bytes += strlen($value);
                $count++;
                $last = $row;
                // A statement stays under the max_allowed_packet of the server it is restored on.
                if (count($values) === self::ROWS_PER_INSERT || $bytes >= self::INSERT_BYTES) {
                    $this->write($handle, $file, $head . implode(",\n", $values) . ";\n");
                    $values = [];
                    $bytes = 0;
                }
            }
            $statement->closeCursor();
        } finally {
            if ($buffered) {
                $this->pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
            }
        }

        if ($values !== []) {
            $this->write($handle, $file, $head . implode(",\n", $values) . ";\n");
        }

        return [$count, $last];
    }

    /** @param array<string, mixed> $row */
    private function insertHead(string $table, array $row): string
    {
        $columns = implode(', ', array_map($this->quoteName(...), array_map(strval(...), array_keys($row))));

        return 'INSERT INTO ' . $this->quoteName($table) . ' (' . $columns . ") VALUES\n";
    }

    private function literal(mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_bool($value)) {
            return $value ? 'TRUE' : 'FALSE';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        // PostgreSQL hands bytea over as a stream; MySQL hands a BLOB over as a string that is not valid UTF-8.
        if (is_resource($value)) {
            return "decode('" . bin2hex((string) stream_get_contents($value)) . "', 'hex')";
        }
        $value = (string) $value;
        if ($this->isMysql() && !mb_check_encoding($value, 'UTF-8')) {
            return '0x' . bin2hex($value);
        }

        return $this->text($value);
    }

    /**
     * Quoted for the modes the dump header sets, never by the connection: its sql_mode or
     * standard_conforming_strings may differ from the restoring session's and turn a quote into code.
     */
    private function text(string $value): string
    {
        return $this->isMysql()
            ? "'" . strtr($value, self::MYSQL_ESCAPES) . "'"
            : "'" . str_replace("'", "''", $value) . "'";
    }

    private function query(string $sql): PDOStatement
    {
        $statement = $this->pdo->query($sql);
        if ($statement === false) {
            throw new RuntimeException('Query failed: ' . $sql);
        }

        return $statement;
    }

    private function quoteName(string $name): string
    {
        return $this->isMysql() ? '`' . str_replace('`', '``', $name) . '`' : '"' . str_replace('"', '""', $name) . '"';
    }

    private function isMysql(): bool
    {
        return $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    }

    /** @return resource */
    private function open(string $file, int $bytes, bool $truncate)
    {
        $handle = @fopen($file, $truncate ? 'wb' : 'c+b');
        if (
            $handle === false
            || !$truncate && ( !ftruncate($handle, max(0, $bytes)) || fseek($handle, $bytes) !== 0 )
        ) {
            throw new RuntimeException('Cannot write the dump to ' . $file . '.');
        }

        return $handle;
    }

    /** @param resource $handle */
    private function write($handle, string $file, string $sql): void
    {
        if ($sql === '') {
            return;
        }
        $bytes = str_ends_with($file, '.gz') ? (string) gzencode($sql, 6) : $sql;
        if (fwrite($handle, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('Cannot write the dump to ' . $file . ': the disk may be full.');
        }
    }

    /** @param resource $handle */
    private function close($handle): int
    {
        fflush($handle);
        $bytes = (int) ftell($handle);
        fclose($handle);

        return $bytes;
    }
}
