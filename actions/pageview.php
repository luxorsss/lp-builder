<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    http_response_code(400);
    exit;
}

$page_slug = trim((string)($input['page_slug'] ?? ''));
$event = trim((string)($input['event'] ?? 'ViewContent')) ?: 'ViewContent';
$fbp = trim((string)($input['fbp'] ?? ''));
$fbc = trim((string)($input['fbc'] ?? ''));
$user_agent = trim((string)($input['user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? '')));
$ip_raw = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? ($_SERVER['REMOTE_ADDR'] ?? '');
$ip = trim(explode(',', $ip_raw)[0]);

if ($page_slug === '') {
    exit;
}

$page = getLandingPageBySlug($pdo, $page_slug, true);
if (!$page) {
    exit;
}

$pix = resolveTrackingConfig($page);
if ($pix['capi_endpoint'] === '' || $pix['capi_access_token'] === '') {
    exit;
}

$host = $_SERVER['HTTP_HOST'] ?? 'lp.edumuslim.my.id';
$user_data = array_filter([
    'client_ip_address' => $ip ?: null,
    'client_user_agent' => $user_agent ?: null,
    'fbp' => $fbp ?: null,
    'fbc' => $fbc ?: null,
]);

$payload = [
    'data' => [[
        'event_name' => $event,
        'event_time' => time(),
        'action_source' => 'website',
        'event_source_url' => "https://{$host}/" . rawurlencode($page_slug),
        'user_data' => $user_data,
    ]],
];

$ch = curl_init($pix['capi_endpoint']);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 6);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'Authorization: Bearer ' . $pix['capi_access_token'],
]);
curl_exec($ch);
curl_close($ch);
