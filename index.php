<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

requireLogin();
$user = getCurrentUser($pdo);
$userId = (int)$user['id'];

updateScheduledStatus($pdo, $userId);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf();

    if (isset($_POST['delete_id'])) {
        $deleteId = (int)$_POST['delete_id'];
        $stmt = $pdo->prepare("DELETE FROM landing_pages WHERE id = ? AND user_id = ?");
        $stmt->execute([$deleteId, $userId]);
        if ($stmt->rowCount() > 0) {
            $pdo->prepare("DELETE FROM page_elements WHERE page_id = ?")->execute([$deleteId]);
        }
        header('Location: index.php?msg=deleted');
        exit;
    }

    if (isset($_POST['toggle_status'])) {
        $pageId = (int)($_POST['page_id'] ?? 0);
        $newStatus = ($_POST['new_status'] ?? '') === 'published' ? 'published' : 'draft';
        $stmt = $pdo->prepare("
            UPDATE landing_pages
            SET status = ?, next_scheduled_status = NULL, next_schedule_time = NULL
            WHERE id = ? AND user_id = ?
        ");
        $stmt->execute([$newStatus, $pageId, $userId]);
        header('Location: index.php?msg=status_updated');
        exit;
    }

    if (isset($_POST['duplicate_id'])) {
        $sourceId = (int)$_POST['duplicate_id'];
        $newId = duplicateLandingPage($pdo, $sourceId, $userId);
        header('Location: index.php?msg=' . ($newId ? 'duplicated' : 'error'));
        exit;
    }

    if (isset($_POST['add_folder'])) {
        $folderName = trim((string)($_POST['folder_name'] ?? ''));
        if ($folderName !== '') {
            $stmt = $pdo->prepare("INSERT INTO projects (user_id, name) VALUES (?, ?)");
            $stmt->execute([$userId, $folderName]);
            header('Location: index.php?msg=folder_added');
            exit;
        }
    }

    if (isset($_POST['delete_folder_id'])) {
        $folderId = (int)$_POST['delete_folder_id'];
        $pdo->prepare("DELETE FROM projects WHERE id = ? AND user_id = ?")->execute([$folderId, $userId]);
        $pdo->prepare("UPDATE landing_pages SET project_id = NULL WHERE project_id = ? AND user_id = ?")->execute([$folderId, $userId]);
        header('Location: index.php?msg=folder_deleted');
        exit;
    }
}

$stmtFolders = $pdo->prepare("
    SELECT p.id, p.name, COUNT(lp.id) AS page_count
    FROM projects p
    LEFT JOIN landing_pages lp ON lp.project_id = p.id AND lp.user_id = p.user_id
    WHERE p.user_id = ?
    GROUP BY p.id, p.name
    ORDER BY p.name ASC
");
$stmtFolders->execute([$userId]);
$folders = $stmtFolders->fetchAll(PDO::FETCH_ASSOC);

$stmtCounts = $pdo->prepare("
    SELECT
        COUNT(*) AS all_count,
        COALESCE(SUM(CASE WHEN project_id IS NULL OR project_id = 0 THEN 1 ELSE 0 END), 0) AS unassigned_count
    FROM landing_pages
    WHERE user_id = ?
");
$stmtCounts->execute([$userId]);
$globalCounts = $stmtCounts->fetch(PDO::FETCH_ASSOC) ?: ['all_count' => 0, 'unassigned_count' => 0];
$allPagesCount = (int)$globalCounts['all_count'];
$unassignedCount = (int)$globalCounts['unassigned_count'];

$rawFolderParam = trim((string)($_GET['folder'] ?? ''));
$isUnassignedFilter = ($rawFolderParam === 'unassigned');
$activeFolder = (!$isUnassignedFilter && ctype_digit($rawFolderParam)) ? (int)$rawFolderParam : 0;
$searchQuery = trim((string)($_GET['q'] ?? ''));

$activeFolderLabel = 'Semua Halaman';
$activeFolderCount = $allPagesCount;
$activeFolderIcon = 'layers';

if ($isUnassignedFilter) {
    $activeFolderLabel = 'Tanpa Folder';
    $activeFolderCount = $unassignedCount;
    $activeFolderIcon = 'folder_off';
} elseif ($activeFolder > 0) {
    foreach ($folders as $fRow) {
        if ((int)$fRow['id'] === $activeFolder) {
            $activeFolderLabel = (string)$fRow['name'];
            $activeFolderCount = (int)$fRow['page_count'];
            $activeFolderIcon = 'folder';
            break;
        }
    }
}

$query = "
    SELECT lp.*, p.name AS project_name, pp.clarity_project_id
    FROM landing_pages lp
    LEFT JOIN projects p ON lp.project_id = p.id
    LEFT JOIN pixel_profiles pp ON lp.pixel_profile_id = pp.id
    WHERE lp.user_id = ?
";
$params = [$userId];
if ($isUnassignedFilter) {
    $query .= " AND (lp.project_id IS NULL OR lp.project_id = 0)";
} elseif ($activeFolder > 0) {
    $query .= " AND lp.project_id = ?";
    $params[] = $activeFolder;
}
$query .= " ORDER BY lp.created_at DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$pages = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalPages = count($pages);
$publishedPages = count(array_filter($pages, fn($p) => ($p['status'] ?? '') === 'published'));
$draftPages = $totalPages - $publishedPages;
$currentFilterQs = $isUnassignedFilter ? '?folder=unassigned' : ($activeFolder > 0 ? '?folder=' . $activeFolder : '');

$msgMap = [
    'deleted' => ['type' => 'success', 'text' => 'Halaman berhasil dihapus.'],
    'status_updated' => ['type' => 'success', 'text' => 'Status publikasi halaman diperbarui.'],
    'duplicated' => ['type' => 'success', 'text' => 'Salinan halaman berhasil dibuat sebagai Draft.'],
    'folder_added' => ['type' => 'success', 'text' => 'Folder baru berhasil ditambahkan.'],
    'folder_deleted' => ['type' => 'success', 'text' => 'Folder dihapus. Halaman di dalamnya tetap tersimpan.'],
    'error' => ['type' => 'error', 'text' => 'Aksi gagal diproses. Silakan coba lagi.'],
];
$flash = $msgMap[$_GET['msg'] ?? ''] ?? null;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - LP Builder Pro</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Material+Symbols+Outlined:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/admin.css">
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <a href="index.php" class="brand">
                <span class="brand-mark">LP</span>
                <span>LP Builder Pro</span>
            </a>

            <div class="topbar-actions">
                <a href="pixels.php" class="btn btn-ghost" title="Kelola Meta Pixel, CAPI & Clarity">
                    <span class="material-symbols-outlined" aria-hidden="true">analytics</span>
                    <span class="hide-mobile">Pixel & Tracking</span>
                </a>
                <div class="divider-v" aria-hidden="true"></div>
                <span style="font-size:13px;font-weight:600;color:var(--ink-secondary);padding:0 4px;" class="hide-mobile">
                    <?= htmlspecialchars((string)$user['username'], ENT_QUOTES, 'UTF-8') ?>
                </span>
                <form action="actions/logout.php" method="POST" style="margin:0;">
                    <?= csrfField() ?>
                    <button type="submit" class="btn btn-danger-soft btn-icon" title="Keluar" aria-label="Keluar dari akun">
                        <span class="material-symbols-outlined" aria-hidden="true">logout</span>
                    </button>
                </form>
            </div>
        </div>
    </header>

    <main class="container">
        <?php if ($flash): ?>
            <div class="banner banner-<?= $flash['type'] ?>" role="status">
                <div class="banner-content">
                    <span class="material-symbols-outlined" aria-hidden="true"><?= $flash['type'] === 'error' ? 'error' : 'check_circle' ?></span>
                    <span><?= htmlspecialchars($flash['text'], ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <a href="index.php<?= $currentFilterQs ?>" class="btn btn-ghost btn-icon" aria-label="Tutup pesan">
                    <span class="material-symbols-outlined" aria-hidden="true">close</span>
                </a>
            </div>
        <?php endif; ?>

        <div class="page-head">
            <div>
                <h1 class="page-title">Landing Pages</h1>
                <div class="summary-strip" style="margin-top:6px;">
                    <span>Menampilkan: <strong id="visibleCountNum" style="color:var(--ink);"><?= $totalPages ?></strong></span>
                    <span aria-hidden="true">·</span>
                    <span>Aktif: <strong style="color:var(--success-ink);"><?= $publishedPages ?></strong></span>
                    <span aria-hidden="true">·</span>
                    <span>Draft: <strong style="color:var(--ink-secondary);"><?= $draftPages ?></strong></span>
                </div>
            </div>

            <a href="pages/builder.php" class="btn btn-primary">
                <span class="material-symbols-outlined" aria-hidden="true">add</span>
                <span>Buat Halaman</span>
            </a>
        </div>

        <div class="filter-bar">
            <div class="filter-group">
                <!-- Searchable Folder Combobox Popover (scales to 50-200+ folders) -->
                <div class="folder-picker" id="folderPickerWrap">
                    <button
                        type="button"
                        id="folderPickerBtn"
                        class="btn btn-secondary folder-trigger"
                        aria-haspopup="listbox"
                        aria-expanded="false"
                        aria-controls="folderPopover"
                        onclick="toggleFolderPopover()"
                    >
                        <span class="folder-trigger-label">
                            <span class="material-symbols-outlined" style="color:var(--accent);" aria-hidden="true"><?= $activeFolderIcon ?></span>
                            <span class="folder-trigger-name"><?= htmlspecialchars($activeFolderLabel, ENT_QUOTES, 'UTF-8') ?></span>
                        </span>
                        <span style="display:inline-flex;align-items:center;gap:4px;">
                            <span class="folder-count-pill"><?= $activeFolderCount ?></span>
                            <span class="material-symbols-outlined" aria-hidden="true">expand_more</span>
                        </span>
                    </button>

                    <div id="folderPopover" class="folder-popover" role="region" aria-label="Pilih atau cari folder">
                        <div class="folder-popover-search">
                            <input
                                type="search"
                                id="folderSearchInput"
                                class="input"
                                style="min-height:38px;padding:6px 10px;font-size:13px;"
                                placeholder="Cari dari <?= count($folders) ?> folder..."
                                autocomplete="off"
                                aria-label="Ketik nama folder"
                            >
                        </div>
                        <div class="folder-popover-list" id="folderOptionList" role="listbox">
                            <a
                                href="index.php"
                                role="option"
                                aria-selected="<?= (!$isUnassignedFilter && $activeFolder === 0) ? 'true' : 'false' ?>"
                                data-folder-name="semua halaman"
                                class="folder-option <?= (!$isUnassignedFilter && $activeFolder === 0) ? 'is-selected' : '' ?>"
                            >
                                <span class="folder-option-main">
                                    <span class="material-symbols-outlined" aria-hidden="true">layers</span>
                                    <span class="folder-option-name">Semua Halaman</span>
                                </span>
                                <span class="folder-count-pill"><?= $allPagesCount ?></span>
                            </a>

                            <a
                                href="index.php?folder=unassigned"
                                role="option"
                                aria-selected="<?= $isUnassignedFilter ? 'true' : 'false' ?>"
                                data-folder-name="tanpa folder belum dikelompokkan"
                                class="folder-option <?= $isUnassignedFilter ? 'is-selected' : '' ?>"
                            >
                                <span class="folder-option-main">
                                    <span class="material-symbols-outlined" aria-hidden="true">folder_off</span>
                                    <span class="folder-option-name">Tanpa Folder</span>
                                </span>
                                <span class="folder-count-pill"><?= $unassignedCount ?></span>
                            </a>

                            <?php if (!empty($folders)): ?>
                                <div class="menu-sep" id="folderListDivider" role="separator"></div>
                                <?php foreach ($folders as $f):
                                    $fid = (int)$f['id'];
                                    $fname = (string)$f['name'];
                                    $fcount = (int)$f['page_count'];
                                    $isSel = ($activeFolder === $fid);
                                ?>
                                    <a
                                        href="index.php?folder=<?= $fid ?>"
                                        role="option"
                                        aria-selected="<?= $isSel ? 'true' : 'false' ?>"
                                        data-folder-name="<?= htmlspecialchars(strtolower($fname), ENT_QUOTES, 'UTF-8') ?>"
                                        class="folder-option folder-user-item <?= $isSel ? 'is-selected' : '' ?>"
                                    >
                                        <span class="folder-option-main">
                                            <span class="material-symbols-outlined" aria-hidden="true">folder</span>
                                            <span class="folder-option-name"><?= htmlspecialchars($fname, ENT_QUOTES, 'UTF-8') ?></span>
                                        </span>
                                        <span class="folder-count-pill"><?= $fcount ?></span>
                                    </a>
                                <?php endforeach; ?>
                            <?php endif; ?>

                            <div id="folderSearchEmpty" style="display:none;padding:18px 12px;text-align:center;font-size:13px;color:var(--ink-muted);">
                                Folder tidak ditemukan.
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Locked + Folder button: never pushed off-screen -->
                <button type="button" class="btn btn-subtle" onclick="openFolderModal()">
                    <span class="material-symbols-outlined" style="color:var(--success-ink);" aria-hidden="true">create_new_folder</span>
                    <span>Folder Baru</span>
                </button>

                <?php if ($activeFolder > 0): ?>
                    <form method="POST" onsubmit="return confirm('Hapus folder aktif ini? Halaman di dalamnya tidak ikut terhapus.');" style="margin:0;">
                        <?= csrfField() ?>
                        <input type="hidden" name="delete_folder_id" value="<?= $activeFolder ?>">
                        <button type="submit" class="btn btn-danger-soft" title="Hapus folder aktif">
                            <span class="material-symbols-outlined" aria-hidden="true">folder_delete</span>
                            <span class="hide-mobile">Hapus Folder</span>
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <!-- Instant LP Search (Judul / Slug / Folder) -->
            <div class="search-box">
                <span class="material-symbols-outlined search-icon" aria-hidden="true">search</span>
                <input
                    type="search"
                    id="pageSearchInput"
                    class="input"
                    placeholder="Cari judul atau /slug..."
                    value="<?= htmlspecialchars($searchQuery, ENT_QUOTES, 'UTF-8') ?>"
                    autocomplete="off"
                    aria-label="Cari halaman berdasarkan judul atau slug"
                >
                <button type="button" id="pageSearchClear" class="search-clear" onclick="clearPageSearch()" aria-label="Bersihkan pencarian">
                    <span class="material-symbols-outlined" style="font-size:18px;" aria-hidden="true">close</span>
                </button>
            </div>
        </div>

        <?php if (empty($pages)): ?>
            <div class="card empty-box">
                <div class="empty-icon">
                    <span class="material-symbols-outlined" style="font-size:26px;" aria-hidden="true">post_add</span>
                </div>
                <h2 class="empty-title"><?= ($activeFolder > 0 || $isUnassignedFilter) ? 'Kategori ini belum berisi halaman' : 'Belum ada landing page' ?></h2>
                <p class="empty-desc">
                    <?= ($activeFolder > 0 || $isUnassignedFilter)
                        ? 'Pilih folder lain di pemilih folder atau buat halaman baru.'
                        : 'Buat halaman pertama Anda menggunakan Visual Builder atau Mode Pure HTML.' ?>
                </p>
                <a href="pages/builder.php" class="btn btn-primary">
                    <span class="material-symbols-outlined" aria-hidden="true">add</span>
                    <span>Buat Halaman Baru</span>
                </a>
            </div>
        <?php else: ?>
            <div class="card" id="pagesCardList">
                <?php foreach ($pages as $p):
                    $pid = (int)$p['id'];
                    $isPub = (($p['status'] ?? '') === 'published');
                    $clarityId = trim((string)($p['clarity_project_id'] ?? ''));
                    $searchIndex = strtolower(trim((string)$p['title'] . ' /' . (string)$p['slug'] . ' ' . (string)($p['project_name'] ?? '')));
                ?>
                    <div class="list-row lp-item-row" data-search="<?= htmlspecialchars($searchIndex, ENT_QUOTES, 'UTF-8') ?>">
                        <div class="row-main">
                            <div class="row-icon" aria-hidden="true">
                                <span class="material-symbols-outlined"><?= !empty($p['is_pure_html']) ? 'code' : 'web' ?></span>
                            </div>
                            <div class="row-body">
                                <div class="row-title-line">
                                    <h2 class="row-title"><?= htmlspecialchars((string)$p['title'], ENT_QUOTES, 'UTF-8') ?></h2>
                                    <?php if (!empty($p['project_name'])): ?>
                                        <span class="badge badge-draft">
                                            <span class="material-symbols-outlined" style="font-size:14px;" aria-hidden="true">folder</span>
                                            <?= htmlspecialchars((string)$p['project_name'], ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    <?php endif; ?>
                                    <?php if (!empty($p['is_pure_html'])): ?>
                                        <span class="badge badge-info">Pure HTML</span>
                                    <?php endif; ?>
                                </div>

                                <div class="row-meta">
                                    <a href="<?= htmlspecialchars((string)$p['slug'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" class="slug-link">
                                        <span class="material-symbols-outlined" style="font-size:15px;" aria-hidden="true">open_in_new</span>
                                        <span>/<?= htmlspecialchars((string)$p['slug'], ENT_QUOTES, 'UTF-8') ?></span>
                                    </a>
                                    <?php if (!empty($p['created_at'])): ?>
                                        <span aria-hidden="true">·</span>
                                        <span><?= date('d M Y', strtotime((string)$p['created_at'])) ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($p['next_schedule_time']) && !empty($p['next_scheduled_status'])): ?>
                                        <span aria-hidden="true">·</span>
                                        <span>Jadwal <?= $p['next_scheduled_status'] === 'published' ? 'Publish' : 'Draft' ?>: <?= date('d M H:i', strtotime((string)$p['next_schedule_time'])) ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="row-actions">
                            <span class="badge <?= $isPub ? 'badge-published' : 'badge-draft' ?>">
                                <span class="material-symbols-outlined" style="font-size:14px;" aria-hidden="true"><?= $isPub ? 'check_circle' : 'edit_note' ?></span>
                                <?= $isPub ? 'Aktif' : 'Draft' ?>
                            </span>

                            <a href="pages/builder.php?id=<?= $pid ?>" class="btn btn-secondary">
                                <span class="material-symbols-outlined" aria-hidden="true">edit</span>
                                <span>Edit</span>
                            </a>

                            <div class="menu-wrap">
                                <button
                                    type="button"
                                    class="btn btn-ghost btn-icon menu-trigger"
                                    aria-haspopup="true"
                                    aria-expanded="false"
                                    aria-controls="drop-<?= $pid ?>"
                                    aria-label="Opsi halaman <?= htmlspecialchars((string)$p['title'], ENT_QUOTES, 'UTF-8') ?>"
                                    onclick="toggleDropdown(<?= $pid ?>, this)"
                                >
                                    <span class="material-symbols-outlined" aria-hidden="true">more_vert</span>
                                </button>

                                <div id="drop-<?= $pid ?>" class="dropdown-menu" role="menu">
                                    <form method="POST" style="margin:0;">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="toggle_status" value="1">
                                        <input type="hidden" name="page_id" value="<?= $pid ?>">
                                        <input type="hidden" name="new_status" value="<?= $isPub ? 'draft' : 'published' ?>">
                                        <button type="submit" class="menu-item" role="menuitem">
                                            <span class="material-symbols-outlined" aria-hidden="true"><?= $isPub ? 'visibility_off' : 'publish' ?></span>
                                            <span>Jadikan <?= $isPub ? 'Draft' : 'Aktif' ?></span>
                                        </button>
                                    </form>

                                    <a href="pages/preview.php?id=<?= $pid ?>" target="_blank" rel="noopener" class="menu-item" role="menuitem">
                                        <span class="material-symbols-outlined" aria-hidden="true">visibility</span>
                                        <span>Lihat Pratinjau</span>
                                    </a>

                                    <form method="POST" style="margin:0;">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="duplicate_id" value="<?= $pid ?>">
                                        <button type="submit" class="menu-item" role="menuitem">
                                            <span class="material-symbols-outlined" aria-hidden="true">content_copy</span>
                                            <span>Duplikat Halaman</span>
                                        </button>
                                    </form>

                                    <a href="pages/export_html.php?id=<?= $pid ?>" class="menu-item" role="menuitem">
                                        <span class="material-symbols-outlined" aria-hidden="true">download</span>
                                        <span>Export HTML</span>
                                    </a>

                                    <?php if ($clarityId !== ''): ?>
                                        <div class="menu-sep" role="separator"></div>
                                        <a href="https://clarity.microsoft.com/projects/view/<?= rawurlencode($clarityId) ?>/dashboard" target="_blank" rel="noopener" class="menu-item" role="menuitem">
                                            <span class="material-symbols-outlined" aria-hidden="true">insights</span>
                                            <span>Clarity Heatmap</span>
                                        </a>
                                    <?php endif; ?>

                                    <div class="menu-sep" role="separator"></div>
                                    <form method="POST" style="margin:0;" onsubmit="return confirm('Hapus halaman ini secara permanen?');">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="delete_id" value="<?= $pid ?>">
                                        <button type="submit" class="menu-item danger" role="menuitem">
                                            <span class="material-symbols-outlined" aria-hidden="true">delete</span>
                                            <span>Hapus Halaman</span>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
                <div id="pageSearchEmpty" class="empty-box" style="display:none;">
                    <div class="empty-icon">
                        <span class="material-symbols-outlined" style="font-size:26px;" aria-hidden="true">search_off</span>
                    </div>
                    <h2 class="empty-title">Tidak ada halaman yang cocok</h2>
                    <p class="empty-desc">Coba kata kunci judul atau slug lain, atau bersihkan kotak pencarian.</p>
                    <button type="button" class="btn btn-secondary" onclick="clearPageSearch()">Reset Pencarian</button>
                </div>
            </div>
        <?php endif; ?>
    </main>

    <!-- Modal Tambah Folder -->
    <div id="modalAddFolder" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="folderModalTitle" aria-hidden="true">
        <div class="modal-panel" style="max-width:400px;">
            <div class="modal-head">
                <h2 class="modal-title" id="folderModalTitle">Buat Folder Baru</h2>
                <button type="button" class="btn btn-ghost btn-icon" onclick="closeFolderModal()" aria-label="Tutup dialog">
                    <span class="material-symbols-outlined" aria-hidden="true">close</span>
                </button>
            </div>
            <form method="POST" style="margin:0;">
                <?= csrfField() ?>
                <input type="hidden" name="add_folder" value="1">
                <div class="modal-body">
                    <div class="field">
                        <label class="label" for="folderNameInput">Nama Folder</label>
                        <input
                            type="text"
                            id="folderNameInput"
                            name="folder_name"
                            class="input"
                            placeholder="Contoh: Kampanye Buku Islami"
                            required
                        >
                    </div>
                </div>
                <div class="modal-foot">
                    <button type="button" class="btn btn-secondary" onclick="closeFolderModal()">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan Folder</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        let folderHighlightIdx = -1;

        function closeAllDropdowns() {
            document.querySelectorAll('.dropdown-menu.is-open').forEach(function (el) {
                el.classList.remove('is-open');
            });
            document.querySelectorAll('.menu-trigger[aria-expanded="true"]').forEach(function (btn) {
                btn.setAttribute('aria-expanded', 'false');
            });
        }

        function closeFolderPopover(restoreFocus) {
            const pop = document.getElementById('folderPopover');
            const btn = document.getElementById('folderPickerBtn');
            if (!pop || !pop.classList.contains('is-open')) return;
            pop.classList.remove('is-open');
            btn.setAttribute('aria-expanded', 'false');
            folderHighlightIdx = -1;
            clearFolderHighlight();
            if (restoreFocus) btn.focus();
        }

        function toggleFolderPopover() {
            const pop = document.getElementById('folderPopover');
            const btn = document.getElementById('folderPickerBtn');
            const wasOpen = pop.classList.contains('is-open');
            closeAllDropdowns();
            if (wasOpen) {
                closeFolderPopover(false);
                return;
            }
            pop.classList.add('is-open');
            btn.setAttribute('aria-expanded', 'true');
            const searchIn = document.getElementById('folderSearchInput');
            searchIn.value = '';
            filterFolderOptions('');
            requestAnimationFrame(function () {
                searchIn.focus();
            });
        }

        function getVisibleFolderOptions() {
            return Array.from(document.querySelectorAll('#folderOptionList .folder-option')).filter(function (el) {
                return el.style.display !== 'none';
            });
        }

        function clearFolderHighlight() {
            document.querySelectorAll('#folderOptionList .folder-option.is-highlighted').forEach(function (el) {
                el.classList.remove('is-highlighted');
            });
        }

        function filterFolderOptions(rawTerm) {
            const term = rawTerm.trim().toLowerCase();
            let visibleUserCount = 0;
            let visibleTotal = 0;

            document.querySelectorAll('#folderOptionList .folder-option').forEach(function (opt) {
                const hay = opt.getAttribute('data-folder-name') || '';
                const match = term === '' || hay.indexOf(term) !== -1;
                opt.style.display = match ? 'flex' : 'none';
                if (match) {
                    visibleTotal++;
                    if (opt.classList.contains('folder-user-item')) visibleUserCount++;
                }
            });

            const divider = document.getElementById('folderListDivider');
            if (divider) {
                divider.style.display = visibleUserCount > 0 ? 'block' : 'none';
            }
            document.getElementById('folderSearchEmpty').style.display = visibleTotal === 0 ? 'block' : 'none';
            folderHighlightIdx = -1;
            clearFolderHighlight();
        }

        function applyPageSearch() {
            const inp = document.getElementById('pageSearchInput');
            if (!inp) return;
            const term = inp.value.trim().toLowerCase();
            const clearBtn = document.getElementById('pageSearchClear');
            if (clearBtn) clearBtn.classList.toggle('is-visible', term.length > 0);

            const rows = document.querySelectorAll('.lp-item-row');
            if (rows.length === 0) return;

            let shown = 0;
            rows.forEach(function (row) {
                const hay = row.getAttribute('data-search') || '';
                const match = term === '' || hay.indexOf(term) !== -1;
                row.style.display = match ? 'flex' : 'none';
                if (match) shown++;
            });

            const countEl = document.getElementById('visibleCountNum');
            if (countEl) countEl.textContent = String(shown);

            const emptyEl = document.getElementById('pageSearchEmpty');
            if (emptyEl) emptyEl.style.display = shown === 0 ? 'block' : 'none';
        }

        function clearPageSearch() {
            const inp = document.getElementById('pageSearchInput');
            if (!inp) return;
            inp.value = '';
            applyPageSearch();
            inp.focus();
        }

        function toggleDropdown(id, triggerBtn) {
            const dropdown = document.getElementById('drop-' + id);
            const wasOpen = dropdown.classList.contains('is-open');
            closeFolderPopover(false);
            closeAllDropdowns();
            if (!wasOpen) {
                dropdown.classList.add('is-open');
                triggerBtn.setAttribute('aria-expanded', 'true');
            }
        }

        function openFolderModal() {
            closeFolderPopover(false);
            closeAllDropdowns();
            const modal = document.getElementById('modalAddFolder');
            modal.classList.add('is-open');
            modal.setAttribute('aria-hidden', 'false');
            requestAnimationFrame(function () {
                document.getElementById('folderNameInput').focus();
            });
        }

        function closeFolderModal() {
            const modal = document.getElementById('modalAddFolder');
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
        }

        document.getElementById('folderSearchInput')?.addEventListener('input', function (e) {
            filterFolderOptions(e.target.value);
        });

        document.getElementById('folderPopover')?.addEventListener('keydown', function (e) {
            const opts = getVisibleFolderOptions();
            if (opts.length === 0) return;

            if (e.key === 'ArrowDown') {
                e.preventDefault();
                folderHighlightIdx = (folderHighlightIdx + 1) % opts.length;
                clearFolderHighlight();
                opts[folderHighlightIdx].classList.add('is-highlighted');
                opts[folderHighlightIdx].scrollIntoView({ block: 'nearest' });
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                folderHighlightIdx = (folderHighlightIdx <= 0) ? (opts.length - 1) : (folderHighlightIdx - 1);
                clearFolderHighlight();
                opts[folderHighlightIdx].classList.add('is-highlighted');
                opts[folderHighlightIdx].scrollIntoView({ block: 'nearest' });
            } else if (e.key === 'Enter') {
                const target = folderHighlightIdx >= 0 ? opts[folderHighlightIdx] : opts[0];
                if (target) {
                    e.preventDefault();
                    window.location.href = target.href;
                }
            }
        });

        document.getElementById('pageSearchInput')?.addEventListener('input', applyPageSearch);

        document.addEventListener('click', function (e) {
            if (!e.target.closest('.menu-wrap')) {
                closeAllDropdowns();
            }
            if (!e.target.closest('#folderPickerWrap')) {
                closeFolderPopover(false);
            }
            const modal = document.getElementById('modalAddFolder');
            if (e.target === modal) {
                closeFolderModal();
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closeFolderPopover(true);
                closeAllDropdowns();
                closeFolderModal();
            }
        });

        applyPageSearch();
    </script>
</body>
</html>
