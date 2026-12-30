<?php
session_start();
date_default_timezone_set('Asia/Kuala_Lumpur');
$cfg = require __DIR__ . '/config.php';
require __DIR__ . '/lib.php';

// Check that the user is signed in before accessing stock data.
if (empty($_SESSION['uid'])) {
    http_response_code(401);
    header('Content-Type: application/json');
    exit(json_encode(['error' => 'login required']));
}

// Connect to the database and load the configured stock items.
$db = appDb();
$items = getItems($db, $cfg);
$action = $_GET['action'] ?? 'current';
// Generate a downloadable CSV report of stock history.
if ($action === 'csv') {

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="stock_history.csv"');

    // Open the output stream for CSV generation.
    $fp = fopen('php://output', 'w');

    // Write the CSV column headings.
    fputcsv($fp, ['Item', 'Weight (kg)', 'Time']);
    // Retrieve stock history with the corresponding container names.
    $sql = 'SELECT sc.container_name, h.weight, h.ts
            FROM stock_history h
            JOIN stock_container sc
            ON sc.container_id = h.container_id
            ORDER BY h.ts, h.reading_id';
    foreach ($db->query($sql) as $r) {
        // Format the date and time of each stock reading.
        $name = (string)$r['container_name'];

        if (preg_match('/^[\s]*[=+\-@]/u', $name)) {
            $name = "'" . $name;
        }

        fputcsv($fp, [
            $name,
            $r['weight'],
            date('Y-m-d H:i:s', (int)$r['ts'])
        ]);
    }
    // Close the CSV output stream.
    fclose($fp);
    exit;
}

header('Content-Type: application/json');

// Save item labels and minimum weights in stock_container, without changing
// sensor_key (ESP32 field) or container_id (FK in other tables).
if ($action === 'save') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit(json_encode(['ok' => false, 'error' => 'POST required']));
    }
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        http_response_code(400);
        exit(json_encode(['ok' => false]));
    }
    $valid = array_column($cfg['items'], 'field');
    $st = $db->prepare('UPDATE stock_container SET container_name = ?, min_kg = ? WHERE sensor_key = ?');
    foreach ($input as $r) {
        if (!is_array($r) || !in_array($r['field'] ?? '', $valid, true)) continue;
        $label = trim((string)($r['label'] ?? ''));
        if ($label === '') continue;
        $minimum = max(0, (float)($r['min'] ?? 0));
        $st->execute([mb_substr($label, 0, 50), $minimum, $r['field']]);
    }
    exit(json_encode(['ok' => true]));
}

// Retrieve historical stock readings for the graphs.
if ($action === 'history') {

    $hours = (int)($_GET['hours'] ?? 24);

    // Allow 1-hour, 24-hour and 7-day graph periods.
    if (!in_array($hours, [1, 24, 168], true)) {
        $hours = 24;
    }
    $out = [];
    $st = $db->prepare(
        'SELECT ts, weight
         FROM stock_history
         WHERE container_id = ? AND ts > ?
         ORDER BY ts DESC
         LIMIT 15000'
    );
    foreach ($items as $it) {
        $st->execute([
            $it['container_id'],
            time() - $hours * 3600
        ]);

        // Convert timestamps and weights into graph data.
        $rows = array_map(
            fn($r) => [(int)$r['ts'] * 1000, (float)$r['weight']],
            $st->fetchAll(PDO::FETCH_ASSOC)
        );
        $out[] = array_reverse($rows);
    }
    // Send historical readings to the web application.
    exit(json_encode($out));
}

// Retrieve the latest stock readings for the dashboard.
$list = [];
$newest = 0;

$st = $db->prepare(
    'SELECT weight, ts FROM current_stock WHERE container_id = ?'
);
foreach ($items as $it) {
    $st->execute([$it['container_id']]);
    $row = $st->fetch(PDO::FETCH_ASSOC);

    // Get the current weight and latest reading time.
    $weight = $row ? (float)$row['weight'] : 0.0;
    $lastTs = $row ? (int)$row['ts'] : 0;

    $newest = max($newest, $lastTs);

    // Prepare stock information for the dashboard.
    $list[] = [
        'name' => $it['label'],
        'field' => $it['field'],
        'image' => $it['image'],
        'weight' => $weight,
        'min' => $it['min'],
        'max' => $it['max'],
        'low' => (bool)$row && $weight < $it['min'],
        'prediction' => restockPrediction(
            $db,
            $it['container_id'],
            $weight,
            (float)$it['min'],
            $lastTs
        ),
    ];
}
// Return stock information in JSON format.
echo json_encode([
    'online' => true,
    'stale' => time() - $newest > 30,
    'date' => date('d M Y', $newest),
    'time' => date('H:i:s', $newest),
    'items' => $list,
]);