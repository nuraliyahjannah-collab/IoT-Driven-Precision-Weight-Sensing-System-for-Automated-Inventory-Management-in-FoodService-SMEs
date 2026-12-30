
<?php
// Establish connection between PHP and MySQL database.
// Create and reuse the application's MySQL database connection.
function appDb(): PDO {
    static $db = null;

    if ($db !== null) {
        return $db;
    }

    // Retrieve MySQL configuration.
    $c = (require __DIR__ . '/config.php')['mysql'];

    // Create a PDO connection to the stockinventory_db database.
    $db = new PDO(
        "mysql:host={$c['host']};dbname={$c['name']};charset=utf8mb4",
        $c['user'],
        $c['pass'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    return $db;
}

// Keep ESP32 field names and frontend ordering from config.php; take labels/thresholds
// and container IDs from stock_container. This also supports renaming stock items.
// Combine configured sensor fields with container names and thresholds from the database.
function getItems(PDO $db, array $cfg): array {
    $byField = [];
    foreach ($db->query('SELECT container_id, sensor_key, container_name, min_kg FROM stock_container') as $row) {
        $byField[$row['sensor_key']] = $row;
    }

    $items = [];
    foreach ($cfg['items'] as $it) {
        $field = $it['field'];
        if (!isset($byField[$field])) continue;
        $row = $byField[$field];
        $it['container_id'] = (int)$row['container_id'];
        $it['name'] = $row['container_name'];
        $it['label'] = $row['container_name'];
        $it['min'] = (float)$row['min_kg'];
        $items[] = $it;
    }
    return $items;
}

// Send low-stock notifications through Telegram.
// Send a Telegram message to the chat IDs configured in config.php.
function telegram(array $cfg, string $text): bool {
    $GLOBALS['tg_error'] = '';
    $t = $cfg['telegram'] ?? [];

    // Check Telegram bot configuration.
    if (empty($t['bot_token']) || empty($t['chat_ids'])) {
        $GLOBALS['tg_error'] = 'bot_token or chat_ids is empty in config.php';
        return false;
    }

    $ok = true;

    // Send the notification to the configured chat IDs.
    foreach ($t['chat_ids'] as $chat) {
        $ctx = stream_context_create(['http' => [
            'method' => 'POST',
            'timeout' => 5,
            'ignore_errors' => true,
            'header' => 'Content-Type: application/x-www-form-urlencoded',
            'content' => http_build_query([
                'chat_id' => $chat,
                'text' => $text
            ]),
        ]]);

        $res = @file_get_contents(
            "https://api.telegram.org/bot{$t['bot_token']}/sendMessage",
            false,
            $ctx
        );

        if ($res === false) {
            $GLOBALS['tg_error'] = 'Cannot reach Telegram';
            $ok = false;
            continue;
        }

        $j = json_decode($res, true);

        if (empty($j['ok'])) {
            $GLOBALS['tg_error'] = $j['description'] ?? 'Telegram refused the message';
            $ok = false;
        }
    }

    return $ok;
}

// Estimated days until empty (if needed by later versions of the dashboard).
function etaDays(PDO $db, int $containerId, float $weight): ?float {
    $st = $db->prepare('SELECT weight, ts FROM stock_history WHERE container_id = ? AND ts > ? ORDER BY ts');
    $st->execute([$containerId, time() - 7 * 86400]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    if (count($rows) < 2) return null;
    $used = 0.0;
    for ($i = 1; $i < count($rows); $i++) {
        $drop = $rows[$i - 1]['weight'] - $rows[$i]['weight'];
        if ($drop > 0.02) $used += $drop;
    }
    $span = $rows[count($rows) - 1]['ts'] - $rows[0]['ts'];
    if ($span < 3600 || $used <= 0) return null;
    return $weight / ($used / $span * 86400);
}

// Predict time until minimum, preserving the previous algorithm.
// Estimate when the stock may reach its minimum level using recent history.
function restockPrediction(PDO $db, int $containerId, float $weight, float $minimum, int $lastTs): array {
    $unavailable = ['status' => 'unavailable', 'days' => null, 'message' => 'Prediction unavailable: insufficient or outdated sensor data'];
    if ($lastTs <= 0 || time() - $lastTs > 30 || $weight < 0) return $unavailable;
    if ($weight <= $minimum) return ['status' => 'low', 'days' => 0, 'message' => 'Low stock: restock now'];
    $st = $db->prepare('SELECT weight, ts FROM stock_history WHERE container_id = ? AND ts >= ? AND ts <= ? ORDER BY ts ASC');
    $st->execute([$containerId, time() - 7 * 86400, time()]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    if (count($rows) < 3) return $unavailable;
    $span = (int)$rows[count($rows)-1]['ts'] - (int)$rows[0]['ts'];
    if ($span < 86400) return $unavailable;
    $used = 0.0;
    for ($i = 1; $i < count($rows); $i++) {
        $a = (float)$rows[$i-1]['weight'];
        $b = (float)$rows[$i]['weight'];
        $elapsed = (int)$rows[$i]['ts'] - (int)$rows[$i-1]['ts'];
        if ($elapsed <= 0 || $a <= 0 || $b <= 0) continue;
        $drop = $a - $b;
        if ($drop > 0.02 && $drop <= 0.5 && $drop / $elapsed <= 0.002) $used += $drop;
    }
    if ($used <= 0) return ['status'=>'stable','days'=>null,'message'=>'No reliable consumption trend yet'];
    $daily = $used / ($span / 86400.0);
    $days = ($weight - $minimum) / $daily;
    if (!is_finite($days) || $days < 0) return $unavailable;
    $status = $days <= 2 ? 'soon' : 'normal';
    return [
        'status' => $status,
        'days' => round($days, 2),
        'message' => $status === 'soon'
            ? 'Restock soon: estimated to reach minimum within 2 days'
            : 'Stock is sufficient based on recent usage',
    ];
}
