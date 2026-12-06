<?php
require_once __DIR__ . '/config.php';
corsHeaders();
header('Content-Type: application/json');

$auth = $_GET['key'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? '';
$auth = str_replace('Bearer ', '', $auth);
$action = $_GET['action'] ?? 'overview';

if ($action === 'my-ip') {
    echo json_encode(['ip' => getClientIP()]);
    exit;
}

if ($auth !== ADMIN_PASSWORD) {
    http_response_code(401);
    exit(json_encode(['error' => 'Unauthorized']));
}

if ($action === 'exclude-ip') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit(json_encode(['error' => 'POST required']));
    }
    $body = json_decode(file_get_contents('php://input'), true);
    $ip = $body['ip'] ?? '';
    $remove = $body['remove'] ?? false;
    $ips = getExcludedIPs();
    if ($remove) {
        $ips = array_filter($ips, fn($i) => $i !== $ip);
    } else {
        $ips[] = $ip;
    }
    saveExcludedIPs($ips);
    echo json_encode(['ok' => true, 'excluded_ips' => array_values(array_unique($ips))]);
    exit;
}

if ($action === 'excluded-ips') {
    echo json_encode(['excluded_ips' => getExcludedIPs()]);
    exit;
}

$db = getDB();
$range = $_GET['range'] ?? '30d';
$rangeSQL = match($range) {
    'today' => "visit_time >= datetime('now', 'start of day')",
    '7d'    => "visit_time >= datetime('now', '-7 days')",
    '30d'   => "visit_time >= datetime('now', '-30 days')",
    '90d'   => "visit_time >= datetime('now', '-90 days')",
    'all'   => '1=1',
    default => "visit_time >= datetime('now', '-30 days')",
};

if ($action === 'overview') {
    $totals = $db->querySingle("SELECT
        COUNT(*) as total_visits,
        COUNT(DISTINCT ip_hash) as unique_visitors,
        ROUND(AVG(CASE WHEN time_on_page > 0 THEN time_on_page END), 1) as avg_time,
        SUM(viewed_full) as full_views,
        ROUND(SUM(viewed_full) * 100.0 / NULLIF(COUNT(*), 0), 1) as full_view_pct,
        ROUND(AVG(max_scroll), 1) as avg_scroll
    FROM visits WHERE $rangeSQL", true);

    $todayVisits = $db->querySingle("SELECT COUNT(*) FROM visits WHERE visit_time >= datetime('now', 'start of day')");
    $todayUnique = $db->querySingle("SELECT COUNT(DISTINCT ip_hash) FROM visits WHERE visit_time >= datetime('now', 'start of day')");

    echo json_encode([
        'overview' => $totals,
        'today' => ['visits' => $todayVisits, 'unique' => $todayUnique],
        'range' => $range,
    ]);

} elseif ($action === 'chart') {
    $rows = [];
    $groupBy = ($range === 'today') ? "strftime('%H:00', visit_time)" : "date(visit_time)";
    $result = $db->query("SELECT $groupBy as label, COUNT(*) as visits, COUNT(DISTINCT ip_hash) as unique_v
        FROM visits WHERE $rangeSQL GROUP BY label ORDER BY label");
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $rows[] = $row;
    }
    echo json_encode(['chart' => $rows]);

} elseif ($action === 'countries') {
    $rows = [];
    $result = $db->query("SELECT country, COUNT(*) as visits, COUNT(DISTINCT ip_hash) as unique_v
        FROM visits WHERE $rangeSQL AND country != '' GROUP BY country ORDER BY visits DESC LIMIT 20");
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $rows[] = $row;
    }
    echo json_encode(['countries' => $rows]);

} elseif ($action === 'recent') {
    $rows = [];
    $result = $db->query("SELECT id, country, timezone, referrer, page_url, language,
        screen_w, screen_h, visit_time, time_on_page, max_scroll, viewed_full
        FROM visits WHERE $rangeSQL ORDER BY id DESC LIMIT 50");
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $rows[] = $row;
    }
    echo json_encode(['recent' => $rows]);

} elseif ($action === 'hourly') {
    $rows = [];
    $result = $db->query("SELECT CAST(strftime('%H', visit_time) AS INTEGER) as hour, COUNT(*) as visits
        FROM visits WHERE $rangeSQL GROUP BY hour ORDER BY hour");
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $rows[] = $row;
    }
    echo json_encode(['hourly' => $rows]);

} elseif ($action === 'referrers') {
    $rows = [];
    $result = $db->query("SELECT
        CASE WHEN referrer = '' THEN 'Direct' ELSE referrer END as source,
        COUNT(*) as visits
        FROM visits WHERE $rangeSQL GROUP BY source ORDER BY visits DESC LIMIT 15");
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        $rows[] = $row;
    }
    echo json_encode(['referrers' => $rows]);

} else {
    echo json_encode(['error' => 'Unknown action']);
}

$db->close();
