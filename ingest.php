<?php
// ESP32 HTTP POST: live stock readings and Telegram alerts.
date_default_timezone_set('Asia/Kuala_Lumpur');
$cfg = require __DIR__ . '/config.php';
require __DIR__ . '/lib.php';
header('Content-Type: text/plain');

// Verify the API key sent by the ESP32 device.
if (!hash_equals($cfg['api_key'], $_POST['key'] ?? '')) {
    http_response_code(403);
    exit('forbidden');
}

// Connect to MySQL and record the current server time.
$db = appDb();
$now = time();

// Prepare queries for current readings, history and low-stock alert status.
$saveCurrent = $db->prepare(
    'INSERT INTO current_stock (container_id, weight, ts) VALUES (?, ?, ?)
     ON DUPLICATE KEY UPDATE weight = VALUES(weight), ts = VALUES(ts)'
);
$lastHistory = $db->prepare('SELECT weight, ts FROM stock_history WHERE container_id = ? ORDER BY ts DESC, reading_id DESC LIMIT 1');
$saveHistory = $db->prepare('INSERT INTO stock_history (container_id, weight, ts) VALUES (?, ?, ?)');
$getLow = $db->prepare('SELECT low FROM stock_alert WHERE container_id = ? FOR UPDATE');
$saveLow = $db->prepare(
    'INSERT INTO stock_alert (container_id, low) VALUES (?, ?)
     ON DUPLICATE KEY UPDATE low = VALUES(low)'
);

foreach (getItems($db, $cfg) as $it) {
    if (!isset($_POST[$it['field']])) continue;
    if (!is_numeric($_POST[$it['field']])) continue;

    $weight = max(0.0, (float)$_POST[$it['field']]);
    if (!is_finite($weight) || $weight > $it['max'] * 1.2) continue;
    $id = $it['container_id'];

    // Latest sensor measurement (shown on dashboard).
    $saveCurrent->execute([$id, $weight, $now]);

    // Add history only if weight changes significantly or after five minutes.
    $lastHistory->execute([$id]);
    $last = $lastHistory->fetch(PDO::FETCH_ASSOC);
    if (!$last || abs((float)$last['weight'] - $weight) > 0.005 || $now - (int)$last['ts'] > 300) {
        $saveHistory->execute([$id, $weight, $now]);
    }

  // Check the previous low-stock status.
$shouldSendAlert = false;

$db->beginTransaction();

try {
    $getLow->execute([$id]);
    $lowRow = $getLow->fetch(PDO::FETCH_ASSOC);
    $wasLow = $lowRow ? (int)$lowRow['low'] : 0;

    // Trigger an alert when the weight falls below the minimum threshold.
    if ($weight < $it['min'] && !$wasLow) {
        $saveLow->execute([$id, 1]);
        $shouldSendAlert = true;

    // Reset the alert status after the stock is refilled.
    } elseif ($weight > $it['min'] + 0.2 && $wasLow) {
        $saveLow->execute([$id, 0]);
    }

    $db->commit();

} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }

    throw $e;
}
// Send Telegram notification when a new low-stock condition is detected.
if ($shouldSendAlert) {
    telegram($cfg, sprintf(
        "⚠️ LOW STOCK\n%s is down to %.2f kg (minimum %.2f kg).\nPlease restock.",
        $it['label'],
        $weight,
        $it['min']
    ));
}
}
echo 'ok';