<?php
const LP_RESERVED_SLUGS = [
    'pages', 'actions', 'includes', 'assets', 'cron',
    'index', 'index.php', 'pixels', 'pixels.php', 'view_page', 'view_page.php'
];

function sanitizeSlugString(string $raw): string {
    $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9-]+/', '-', $raw), '-'));
    return $slug !== '' ? $slug : 'halaman';
}

function generateUniqueSlug($pdo, string $rawTitleOrSlug, int $excludePageId = 0): string {
    $base = sanitizeSlugString($rawTitleOrSlug);
    $candidate = in_array($base, LP_RESERVED_SLUGS, true) ? ($base . '-1') : $base;
    $counter = in_array($base, LP_RESERVED_SLUGS, true) ? 2 : 1;

    $stmt = $pdo->prepare("SELECT id FROM landing_pages WHERE slug = ? AND id != ? LIMIT 1");
    while (true) {
        $stmt->execute([$candidate, $excludePageId]);
        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            return $candidate;
        }
        $candidate = $base . '-' . $counter;
        $counter++;
    }
}

function getUserLandingPage($pdo, int $page_id, int $user_id): ?array {
    $stmt = $pdo->prepare("
        SELECT
            lp.*,
            pp.pixel_id AS actual_pixel_id,
            pp.capi_endpoint AS actual_capi_endpoint,
            pp.capi_token AS actual_capi_token,
            pp.clarity_project_id AS actual_clarity_id
        FROM landing_pages lp
        LEFT JOIN pixel_profiles pp ON lp.pixel_profile_id = pp.id
        WHERE lp.id = ? AND lp.user_id = ?
        LIMIT 1
    ");
    $stmt->execute([$page_id, $user_id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function getLandingPageBySlug($pdo, string $slug, bool $publishedOnly = false): ?array {
    $sql = "
        SELECT
            lp.*,
            pp.pixel_id AS actual_pixel_id,
            pp.capi_endpoint AS actual_capi_endpoint,
            pp.capi_token AS actual_capi_token,
            pp.clarity_project_id AS actual_clarity_id
        FROM landing_pages lp
        LEFT JOIN pixel_profiles pp ON lp.pixel_profile_id = pp.id
        WHERE lp.slug = ?
    ";
    if ($publishedOnly) {
        $sql .= " AND lp.status = 'published'";
    }
    $sql .= " LIMIT 1";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$slug]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function resolveTrackingConfig(array $page): array {
    $pix = [
        'pixel_id' => trim((string)($page['actual_pixel_id'] ?? '') ?: (string)($page['meta_pixel_id'] ?? '')),
        'capi_endpoint' => trim((string)($page['actual_capi_endpoint'] ?? '') ?: (string)($page['capi_endpoint'] ?? '')),
        'capi_access_token' => trim((string)($page['actual_capi_token'] ?? '') ?: (string)($page['capi_access_token'] ?? '')),
        'clarity_id' => trim((string)($page['actual_clarity_id'] ?? '')),
        'meta_event_name' => trim((string)($page['meta_event_name'] ?? '')) ?: 'ViewContent',
    ];

    $legacyJson = json_decode((string)($page['meta_pixel_id'] ?? ''), true);
    if (is_array($legacyJson) && !empty($legacyJson['pixel_id'])) {
        if (empty($page['actual_pixel_id'])) {
            $pix['pixel_id'] = trim((string)$legacyJson['pixel_id']);
        }
        if ($pix['capi_endpoint'] === '' && !empty($legacyJson['capi_endpoint'])) {
            $pix['capi_endpoint'] = trim((string)$legacyJson['capi_endpoint']);
        }
        if ($pix['capi_access_token'] === '' && !empty($legacyJson['capi_access_token'])) {
            $pix['capi_access_token'] = trim((string)$legacyJson['capi_access_token']);
        }
    }

    if ($pix['capi_endpoint'] === '' && $pix['pixel_id'] !== '') {
        $pix['capi_endpoint'] = "https://graph.facebook.com/v22.0/{$pix['pixel_id']}/events";
    }

    return $pix;
}

function updateScheduledStatus($pdo, int $user_id): void {
    $current_time = date('Y-m-d H:i:s');
    $stmt = $pdo->prepare("
        UPDATE landing_pages
        SET status = next_scheduled_status,
            next_scheduled_status = NULL,
            next_schedule_time = NULL
        WHERE user_id = ?
          AND next_schedule_time IS NOT NULL
          AND next_schedule_time <= ?
          AND next_scheduled_status IN ('published', 'draft')
    ");
    $stmt->execute([$user_id, $current_time]);
}

function duplicateLandingPage($pdo, int $page_id, int $user_id): ?int {
    $page = getUserLandingPage($pdo, $page_id, $user_id);
    if (!$page) {
        return null;
    }

    $new_slug = generateUniqueSlug($pdo, $page['slug'] . '-copy');
    $new_title = trim((string)$page['title']) . ' (Salinan)';

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("
            INSERT INTO landing_pages (
                user_id, project_id, pixel_profile_id, title, slug,
                meta_pixel_id, meta_event_name, capi_endpoint, capi_access_token,
                status, is_pure_html, pure_html_content
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'draft', ?, ?)
        ");
        $stmt->execute([
            $user_id,
            !empty($page['project_id']) ? (int)$page['project_id'] : null,
            !empty($page['pixel_profile_id']) ? (int)$page['pixel_profile_id'] : null,
            $new_title,
            $new_slug,
            $page['meta_pixel_id'] ?? null,
            $page['meta_event_name'] ?? 'ViewContent',
            $page['capi_endpoint'] ?? null,
            $page['capi_access_token'] ?? null,
            !empty($page['is_pure_html']) ? 1 : 0,
            $page['pure_html_content'] ?? ''
        ]);
        $new_page_id = (int)$pdo->lastInsertId();

        $elStmt = $pdo->prepare("SELECT type, content, order_position, styles FROM page_elements WHERE page_id = ? ORDER BY order_position ASC");
        $elStmt->execute([$page_id]);
        $elements = $elStmt->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($elements)) {
            $insStmt = $pdo->prepare("
                INSERT INTO page_elements (page_id, type, content, order_position, styles)
                VALUES (?, ?, ?, ?, ?)
            ");
            foreach ($elements as $el) {
                $insStmt->execute([
                    $new_page_id,
                    $el['type'],
                    $el['content'],
                    (int)$el['order_position'],
                    $el['styles']
                ]);
            }
        }

        $pdo->commit();
        return $new_page_id;
    } catch (Exception $e) {
        $pdo->rollBack();
        throw $e;
    }
}
