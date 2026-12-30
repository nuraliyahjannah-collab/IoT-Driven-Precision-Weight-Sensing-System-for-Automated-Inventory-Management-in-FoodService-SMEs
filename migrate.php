<?php
// ONE-TIME: copies the old data from stock.db (SQLite) into MySQL.
// Open http://localhost/stock/migrate.php once, then DELETE this file.
require __DIR__ . '/lib.php';
header('Content-Type: text/plain');

// Locate the old SQLite database file before starting the one-time migration.
$file = __DIR__ . '/stock.db';
if (!file_exists($file)) exit("No stock.db found, nothing to copy.\n");

$my = appDb();
$lite = new PDO('sqlite:' . $file);
$lite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// accounts
$n = 0;
try {
    $ins = $my->prepare('INSERT IGNORE INTO users (id, name, email, password) VALUES (?, ?, ?, ?)');
    foreach ($lite->query('SELECT id, name, email, password FROM users') as $r) {
        $ins->execute([$r['id'], $r['name'], $r['email'], $r['password']]);
        $n += $ins->rowCount();
    }
} catch (Exception $e) { echo "users: skipped (" . $e->getMessage() . ")\n"; }
echo "users copied: $n\n";

// settings (names and minimum levels)
$n = 0;
try {
    $ins = $my->prepare('REPLACE INTO settings (field, label, min_kg) VALUES (?, ?, ?)');
    foreach ($lite->query('SELECT field, label, min_kg FROM settings') as $r) {
        $ins->execute([$r['field'], $r['label'], $r['min_kg']]);
        $n++;
    }
} catch (Exception $e) { echo "settings: skipped (" . $e->getMessage() . ")\n"; }
echo "settings copied: $n\n";

// reading history (only if MySQL history is still empty, so running twice cannot duplicate it)
$n = 0;
if ((int)$my->query('SELECT COUNT(*) FROM readings')->fetchColumn() === 0) {
    try {
        $my->beginTransaction();
        $ins = $my->prepare('INSERT INTO readings (item, weight, ts) VALUES (?, ?, ?)');
        foreach ($lite->query('SELECT item, weight, ts FROM readings ORDER BY ts') as $r) {
            $ins->execute([$r['item'], $r['weight'], $r['ts']]);
            $n++;
        }
        $my->commit();
    } catch (Exception $e) { $my->rollBack(); echo "readings: skipped (" . $e->getMessage() . ")\n"; }
}
echo "readings copied: $n\n";

echo "\nDone. Now DELETE migrate.php. Keep stock.db as a backup.\n";
