<?php
require_once __DIR__ . '/config.php';
corsHeaders();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit(json_encode(['error' => 'Method not allowed']));
}

$ip = getClientIP();
if (isExcludedIP($ip)) {
    exit(json_encode(['ok' => true, 'excluded' => true]));
}

$raw = file_get_contents('php://input');
$data = json_decode($raw, true);
if (!$data || !isset($data['type'])) {
    http_response_code(400);
    exit(json_encode(['error' => 'Invalid data']));
}

$db = getDB();
$type = $data['type'];
$sid = $data['sid'] ?? '';

if ($type === 'pageview') {
    $tz = $data['tz'] ?? '';
    $country = tzToCountry($tz);
    $ipHash = hash('sha256', $ip . date('Y-m'));

    $stmt = $db->prepare('
        INSERT INTO visits (session_id, ip, ip_hash, country, timezone, referrer, user_agent, page_url, screen_w, screen_h, language, visit_time)
        VALUES (:sid, :ip, :iph, :country, :tz, :ref, :ua, :url, :sw, :sh, :lang, datetime("now"))
    ');
    $stmt->bindValue(':sid', $sid, SQLITE3_TEXT);
    $stmt->bindValue(':ip', $ip, SQLITE3_TEXT);
    $stmt->bindValue(':iph', $ipHash, SQLITE3_TEXT);
    $stmt->bindValue(':country', $country, SQLITE3_TEXT);
    $stmt->bindValue(':tz', $tz, SQLITE3_TEXT);
    $stmt->bindValue(':ref', $data['ref'] ?? '', SQLITE3_TEXT);
    $stmt->bindValue(':ua', $_SERVER['HTTP_USER_AGENT'] ?? '', SQLITE3_TEXT);
    $stmt->bindValue(':url', $data['url'] ?? '', SQLITE3_TEXT);
    $stmt->bindValue(':sw', intval($data['sw'] ?? 0), SQLITE3_INTEGER);
    $stmt->bindValue(':sh', intval($data['sh'] ?? 0), SQLITE3_INTEGER);
    $stmt->bindValue(':lang', $data['lang'] ?? '', SQLITE3_TEXT);
    $stmt->execute();

    echo json_encode(['ok' => true, 'id' => $db->lastInsertRowID()]);

} elseif ($type === 'leave') {
    $time = min(intval($data['time'] ?? 0), 3600);
    $scroll = min(intval($data['scroll'] ?? 0), 100);
    $full = ($data['full'] ?? 0) ? 1 : 0;

    $stmt = $db->prepare('
        UPDATE visits SET time_on_page = :time, max_scroll = :scroll, viewed_full = :full, updated = 1
        WHERE session_id = :sid AND updated = 0
        ORDER BY id DESC LIMIT 1
    ');
    $stmt->bindValue(':time', $time, SQLITE3_INTEGER);
    $stmt->bindValue(':scroll', $scroll, SQLITE3_INTEGER);
    $stmt->bindValue(':full', $full, SQLITE3_INTEGER);
    $stmt->bindValue(':sid', $sid, SQLITE3_TEXT);
    $stmt->execute();

    echo json_encode(['ok' => true]);

} else {
    http_response_code(400);
    echo json_encode(['error' => 'Unknown type']);
}

$db->close();
