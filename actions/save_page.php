<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json; charset=UTF-8');

requireLogin();
$user = getCurrentUser($pdo);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$rawBody = file_get_contents('php://input');
$input = json_decode($rawBody, true);
$isJson = is_array($input);

if ($isJson) {
    requireCsrf($input['csrf_token'] ?? null);
    $page_id = (int)($input['page_id'] ?? 0);
    $settings = is_array($input['settings'] ?? null) ? $input['settings'] : [];
    $elements = is_array($input['elements'] ?? null) ? $input['elements'] : [];
} else {
    requireCsrf();
    $page_id = (int)($_POST['page_id'] ?? ($_GET['id'] ?? 0));
    $settings = [
        'title' => $_POST['title'] ?? '',
        'slug' => $_POST['slug'] ?? '',
        'project_id' => $_POST['project_id'] ?? null,
        'pixel_profile_id' => $_POST['pixel_profile_id'] ?? null,
        'event_name' => $_POST['meta_event_name'] ?? 'ViewContent',
        'status' => $_POST['status'] ?? 'draft',
        'next_scheduled_status' => $_POST['next_scheduled_status'] ?? null,
        'next_schedule_time' => $_POST['next_schedule_time'] ?? null,
        'is_pure_html' => !empty($_POST['is_pure_html']) ? 1 : 0,
        'pure_html_content' => $_POST['pure_html_content'] ?? '',
    ];
    $elements = is_array($_POST['elements'] ?? null) ? array_values($_POST['elements']) : [];
}

$title = trim((string)($settings['title'] ?? ''));
if ($title === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Judul halaman wajib diisi.']);
    exit;
}

$rawSlug = trim((string)($settings['slug'] ?? ''));
$slug = generateUniqueSlug($pdo, $rawSlug !== '' ? $rawSlug : $title, $page_id);

$project_id = !empty($settings['project_id']) ? (int)$settings['project_id'] : null;
$pixel_profile_id = !empty($settings['pixel_profile_id']) ? (int)$settings['pixel_profile_id'] : null;
$allowed_events = ['ViewContent', 'Lead', 'Purchase', 'AddToCart', 'InitiateCheckout', 'CompleteRegistration', 'PageView'];
$event_name = in_array($settings['event_name'] ?? '', $allowed_events, true) ? $settings['event_name'] : 'ViewContent';
$status = ($settings['status'] ?? 'draft') === 'published' ? 'published' : 'draft';

$next_scheduled_status = in_array($settings['next_scheduled_status'] ?? '', ['published', 'draft'], true)
    ? $settings['next_scheduled_status']
    : null;
$rawScheduleTime = trim((string)($settings['next_schedule_time'] ?? ''));
$parsedTime = $rawScheduleTime !== '' ? strtotime($rawScheduleTime) : false;
$next_schedule_time = ($next_scheduled_status && $parsedTime) ? date('Y-m-d H:i:s', $parsedTime) : null;
if (!$next_schedule_time) {
    $next_scheduled_status = null;
}

$is_pure_html = !empty($settings['is_pure_html']) ? 1 : 0;
$pure_html_content = (string)($settings['pure_html_content'] ?? '');

$allowed_types = ['header', 'paragraph', 'divider', 'image', 'youtube', 'button', 'form', 'faq', 'html', 'video', 'audio', 'iframe'];

try {
    if ($page_id > 0) {
        $existing = getUserLandingPage($pdo, $page_id, (int)$user['id']);
        if (!$existing) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Halaman tidak ditemukan atau bukan milik Anda.']);
            exit;
        }
    }

    $pdo->beginTransaction();

    if ($page_id > 0) {
        $stmtPage = $pdo->prepare("
            UPDATE landing_pages
            SET project_id = ?,
                pixel_profile_id = ?,
                title = ?,
                slug = ?,
                meta_event_name = ?,
                status = ?,
                next_schedule_time = ?,
                next_scheduled_status = ?,
                is_pure_html = ?,
                pure_html_content = ?
            WHERE id = ? AND user_id = ?
        ");
        $stmtPage->execute([
            $project_id,
            $pixel_profile_id,
            $title,
            $slug,
            $event_name,
            $status,
            $next_schedule_time,
            $next_scheduled_status,
            $is_pure_html,
            $pure_html_content,
            $page_id,
            $user['id'],
        ]);
    } else {
        $stmtPage = $pdo->prepare("
            INSERT INTO landing_pages (
                user_id, project_id, pixel_profile_id, title, slug,
                meta_event_name, status, next_schedule_time, next_scheduled_status,
                is_pure_html, pure_html_content
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmtPage->execute([
            $user['id'],
            $project_id,
            $pixel_profile_id,
            $title,
            $slug,
            $event_name,
            $status,
            $next_schedule_time,
            $next_scheduled_status,
            $is_pure_html,
            $pure_html_content,
        ]);
        $page_id = (int)$pdo->lastInsertId();
    }

    $deleteStmt = $pdo->prepare("DELETE FROM page_elements WHERE page_id = ?");
    $deleteStmt->execute([$page_id]);

    if ($is_pure_html === 0 && !empty($elements)) {
        $insertStmt = $pdo->prepare("
            INSERT INTO page_elements (page_id, type, content, order_position, styles)
            VALUES (?, ?, ?, ?, ?)
        ");
        $pos = 0;
        foreach ($elements as $el) {
            if (!is_array($el)) {
                continue;
            }
            $type = (string)($el['type'] ?? '');
            if (!in_array($type, $allowed_types, true)) {
                continue;
            }
            $content = (string)($el['content'] ?? '');
            $styles = is_array($el['styles'] ?? null) ? $el['styles'] : [];
            $insertStmt->execute([
                $page_id,
                $type,
                $content,
                $pos++,
                json_encode($styles, JSON_UNESCAPED_UNICODE),
            ]);
        }
    }

    $pdo->commit();
    echo json_encode([
        'success' => true,
        'page_id' => $page_id,
        'slug' => $slug,
        'status' => $status,
    ]);
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[SAVE_PAGE ERROR] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Gagal menyimpan halaman: ' . $e->getMessage()]);
}
