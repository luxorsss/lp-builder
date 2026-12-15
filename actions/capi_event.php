<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=UTF-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid JSON']);
    exit;
}

$event = trim((string)($data['event'] ?? ''));
$page_title = trim((string)($data['page_title'] ?? ''));
$page_slug = trim((string)($data['page_slug'] ?? ''));
$user_data = is_array($data['user_data'] ?? null) ? $data['user_data'] : [];
$fbp = trim((string)($data['fbp'] ?? ''));
$fbc = trim((string)($data['fbc'] ?? ''));
$user_agent = trim((string)($data['user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? '')));
$ip = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? ($_SERVER['REMOTE_ADDR'] ?? ''))[0]);

if ($event === '' || $page_slug === '') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Missing event or page_slug']);
    exit;
}

$page = getLandingPageBySlug($pdo, $page_slug, true);
$pix = $page ? resolveTrackingConfig($page) : ['capi_endpoint' => '', 'capi_access_token' => ''];

try {
    $stmt = $pdo->prepare("
        INSERT INTO capi_events (event_name, page_title, page_slug, user_name, user_email, user_message)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $event,
        $page_title ?: ($page['title'] ?? ''),
        $page_slug,
        trim((string)($user_data['name'] ?? '')),
        trim((string)($user_data['email'] ?? '')),
        trim((string)($user_data['message'] ?? '')),
    ]);
} catch (Exception $e) {
    error_log('Failed to log CAPI event to DB: ' . $e->getMessage());
}

if ($pix['capi_endpoint'] !== '' && $pix['capi_access_token'] !== '') {
    $email = strtolower(trim((string)($user_data['email'] ?? '')));
    $hashed_email = $email !== '' ? hash('sha256', $email) : '';
    $host = $_SERVER['HTTP_HOST'] ?? 'lp.edumuslim.my.id';

    $capi_user_data = array_filter([
        'em' => $hashed_email !== '' ? [$hashed_email] : null,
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
            'user_data' => $capi_user_data,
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

    $response_body = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($http_code >= 200 && $http_code < 300) {
        echo json_encode(['status' => 'success', 'message' => 'Event sent to Meta CAPI']);
        exit;
    }

    error_log("CAPI Send Failed [$page_slug]: HTTP $http_code, Response: $response_body");
    echo json_encode(['status' => 'error', 'message' => 'Failed to send to CAPI (logged locally)']);
    exit;
}

echo json_encode(['status' => 'success', 'message' => 'Event logged (no CAPI config)']);
