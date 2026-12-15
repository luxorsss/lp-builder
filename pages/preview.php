<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/render_lp.php';

requireLogin();
$user = getCurrentUser($pdo);

$page_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($page_id <= 0) {
    header('Location: ../index.php');
    exit;
}

$page = getUserLandingPage($pdo, $page_id, (int)$user['id']);
if (!$page) {
    http_response_code(404);
    exit('Landing page tidak ditemukan atau bukan milik Anda.');
}

$elements = [];
if (empty($page['is_pure_html'])) {
    $stmt = $pdo->prepare("SELECT type, content, styles FROM page_elements WHERE page_id = ? ORDER BY order_position ASC");
    $stmt->execute([$page_id]);
    $elements = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$pix = resolveTrackingConfig($page);

header('Content-Type: text/html; charset=UTF-8');
echo renderLandingPageHTML($page, $elements, $pix, [
    'mode' => 'preview',
    'action_prefix' => '../actions/',
    'edit_url' => 'builder.php?id=' . $page_id,
]);
