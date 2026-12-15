<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';

requireLogin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../pixels.php');
    exit;
}

requireCsrf();
$user = getCurrentUser($pdo);

$id = (int)($_POST['pixel_id_internal'] ?? 0);
$name = trim((string)($_POST['name'] ?? ''));
$pixel_id = trim((string)($_POST['pixel_id'] ?? ''));
$capi_token = trim((string)($_POST['capi_token'] ?? ''));
$capi_endpoint = trim((string)($_POST['capi_endpoint'] ?? ''));
$clarity_project_id = trim((string)($_POST['clarity_project_id'] ?? ''));

if ($name === '' || $pixel_id === '') {
    header('Location: ../pixels.php?msg=invalid');
    exit;
}

if ($id > 0) {
    $stmt = $pdo->prepare("
        UPDATE pixel_profiles
        SET name = ?, pixel_id = ?, capi_token = ?, capi_endpoint = ?, clarity_project_id = ?
        WHERE id = ? AND user_id = ?
    ");
    $stmt->execute([$name, $pixel_id, $capi_token, $capi_endpoint, $clarity_project_id, $id, $user['id']]);
} else {
    $stmt = $pdo->prepare("
        INSERT INTO pixel_profiles (user_id, name, pixel_id, capi_token, capi_endpoint, clarity_project_id)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$user['id'], $name, $pixel_id, $capi_token, $capi_endpoint, $clarity_project_id]);
}

header('Location: ../pixels.php?msg=saved');
exit;
