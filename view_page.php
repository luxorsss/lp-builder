<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/render_lp.php';

$slug = trim((string)($_GET['slug'] ?? ''));
if ($slug === '') {
    http_response_code(404);
    exit('Landing page tidak ditemukan');
}

$page = getLandingPageBySlug($pdo, $slug, false);
if (!$page) {
    http_response_code(404);
    exit('Landing page tidak ditemukan');
}

$elements = [];
if (empty($page['is_pure_html'])) {
    $stmt = $pdo->prepare("SELECT type, content, styles FROM page_elements WHERE page_id = ? ORDER BY order_position ASC");
    $stmt->execute([$page['id']]);
    $elements = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$pix = resolveTrackingConfig($page);

header('Content-Type: text/html; charset=UTF-8');
echo renderLandingPageHTML($page, $elements, $pix, [
    'mode' => 'live',
    'action_prefix' => 'actions/',
]);
