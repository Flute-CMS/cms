<?php

declare(strict_types = 1);

// php dump-writer.php <dsn> <seconds>, credentials in DUMP_WRITER_USER / DUMP_WRITER_PASSWORD: inserts an order with three items and
// deletes the oldest order with its items, one transaction each, until the time is up. Prints the count.
$db = new PDO($argv[1], (string) getenv('DUMP_WRITER_USER'), (string) getenv('DUMP_WRITER_PASSWORD'), [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$until = microtime(true) + (float) $argv[2];
$writes = 0;
while (microtime(true) < $until) {
    $db->beginTransaction();
    $db->exec('INSERT INTO orders (total) VALUES (1)');
    $id = (int) $db->lastInsertId();
    $db->exec("INSERT INTO order_items (order_id) VALUES ({$id}), ({$id}), ({$id})");
    $old = (int) $db->query('SELECT MIN(id) FROM orders')->fetchColumn();
    $db->exec("DELETE FROM order_items WHERE order_id = {$old}");
    $db->exec("DELETE FROM orders WHERE id = {$old}");
    $db->commit();
    $writes++;
    if ($writes === 1) {
        fwrite(STDERR, "writing\n");
    }
}
echo $writes;
