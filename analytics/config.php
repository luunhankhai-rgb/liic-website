<?php
define('ADMIN_PASSWORD', 'LiicAdmin2024!');
define('DB_PATH', __DIR__ . '/data/analytics.sqlite');
define('EXCLUDED_IPS_FILE', __DIR__ . '/data/excluded_ips.json');

function getExcludedIPs() {
    if (!file_exists(EXCLUDED_IPS_FILE)) return [];
    $data = json_decode(file_get_contents(EXCLUDED_IPS_FILE), true);
    return is_array($data) ? $data : [];
}

function saveExcludedIPs($ips) {
    $dir = dirname(EXCLUDED_IPS_FILE);
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    file_put_contents(EXCLUDED_IPS_FILE, json_encode(array_values(array_unique($ips))));
}

function isExcludedIP($ip) {
    return in_array($ip, getExcludedIPs());
}

function getClientIP() {
    $headers = ['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'];
    foreach ($headers as $h) {
        if (!empty($_SERVER[$h])) {
            $ip = explode(',', $_SERVER[$h])[0];
            return trim($ip);
        }
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function getDB() {
    $dir = dirname(DB_PATH);
    if (!is_dir($dir)) mkdir($dir, 0755, true);

    $isNew = !file_exists(DB_PATH);
    $db = new SQLite3(DB_PATH);
    $db->busyTimeout(5000);
    $db->exec('PRAGMA journal_mode=WAL');

    if ($isNew) {
        $db->exec('
            CREATE TABLE IF NOT EXISTS visits (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                session_id TEXT,
                ip TEXT,
                ip_hash TEXT,
                country TEXT DEFAULT "",
                city TEXT DEFAULT "",
                timezone TEXT DEFAULT "",
                referrer TEXT DEFAULT "",
                user_agent TEXT DEFAULT "",
                page_url TEXT DEFAULT "",
                screen_w INTEGER DEFAULT 0,
                screen_h INTEGER DEFAULT 0,
                language TEXT DEFAULT "",
                visit_time DATETIME DEFAULT CURRENT_TIMESTAMP,
                time_on_page INTEGER DEFAULT 0,
                max_scroll INTEGER DEFAULT 0,
                viewed_full INTEGER DEFAULT 0,
                updated INTEGER DEFAULT 0
            );
            CREATE INDEX IF NOT EXISTS idx_visit_time ON visits(visit_time);
            CREATE INDEX IF NOT EXISTS idx_session ON visits(session_id);
            CREATE INDEX IF NOT EXISTS idx_ip_hash ON visits(ip_hash);
        ');
    }
    return $db;
}

function tzToCountry($tz) {
    $map = [
        'Asia/Ho_Chi_Minh' => 'Vietnam', 'Asia/Saigon' => 'Vietnam',
        'Asia/Tokyo' => 'Japan', 'Asia/Osaka' => 'Japan',
        'Asia/Seoul' => 'South Korea', 'Asia/Shanghai' => 'China',
        'Asia/Hong_Kong' => 'Hong Kong', 'Asia/Taipei' => 'Taiwan',
        'Asia/Singapore' => 'Singapore', 'Asia/Bangkok' => 'Thailand',
        'Asia/Jakarta' => 'Indonesia', 'Asia/Manila' => 'Philippines',
        'Asia/Kuala_Lumpur' => 'Malaysia', 'Asia/Kolkata' => 'India',
        'Asia/Calcutta' => 'India', 'Asia/Dubai' => 'UAE',
        'Europe/London' => 'UK', 'Europe/Paris' => 'France',
        'Europe/Berlin' => 'Germany', 'Europe/Rome' => 'Italy',
        'Europe/Madrid' => 'Spain', 'Europe/Amsterdam' => 'Netherlands',
        'Europe/Moscow' => 'Russia', 'Europe/Istanbul' => 'Turkey',
        'America/New_York' => 'USA', 'America/Chicago' => 'USA',
        'America/Denver' => 'USA', 'America/Los_Angeles' => 'USA',
        'America/Toronto' => 'Canada', 'America/Vancouver' => 'Canada',
        'America/Sao_Paulo' => 'Brazil', 'America/Mexico_City' => 'Mexico',
        'Australia/Sydney' => 'Australia', 'Australia/Melbourne' => 'Australia',
        'Pacific/Auckland' => 'New Zealand',
    ];
    return $map[$tz] ?? (explode('/', $tz)[0] ?? 'Unknown');
}

function corsHeaders() {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $allowed = ['https://liic.vn', 'https://www.liic.vn', 'http://localhost:8765'];
    if (in_array($origin, $allowed)) {
        header("Access-Control-Allow-Origin: $origin");
    }
    header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit; }
}
