<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireLogin();
$user = getCurrentUser($pdo);
$userId = (int)$user['id'];

$page_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

$stmtProj = $pdo->prepare("SELECT id, name FROM projects WHERE user_id = ? ORDER BY name ASC");
$stmtProj->execute([$userId]);
$projects_list = $stmtProj->fetchAll(PDO::FETCH_ASSOC);

$stmtPx = $pdo->prepare("SELECT id, name FROM pixel_profiles WHERE user_id = ? ORDER BY name ASC");
$stmtPx->execute([$userId]);
$pixels_list = $stmtPx->fetchAll(PDO::FETCH_ASSOC);

$page = $page_id > 0 ? getUserLandingPage($pdo, $page_id, $userId) : null;
if ($page_id > 0 && !$page) {
    http_response_code(404);
    exit('Halaman tidak ditemukan atau bukan milik Anda.');
}

$elements = [];
if ($page) {
    $stmtEl = $pdo->prepare("SELECT type, content, styles FROM page_elements WHERE page_id = ? ORDER BY order_position ASC");
    $stmtEl->execute([$page_id]);
    foreach ($stmtEl->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $elements[] = [
            'type' => (string)$row['type'],
            'content' => (string)$row['content'],
            'styles' => json_decode((string)($row['styles'] ?? ''), true) ?: [],
        ];
    }
}

$initialState = [
    'page_id' => $page ? (int)$page['id'] : 0,
    'csrf_token' => csrfToken(),
    'settings' => [
        'title' => (string)($page['title'] ?? ''),
        'slug' => (string)($page['slug'] ?? ''),
        'project_id' => !empty($page['project_id']) ? (int)$page['project_id'] : '',
        'pixel_profile_id' => !empty($page['pixel_profile_id']) ? (int)$page['pixel_profile_id'] : '',
        'event_name' => (string)($page['meta_event_name'] ?? 'ViewContent'),
        'status' => (string)($page['status'] ?? 'draft'),
        'next_scheduled_status' => (string)($page['next_scheduled_status'] ?? ''),
        'next_schedule_time' => !empty($page['next_schedule_time']) ? date('Y-m-d\TH:i', strtotime((string)$page['next_schedule_time'])) : '',
        'is_pure_html' => !empty($page['is_pure_html']) ? 1 : 0,
        'pure_html_content' => (string)($page['pure_html_content'] ?? ''),
    ],
    'elements' => $elements,
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editor - <?= $page ? htmlspecialchars((string)$page['title'], ENT_QUOTES, 'UTF-8') : 'Halaman Baru' ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Material+Symbols+Outlined:wght@400;500&display=swap" rel="stylesheet">
    <link href="https://cdn.quilljs.com/1.3.6/quill.snow.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/admin.css">
    <style>
        body.editor-body {
            height: 100dvh;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }
        .editor-workspace {
            flex: 1;
            display: flex;
            min-height: 0;
            position: relative;
        }
        /* Left Palette & Right Inspector */
        .editor-pane-left,
        .editor-pane-right {
            background: var(--surface);
            display: flex;
            flex-direction: column;
            min-height: 0;
            z-index: 30;
        }
        .editor-pane-left {
            width: 248px;
            border-right: 1px solid var(--border);
            flex-shrink: 0;
        }
        .editor-pane-right {
            width: 320px;
            border-left: 1px solid var(--border);
            flex-shrink: 0;
        }
        .pane-head {
            padding: 12px 16px;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            font-size: 14px;
            font-weight: 700;
        }
        .pane-scroll {
            padding: 16px;
            overflow-y: auto;
            flex: 1;
        }
        .palette-group-title {
            margin: 0 0 8px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--ink-muted);
        }
        .palette-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 8px;
            margin-bottom: 18px;
        }
        .palette-btn {
            min-height: 64px;
            padding: 10px 8px;
            border-radius: var(--radius-md);
            border: 1px solid var(--border);
            background: var(--bg);
            color: var(--ink-secondary);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 6px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: border-color 140ms ease, background-color 140ms ease, color 140ms ease, transform 150ms var(--ease-out);
        }
        .palette-btn:active:not(:disabled) { transform: scale(0.97); }
        .palette-btn:disabled { opacity: 0.45; cursor: not-allowed; }
        .palette-btn.span-2 { grid-column: span 2; flex-direction: row; min-height: 44px; }
        @media (hover: hover) and (pointer: fine) {
            .palette-btn:hover:not(:disabled) {
                border-color: var(--accent);
                background: var(--accent-soft);
                color: var(--accent);
            }
        }

        /* Center Canvas */
        .editor-center {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
            background: #eef2f6;
        }
        /* Settings Accordion using CSS Grid (zero layout thrash) */
        .settings-bar-toggle {
            width: 100%;
            min-height: 44px;
            padding: 8px 16px;
            background: var(--surface);
            border: 0;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
            color: var(--ink);
        }
        .settings-drawer {
            display: grid;
            grid-template-rows: 0fr;
            background: var(--surface);
            border-bottom: 1px solid transparent;
            transition: grid-template-rows 180ms var(--ease-out);
        }
        .settings-drawer.is-open {
            grid-template-rows: 1fr;
            border-bottom-color: var(--border);
        }
        .settings-drawer-inner { overflow: hidden; }
        .settings-grid {
            padding: 16px;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 14px;
            max-height: 55dvh;
            overflow-y: auto;
        }

        .canvas-viewport {
            flex: 1;
            overflow-y: auto;
            padding: 20px 16px 88px;
        }
        .canvas-sheet {
            max-width: 720px;
            margin: 0 auto;
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius-lg);
            padding: 20px;
            min-height: 480px;
            box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
        }

        /* Canvas Elements */
        .canvas-el {
            position: relative;
            border: 1.5px solid transparent;
            border-radius: var(--radius-md);
            padding: 14px;
            margin-bottom: 12px;
            transition: border-color 140ms ease, box-shadow 140ms ease;
        }
        @media (hover: hover) and (pointer: fine) {
            .canvas-el:hover { border-color: #cbd5e1; }
        }
        .canvas-el.is-selected {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
        }
        .el-toolbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
            margin-bottom: 8px;
            padding-bottom: 6px;
            border-bottom: 1px dashed var(--border);
        }
        .el-tag {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--ink-muted);
        }
        .el-ctrl-group { display: flex; align-items: center; gap: 4px; }
        .el-ctrl-btn {
            min-width: 36px;
            min-height: 36px;
            padding: 0 6px;
            border-radius: 6px;
            border: 1px solid var(--border);
            background: var(--surface);
            color: var(--ink-secondary);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: background-color 120ms ease, color 120ms ease, transform 140ms var(--ease-out);
        }
        .el-ctrl-btn:active { transform: scale(0.95); }
        .el-ctrl-btn.danger { color: var(--danger-ink); border-color: var(--danger-border); }
        .drag-handle { cursor: grab; }

        /* Pure HTML Editor */
        .pure-code-wrap {
            max-width: 860px;
            margin: 0 auto;
            background: #0f172a;
            border: 1px solid #1e293b;
            border-radius: var(--radius-lg);
            overflow: hidden;
        }
        .pure-code-head {
            background: #1e293b;
            color: #cbd5e1; /* 10.1:1 contrast on #1e293b */
            padding: 10px 16px;
            font-size: 12px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }
        .pure-code-area {
            width: 100%;
            min-height: 540px;
            padding: 16px;
            background: #0f172a;
            color: #f1f5f9;
            border: 0;
            resize: vertical;
            line-height: 1.6;
        }

        /* Quill Clean Integration */
        .ql-toolbar.ql-snow { border-radius: 8px 8px 0 0; border-color: var(--border-strong); background: #fff; }
        .ql-container.ql-snow { border-radius: 0 0 8px 8px; border-color: var(--border-strong); background: #fff; font-family: inherit; font-size: 15px; }
        .ql-editor { min-height: 84px; }

        .sortable-ghost { opacity: 0.4; background: var(--accent-soft); }

        /* Mobile / Tablet Responsive Drawers (<1024px) */
        .mobile-dock { display: none; }
        .pane-close-mobile { display: none; }
        .drawer-scrim {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.45);
            z-index: 45;
        }
        .drawer-scrim.is-open { display: block; }

        @media (max-width: 1023px) {
            .pane-close-mobile { display: inline-flex; }
            .editor-pane-left,
            .editor-pane-right {
                position: fixed;
                top: 56px;
                bottom: 56px;
                width: min(320px, 88vw);
                z-index: 50;
                box-shadow: 0 16px 36px rgba(15, 23, 42, 0.18);
                transition: transform 220ms var(--ease-drawer);
            }
            .editor-pane-left { left: 0; transform: translateX(-105%); }
            .editor-pane-right { right: 0; transform: translateX(105%); }
            .editor-pane-left.is-open,
            .editor-pane-right.is-open { transform: translateX(0); }

            .mobile-dock {
                position: fixed;
                left: 0;
                right: 0;
                bottom: 0;
                height: 56px;
                background: var(--surface);
                border-top: 1px solid var(--border);
                z-index: 55;
                display: grid;
                grid-template-columns: repeat(3, 1fr);
                gap: 4px;
                padding: 4px 8px;
            }
            .dock-btn {
                border: 0;
                background: transparent;
                border-radius: var(--radius-sm);
                display: flex;
                align-items: center;
                justify-content: center;
                gap: 6px;
                font-size: 12px;
                font-weight: 600;
                color: var(--ink-secondary);
                min-height: 44px;
                cursor: pointer;
            }
            .dock-btn.is-active { background: var(--accent-soft); color: var(--accent); }
            .el-ctrl-btn { min-width: 44px; min-height: 44px; }
        }
    </style>
</head>
<body class="editor-body">
    <header class="topbar" style="flex-shrink:0;">
        <div class="topbar-inner wide">
            <div style="display:flex;align-items:center;gap:10px;min-width:0;">
                <a href="../index.php" class="btn btn-ghost btn-icon" title="Kembali ke Dashboard" aria-label="Kembali ke Dashboard">
                    <span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>
                </a>
                <span id="headerPageTitle" style="font-size:15px;font-weight:700;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                    <?= $page ? htmlspecialchars((string)$page['title'], ENT_QUOTES, 'UTF-8') : 'Halaman Baru' ?>
                </span>
                <span id="dirtyBadge" class="badge badge-draft" style="display:none;">Belum disimpan</span>
            </div>

            <div class="topbar-actions">
                <a
                    id="exportNavLink"
                    href="export_html.php?id=<?= $page_id ?>"
                    class="btn btn-ghost"
                    style="<?= $page_id > 0 ? '' : 'display:none;' ?>"
                >
                    <span class="material-symbols-outlined" aria-hidden="true">download</span>
                    <span class="hide-mobile">Export</span>
                </a>
                <a
                    id="previewNavLink"
                    href="preview.php?id=<?= $page_id ?>"
                    target="_blank"
                    rel="noopener"
                    class="btn btn-secondary"
                    style="<?= $page_id > 0 ? '' : 'display:none;' ?>"
                >
                    <span class="material-symbols-outlined" aria-hidden="true">visibility</span>
                    <span class="hide-mobile">Pratinjau</span>
                </a>
                <button type="button" id="savePageBtn" class="btn btn-primary" onclick="saveCurrentPage()">
                    <span class="material-symbols-outlined" aria-hidden="true">save</span>
                    <span id="saveBtnLabel">Simpan</span>
                </button>
            </div>
        </div>
    </header>

    <div id="toastStack" class="toast-stack" aria-live="polite"></div>
    <div id="drawerScrim" class="drawer-scrim" onclick="closeMobileDrawers()"></div>

    <div class="editor-workspace">
        <!-- LEFT PALETTE -->
        <aside id="leftPane" class="editor-pane-left" aria-label="Komponen Halaman">
            <div class="pane-head">
                <span>Tambah Elemen</span>
                <button type="button" class="btn btn-ghost btn-icon pane-close-mobile" onclick="closeMobileDrawers()" aria-label="Tutup panel elemen">
                    <span class="material-symbols-outlined" aria-hidden="true">close</span>
                </button>
            </div>
            <div class="pane-scroll">
                <p class="palette-group-title">Teks</p>
                <div class="palette-grid">
                    <button type="button" class="palette-btn" data-add-type="header">
                        <span class="material-symbols-outlined" aria-hidden="true">title</span>
                        <span>Header</span>
                    </button>
                    <button type="button" class="palette-btn" data-add-type="paragraph">
                        <span class="material-symbols-outlined" aria-hidden="true">notes</span>
                        <span>Paragraf</span>
                    </button>
                </div>

                <p class="palette-group-title">Media & Kode</p>
                <div class="palette-grid">
                    <button type="button" class="palette-btn" data-add-type="image">
                        <span class="material-symbols-outlined" aria-hidden="true">image</span>
                        <span>Gambar</span>
                    </button>
                    <button type="button" class="palette-btn" data-add-type="youtube">
                        <span class="material-symbols-outlined" aria-hidden="true">smart_display</span>
                        <span>YouTube</span>
                    </button>
                    <button type="button" class="palette-btn span-2" data-add-type="html">
                        <span class="material-symbols-outlined" aria-hidden="true">code</span>
                        <span>Blok Custom HTML</span>
                    </button>
                </div>

                <p class="palette-group-title">Konversi & Struktur</p>
                <div class="palette-grid">
                    <button type="button" class="palette-btn" data-add-type="button">
                        <span class="material-symbols-outlined" aria-hidden="true">smart_button</span>
                        <span>Tombol CTA</span>
                    </button>
                    <button type="button" class="palette-btn" data-add-type="form">
                        <span class="material-symbols-outlined" aria-hidden="true">assignment</span>
                        <span>Form Lead</span>
                    </button>
                    <button type="button" class="palette-btn" data-add-type="faq">
                        <span class="material-symbols-outlined" aria-hidden="true">help</span>
                        <span>FAQ</span>
                    </button>
                    <button type="button" class="palette-btn" data-add-type="divider">
                        <span class="material-symbols-outlined" aria-hidden="true">horizontal_rule</span>
                        <span>Pembatas</span>
                    </button>
                </div>
            </div>
        </aside>

        <!-- CENTER WORKSPACE -->
        <main class="editor-center">
            <button
                type="button"
                id="settingsBarBtn"
                class="settings-bar-toggle"
                aria-expanded="<?= $page_id > 0 ? 'false' : 'true' ?>"
                aria-controls="settingsDrawer"
                onclick="toggleSettingsDrawer()"
            >
                <span style="display:inline-flex;align-items:center;gap:8px;">
                    <span class="material-symbols-outlined" style="color:var(--accent);" aria-hidden="true">tune</span>
                    <span>Pengaturan Halaman, Tracking & Jadwal</span>
                </span>
                <span class="material-symbols-outlined" id="settingsChevron" aria-hidden="true">
                    <?= $page_id > 0 ? 'expand_more' : 'expand_less' ?>
                </span>
            </button>

            <div id="settingsDrawer" class="settings-drawer <?= $page_id > 0 ? '' : 'is-open' ?>">
                <div class="settings-drawer-inner">
                    <div class="settings-grid">
                        <div>
                            <label class="label" for="set_title">Judul Halaman</label>
                            <input type="text" id="set_title" class="input" placeholder="Contoh: Ebook Sisa Usia" required>
                        </div>
                        <div>
                            <label class="label" for="set_slug">Slug URL</label>
                            <input type="text" id="set_slug" class="input mono" placeholder="Otomatis dari judul">
                        </div>
                        <div>
                            <label class="label" for="set_project">Folder</label>
                            <select id="set_project" class="select">
                                <option value="">Tanpa Folder</option>
                                <?php foreach ($projects_list as $proj): ?>
                                    <option value="<?= (int)$proj['id'] ?>"><?= htmlspecialchars((string)$proj['name'], ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="label" for="set_status">Status Publikasi</label>
                            <select id="set_status" class="select">
                                <option value="draft">Draft (Belum Tayang)</option>
                                <option value="published">Aktif (Published)</option>
                            </select>
                        </div>
                        <div>
                            <label class="label" for="set_pixel">Profil Pixel & Clarity</label>
                            <select id="set_pixel" class="select">
                                <option value="">Tanpa Tracking</option>
                                <?php foreach ($pixels_list as $px): ?>
                                    <option value="<?= (int)$px['id'] ?>"><?= htmlspecialchars((string)$px['name'], ENT_QUOTES, 'UTF-8') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="label" for="set_event">Event Meta Saat Buka</label>
                            <select id="set_event" class="select">
                                <?php foreach (['ViewContent', 'Lead', 'Purchase', 'AddToCart', 'InitiateCheckout', 'CompleteRegistration', 'PageView'] as $ev): ?>
                                    <option value="<?= $ev ?>"><?= $ev ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="label" for="set_sched_status">Jadwal Otomatis (Opsional)</label>
                            <select id="set_sched_status" class="select">
                                <option value="">Tanpa Jadwal</option>
                                <option value="published">Otomatis Publish</option>
                                <option value="draft">Otomatis Draft</option>
                            </select>
                        </div>
                        <div>
                            <label class="label" for="set_sched_time">Waktu Eksekusi Jadwal</label>
                            <input type="datetime-local" id="set_sched_time" class="input">
                        </div>
                        <div style="display:flex;align-items:center;padding-top:18px;">
                            <label style="display:inline-flex;align-items:center;gap:10px;cursor:pointer;font-size:14px;font-weight:600;color:var(--danger-ink);min-height:44px;">
                                <input type="checkbox" id="set_pure_html" style="width:18px;height:18px;accent-color:var(--danger);">
                                <span>Mode Pure HTML</span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <div class="canvas-viewport">
                <!-- Mode Pure HTML -->
                <div id="pureHtmlWorkspace" style="display:none;">
                    <div class="pure-code-wrap">
                        <div class="pure-code-head">
                            <span class="mono" style="font-weight:600;">index.html (Mode Pure HTML)</span>
                            <span>Meta Pixel, CAPI, Clarity & estafet fbclid disisipkan otomatis</span>
                        </div>
                        <textarea
                            id="pureHtmlTextarea"
                            class="pure-code-area mono"
                            spellcheck="false"
                            placeholder="Tempelkan dokumen HTML lengkap Anda di sini..."
                        ></textarea>
                    </div>
                </div>

                <!-- Mode Visual Builder -->
                <div id="visualWorkspace" class="canvas-sheet">
                    <div id="canvasList"></div>
                </div>
            </div>
        </main>

        <!-- RIGHT INSPECTOR -->
        <aside id="rightPane" class="editor-pane-right" aria-label="Properti Elemen">
            <div class="pane-head">
                <span id="inspectorTitle">Properti Elemen</span>
                <button type="button" class="btn btn-ghost btn-icon pane-close-mobile" onclick="closeMobileDrawers()" aria-label="Tutup properti">
                    <span class="material-symbols-outlined" aria-hidden="true">close</span>
                </button>
            </div>
            <div class="pane-scroll" id="inspectorBody">
                <div class="empty-box" style="padding:32px 12px;">
                    <div class="empty-icon">
                        <span class="material-symbols-outlined" aria-hidden="true">touch_app</span>
                    </div>
                    <p class="empty-desc" style="margin-bottom:0;">Pilih salah satu elemen di canvas untuk mengubah isi, tautan, atau warna.</p>
                </div>
            </div>
        </aside>
    </div>

    <!-- Bottom Dock for Tablet & Mobile (<1024px) -->
    <nav class="mobile-dock" aria-label="Panel Editor Mobile">
        <button type="button" class="dock-btn" id="dockAddBtn" onclick="openMobileDrawer('left')">
            <span class="material-symbols-outlined" aria-hidden="true">add_box</span>
            <span>Elemen</span>
        </button>
        <button type="button" class="dock-btn" id="dockSettingsBtn" onclick="toggleSettingsDrawer(true)">
            <span class="material-symbols-outlined" aria-hidden="true">tune</span>
            <span>Halaman</span>
        </button>
        <button type="button" class="dock-btn" id="dockInspectorBtn" onclick="openMobileDrawer('right')">
            <span class="material-symbols-outlined" aria-hidden="true">sliders</span>
            <span>Properti</span>
        </button>
    </nav>

    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
    <script src="https://cdn.quilljs.com/1.3.6/quill.min.js"></script>
    <script>
        const STATE = <?= json_encode($initialState, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
        let selectedIdx = -1;
        let isDirty = false;
        let isSaving = false;
        let quillMap = {};

        const TYPE_LABELS = {
            header: 'Header',
            paragraph: 'Paragraf',
            image: 'Gambar',
            youtube: 'Video YouTube',
            button: 'Tombol CTA',
            form: 'Form Lead',
            faq: 'Daftar FAQ',
            divider: 'Garis Pembatas',
            html: 'Custom HTML'
        };

        const QUILL_COLORS = [
            '#0f172a', '#334155', '#475569', '#ffffff', '#dc2626', '#b91c1c',
            '#d97706', '#166534', '#047857', '#2563eb', '#1d4ed8', '#7c3aed',
            '#fef2f2', '#fef9c3', '#dcfce7', '#eff6ff', '#f1f5f9', false
        ];

        function esc(str) {
            const d = document.createElement('div');
            d.textContent = str == null ? '' : String(str);
            return d.innerHTML;
        }

        function markDirty() {
            if (!isDirty) {
                isDirty = true;
                document.getElementById('dirtyBadge').style.display = 'inline-flex';
            }
        }

        function clearDirty() {
            isDirty = false;
            document.getElementById('dirtyBadge').style.display = 'none';
        }

        function showToast(msg, ok) {
            const stack = document.getElementById('toastStack');
            const t = document.createElement('div');
            t.className = 'toast ' + (ok ? 'toast-success' : 'toast-error');
            t.innerHTML = '<span class="material-symbols-outlined" aria-hidden="true">' + (ok ? 'check_circle' : 'error') + '</span><span>' + esc(msg) + '</span>';
            stack.appendChild(t);
            requestAnimationFrame(function () { t.classList.add('is-visible'); });
            setTimeout(function () {
                t.classList.remove('is-visible');
                setTimeout(function () { t.remove(); }, 200);
            }, 3200);
        }

        // Initialize Settings Inputs
        function hydrateSettingsForm() {
            const s = STATE.settings;
            document.getElementById('set_title').value = s.title;
            document.getElementById('set_slug').value = s.slug;
            document.getElementById('set_project').value = s.project_id;
            document.getElementById('set_status').value = s.status;
            document.getElementById('set_pixel').value = s.pixel_profile_id;
            document.getElementById('set_event').value = s.event_name || 'ViewContent';
            document.getElementById('set_sched_status').value = s.next_scheduled_status;
            document.getElementById('set_sched_time').value = s.next_schedule_time;
            document.getElementById('set_pure_html').checked = Boolean(s.is_pure_html);
            document.getElementById('pureHtmlTextarea').value = s.pure_html_content;

            applyPureHtmlMode(Boolean(s.is_pure_html));
        }

        function syncSettingsFromDOM() {
            STATE.settings.title = document.getElementById('set_title').value.trim();
            STATE.settings.slug = document.getElementById('set_slug').value.trim();
            STATE.settings.project_id = document.getElementById('set_project').value;
            STATE.settings.status = document.getElementById('set_status').value;
            STATE.settings.pixel_profile_id = document.getElementById('set_pixel').value;
            STATE.settings.event_name = document.getElementById('set_event').value;
            STATE.settings.next_scheduled_status = document.getElementById('set_sched_status').value;
            STATE.settings.next_schedule_time = document.getElementById('set_sched_time').value;
            STATE.settings.is_pure_html = document.getElementById('set_pure_html').checked ? 1 : 0;
            STATE.settings.pure_html_content = document.getElementById('pureHtmlTextarea').value;
        }

        function applyPureHtmlMode(enabled) {
            document.getElementById('pureHtmlWorkspace').style.display = enabled ? 'block' : 'none';
            document.getElementById('visualWorkspace').style.display = enabled ? 'none' : 'block';
            document.querySelectorAll('.palette-btn').forEach(function (b) { b.disabled = enabled; });
            if (enabled) {
                selectedIdx = -1;
                renderInspector();
            }
        }

        function renderElementBody(el, idx) {
            const st = el.styles || {};
            const bg = st.bg_color || '#ffffff';
            const tx = st.text_color || '#0f172a';
            const content = el.content || '';

            switch (el.type) {
                case 'header':
                case 'paragraph':
                    return '<div class="quill-host" data-quill-idx="' + idx + '">' + (content || (el.type === 'header' ? '<h2>Judul Bagian Baru</h2>' : '<p>Tulis isi paragraf di sini...</p>')) + '</div>';

                case 'divider': {
                    const thick = parseInt(st.thickness || 2, 10) || 2;
                    const dStyle = st.divider_style || 'solid';
                    return '<div style="padding:10px 0;"><hr style="border:0;border-top:' + thick + 'px ' + esc(dStyle) + ' ' + esc(tx) + ';margin:0;"></div>';
                }

                case 'image':
                    if (content.trim()) {
                        return '<div style="text-align:center;"><img src="' + esc(content) + '" alt="Pratinjau gambar" style="max-width:100%;max-height:380px;border-radius:8px;"></div>';
                    }
                    return '<div class="empty-box" style="padding:24px;background:var(--bg);border:1px dashed var(--border-strong);border-radius:8px;"><span class="material-symbols-outlined" aria-hidden="true">image</span><p style="margin:6px 0 0;font-size:13px;color:var(--ink-muted);">Masukkan URL gambar di panel Properti.</p></div>';

                case 'youtube': {
                    const vid = content.replace(/[^a-zA-Z0-9_-]/g, '');
                    if (vid) {
                        return '<div style="position:relative;padding-bottom:56.25%;height:0;overflow:hidden;border-radius:8px;"><iframe src="https://www.youtube.com/embed/' + esc(vid) + '" style="position:absolute;inset:0;width:100%;height:100%;border:0;" allowfullscreen title="Pratinjau YouTube"></iframe></div>';
                    }
                    return '<div class="empty-box" style="padding:24px;background:var(--bg);border:1px dashed var(--border-strong);border-radius:8px;"><span class="material-symbols-outlined" aria-hidden="true">smart_display</span><p style="margin:6px 0 0;font-size:13px;color:var(--ink-muted);">Masukkan ID video YouTube di panel Properti.</p></div>';
                }

                case 'button':
                    return '<div style="text-align:center;padding:8px 0;"><span style="display:inline-flex;align-items:center;justify-content:center;min-height:46px;padding:12px 26px;border-radius:10px;font-weight:700;background:' + esc(bg) + ';color:' + esc(tx) + ';">' + esc(content || 'Lanjutkan Pemesanan') + '</span></div>';

                case 'form': {
                    let f = {};
                    try { f = content ? JSON.parse(content) : {}; } catch (e) { f = {}; }
                    const label = f.btn_text || 'Dapatkan Panduan Gratis';
                    return '<div style="max-width:420px;margin:0 auto;padding:18px;border:1px solid var(--border);border-radius:12px;background:#fff;">'
                        + '<div style="font-size:13px;font-weight:700;margin-bottom:10px;color:#047857;">Form Lead Magnet PixelCRM' + (f.produk_id ? ' (ID #' + esc(f.produk_id) + ')' : '') + '</div>'
                        + '<div style="padding:10px 12px;background:var(--bg);border:1px solid var(--border);border-radius:8px;font-size:13px;color:var(--ink-muted);margin-bottom:8px;">Nama Lengkap</div>'
                        + '<div style="padding:10px 12px;background:var(--bg);border:1px solid var(--border);border-radius:8px;font-size:13px;color:var(--ink-muted);margin-bottom:12px;">Nomor WhatsApp</div>'
                        + '<div style="padding:12px;background:#047857;color:#fff;border-radius:8px;text-align:center;font-weight:700;font-size:14px;">' + esc(label) + '</div>'
                        + '</div>';
                }

                case 'faq': {
                    let faqs = [];
                    try { faqs = content ? JSON.parse(content) : []; } catch (e) { faqs = []; }
                    if (!Array.isArray(faqs) || faqs.length === 0) {
                        return '<div class="empty-box" style="padding:24px;background:var(--bg);border:1px dashed var(--border-strong);border-radius:8px;"><span class="material-symbols-outlined" aria-hidden="true">help</span><p style="margin:6px 0 0;font-size:13px;color:var(--ink-muted);">Tambahkan pertanyaan FAQ di panel Properti.</p></div>';
                    }
                    return '<div style="display:flex;flex-direction:column;gap:8px;">' + faqs.map(function (item) {
                        return '<div style="padding:12px;border:1px solid var(--border);border-radius:8px;background:#fff;color:#0f172a;">'
                            + '<div style="font-weight:700;font-size:14px;margin-bottom:4px;">' + esc(item.q || 'Pertanyaan') + '</div>'
                            + '<div style="font-size:13px;color:var(--ink-muted);">' + esc(item.a || 'Jawaban') + '</div>'
                            + '</div>';
                    }).join('') + '</div>';
                }

                case 'html':
                    if (content.trim()) {
                        return '<div style="padding:10px;border:1px dashed var(--border-strong);border-radius:8px;background:#fff;">' + content + '</div>';
                    }
                    return '<div class="empty-box" style="padding:20px;background:var(--bg);border:1px dashed var(--border-strong);border-radius:8px;"><span class="material-symbols-outlined" aria-hidden="true">code</span><p style="margin:6px 0 0;font-size:13px;color:var(--ink-muted);">Isi kode HTML kustom di panel Properti.</p></div>';

                default:
                    return '<div>' + esc(content) + '</div>';
            }
        }

        function renderCanvas() {
            quillMap = {};
            const list = document.getElementById('canvasList');

            if (STATE.elements.length === 0) {
                list.innerHTML = '<div class="empty-box" style="padding:64px 20px;">'
                    + '<div class="empty-icon"><span class="material-symbols-outlined" style="font-size:28px;" aria-hidden="true">post_add</span></div>'
                    + '<h2 class="empty-title">Canvas masih kosong</h2>'
                    + '<p class="empty-desc" style="margin-bottom:0;">Pilih komponen dari panel Elemen untuk mulai menyusun landing page.</p>'
                    + '</div>';
                return;
            }

            list.innerHTML = STATE.elements.map(function (el, idx) {
                const st = el.styles || {};
                const bg = (el.type === 'button') ? '#ffffff' : (st.bg_color || '#ffffff');
                const tx = (el.type === 'button') ? '#0f172a' : (st.text_color || '#0f172a');
                const selClass = (idx === selectedIdx) ? ' is-selected' : '';
                const label = TYPE_LABELS[el.type] || el.type;

                return '<div class="canvas-el' + selClass + '" data-idx="' + idx + '" style="background:' + esc(bg) + ';color:' + esc(tx) + ';">'
                    + '<div class="el-toolbar">'
                    + '  <span class="el-tag"><span class="material-symbols-outlined drag-handle" style="font-size:18px;" title="Geser urutan" aria-hidden="true">drag_indicator</span>#' + (idx + 1) + ' ' + esc(label) + '</span>'
                    + '  <div class="el-ctrl-group">'
                    + '    <button type="button" class="el-ctrl-btn" onclick="event.stopPropagation();moveEl(' + idx + ',-1)" title="Pindah ke atas" aria-label="Pindah elemen ke atas"' + (idx === 0 ? ' disabled' : '') + '><span class="material-symbols-outlined" style="font-size:18px;" aria-hidden="true">arrow_upward</span></button>'
                    + '    <button type="button" class="el-ctrl-btn" onclick="event.stopPropagation();moveEl(' + idx + ',1)" title="Pindah ke bawah" aria-label="Pindah elemen ke bawah"' + (idx === STATE.elements.length - 1 ? ' disabled' : '') + '><span class="material-symbols-outlined" style="font-size:18px;" aria-hidden="true">arrow_downward</span></button>'
                    + '    <button type="button" class="el-ctrl-btn" onclick="event.stopPropagation();duplicateEl(' + idx + ')" title="Duplikat elemen" aria-label="Duplikat elemen"><span class="material-symbols-outlined" style="font-size:18px;" aria-hidden="true">content_copy</span></button>'
                    + '    <button type="button" class="el-ctrl-btn danger" onclick="event.stopPropagation();removeEl(' + idx + ')" title="Hapus elemen" aria-label="Hapus elemen"><span class="material-symbols-outlined" style="font-size:18px;" aria-hidden="true">delete</span></button>'
                    + '  </div>'
                    + '</div>'
                    + '<div class="el-body">' + renderElementBody(el, idx) + '</div>'
                    + '</div>';
            }).join('');

            list.querySelectorAll('.canvas-el').forEach(function (card) {
                card.addEventListener('click', function () {
                    const i = parseInt(card.dataset.idx, 10);
                    selectElement(i);
                });
            });

            // Mount Quill on text elements
            list.querySelectorAll('.quill-host').forEach(function (host) {
                const i = parseInt(host.dataset.quillIdx, 10);
                const q = new Quill(host, {
                    theme: 'snow',
                    modules: {
                        toolbar: [
                            [{ header: [1, 2, 3, false] }],
                            ['bold', 'italic', 'underline', 'strike'],
                            [{ list: 'ordered' }, { list: 'bullet' }],
                            [{ color: QUILL_COLORS }, { background: QUILL_COLORS }],
                            [{ align: [] }],
                            ['link', 'clean']
                        ]
                    }
                });
                q.on('text-change', function () {
                    STATE.elements[i].content = q.root.innerHTML;
                    markDirty();
                });
                quillMap[i] = q;
            });
        }

        function selectElement(idx) {
            if (idx < 0 || idx >= STATE.elements.length) {
                selectedIdx = -1;
            } else {
                selectedIdx = idx;
            }
            document.querySelectorAll('.canvas-el').forEach(function (el) {
                el.classList.toggle('is-selected', parseInt(el.dataset.idx, 10) === selectedIdx);
            });
            renderInspector();
        }

        function renderInspector() {
            const box = document.getElementById('inspectorBody');
            const titleEl = document.getElementById('inspectorTitle');

            if (selectedIdx < 0 || !STATE.elements[selectedIdx]) {
                titleEl.textContent = 'Properti Elemen';
                box.innerHTML = '<div class="empty-box" style="padding:32px 12px;">'
                    + '<div class="empty-icon"><span class="material-symbols-outlined" aria-hidden="true">touch_app</span></div>'
                    + '<p class="empty-desc" style="margin-bottom:0;">Pilih salah satu elemen di canvas untuk mengubah isi, tautan, atau warna.</p>'
                    + '</div>';
                return;
            }

            const el = STATE.elements[selectedIdx];
            el.styles = el.styles || {};
            const bg = el.styles.bg_color || (el.type === 'button' ? '#2563eb' : '#ffffff');
            const tx = el.styles.text_color || (el.type === 'button' ? '#ffffff' : '#0f172a');

            titleEl.textContent = '#' + (selectedIdx + 1) + ' ' + (TYPE_LABELS[el.type] || el.type);

            let html = '<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:16px;">'
                + '<div><label class="label" for="insp_bg">' + (el.type === 'divider' ? 'Latar Blok' : 'Warna Latar') + '</label>'
                + '<div style="display:flex;gap:6px;"><input type="color" id="insp_bg" value="' + esc(bg) + '" style="width:44px;height:44px;padding:2px;border:1px solid var(--border-strong);border-radius:8px;background:#fff;cursor:pointer;">'
                + '<input type="text" id="insp_bg_hex" class="input mono" value="' + esc(bg) + '" readonly></div></div>'
                + '<div><label class="label" for="insp_tx">' + (el.type === 'divider' ? 'Warna Garis' : 'Warna Teks') + '</label>'
                + '<div style="display:flex;gap:6px;"><input type="color" id="insp_tx" value="' + esc(tx) + '" style="width:44px;height:44px;padding:2px;border:1px solid var(--border-strong);border-radius:8px;background:#fff;cursor:pointer;">'
                + '<input type="text" id="insp_tx_hex" class="input mono" value="' + esc(tx) + '" readonly></div></div>'
                + '</div>';

            if (el.type === 'button') {
                html += '<div class="field"><label class="label" for="insp_btn_text">Teks Tombol</label>'
                    + '<input type="text" id="insp_btn_text" class="input" value="' + esc(el.content || 'Lanjutkan Pemesanan') + '"></div>'
                    + '<div class="field"><label class="label" for="insp_btn_link">URL Tujuan</label>'
                    + '<input type="text" id="insp_btn_link" class="input mono" value="' + esc(el.styles.link || '#') + '" placeholder="https://..."></div>'
                    + '<div style="padding:14px;background:var(--accent-soft);border:1px solid var(--accent-border);border-radius:10px;margin-top:16px;">'
                    + '  <div style="font-size:13px;font-weight:700;color:#1e3a8a;margin-bottom:10px;">Generator Tautan WhatsApp</div>'
                    + '  <div class="field"><label class="label" for="wa_num">Nomor WA (62...)</label><input type="tel" id="wa_num" class="input mono" placeholder="628123456789"></div>'
                    + '  <div class="field"><label class="label" for="wa_msg">Pesan pembuka</label><textarea id="wa_msg" class="textarea" rows="2" placeholder="Assalamualaikum, saya ingin memesan..."></textarea></div>'
                    + '  <button type="button" class="btn btn-primary" style="width:100%;" onclick="applyWaToButton()">Pasang ke Tombol (Hijau WA AA)</button>'
                    + '</div>';
            } else if (el.type === 'image') {
                html += '<div class="field"><label class="label" for="insp_img">URL Gambar</label>'
                    + '<input type="url" id="insp_img" class="input mono" value="' + esc(el.content) + '" placeholder="https://..."></div>'
                    + '<div class="field"><label class="label" for="insp_alt">Teks Alternatif (Alt)</label>'
                    + '<input type="text" id="insp_alt" class="input" value="' + esc(el.styles.alt_text || '') + '" placeholder="Deskripsi singkat gambar"></div>';
            } else if (el.type === 'youtube') {
                html += '<div class="field"><label class="label" for="insp_yt">ID atau URL Video YouTube</label>'
                    + '<input type="text" id="insp_yt" class="input mono" value="' + esc(el.content) + '" placeholder="Contoh: dQw4w9WgXcQ">'
                    + '<span class="help-text">Tempel ID 11 karakter atau URL lengkap YouTube.</span></div>';
            } else if (el.type === 'divider') {
                html += '<div class="field"><label class="label" for="insp_thick">Ketebalan Garis (px)</label>'
                    + '<input type="number" id="insp_thick" class="input" min="1" max="12" value="' + esc(el.styles.thickness || 2) + '"></div>'
                    + '<div class="field"><label class="label" for="insp_dstyle">Gaya Garis</label>'
                    + '<select id="insp_dstyle" class="select">'
                    + ['solid', 'dashed', 'dotted'].map(function (s) {
                        return '<option value="' + s + '"' + ((el.styles.divider_style || 'solid') === s ? ' selected' : '') + '>' + s + '</option>';
                    }).join('')
                    + '</select></div>';
            } else if (el.type === 'form') {
                let f = {};
                try { f = el.content ? JSON.parse(el.content) : {}; } catch (e) { f = {}; }
                html += '<div class="field"><label class="label" for="insp_f_pid">ID Produk PixelCRM (Rp 0)</label>'
                    + '<input type="number" id="insp_f_pid" class="input mono" value="' + esc(f.produk_id || '') + '" placeholder="Contoh: 30"></div>'
                    + '<div class="field"><label class="label" for="insp_f_btn">Teks Tombol Submit</label>'
                    + '<input type="text" id="insp_f_btn" class="input" value="' + esc(f.btn_text || 'Dapatkan Panduan Gratis') + '"></div>'
                    + '<div class="field"><label class="label" for="insp_f_act">Action Endpoint (Opsional)</label>'
                    + '<input type="url" id="insp_f_act" class="input mono" value="' + esc(f.action_url || '') + '" placeholder="https://app.edumuslim.my.id/pixelcrm/co-free.php"></div>';
            } else if (el.type === 'faq') {
                let faqs = [];
                try { faqs = el.content ? JSON.parse(el.content) : []; } catch (e) { faqs = []; }
                if (!Array.isArray(faqs)) faqs = [];
                html += '<div id="faqEditorList" style="display:flex;flex-direction:column;gap:12px;margin-bottom:12px;">'
                    + faqs.map(function (item, fi) {
                        return '<div style="padding:12px;border:1px solid var(--border);border-radius:8px;background:var(--bg);">'
                            + '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">'
                            + '  <strong style="font-size:12px;">FAQ #' + (fi + 1) + '</strong>'
                            + '  <button type="button" class="btn btn-danger-soft" style="min-height:34px;padding:4px 10px;font-size:12px;" onclick="removeFaqRow(' + fi + ')">Hapus</button>'
                            + '</div>'
                            + '<input type="text" class="input faq-q-in" style="margin-bottom:8px;" placeholder="Pertanyaan" value="' + esc(item.q || '') + '">'
                            + '<textarea class="textarea faq-a-in" rows="2" placeholder="Jawaban">' + esc(item.a || '') + '</textarea>'
                            + '</div>';
                    }).join('')
                    + '</div>'
                    + '<button type="button" class="btn btn-secondary" style="width:100%;" onclick="addFaqRow()"><span class="material-symbols-outlined" aria-hidden="true">add</span><span>Tambah Baris FAQ</span></button>';
            } else if (el.type === 'html') {
                html += '<div class="field"><label class="label" for="insp_html">Kode Custom HTML</label>'
                    + '<textarea id="insp_html" class="textarea mono" rows="10" style="background:#0f172a;color:#f1f5f9;">' + esc(el.content) + '</textarea></div>';
            } else {
                html += '<div class="banner banner-info" style="margin-top:8px;"><div class="banner-content"><span class="material-symbols-outlined" aria-hidden="true">edit_note</span><span>Ketik dan format teks langsung pada kotak di Canvas.</span></div></div>';
            }

            box.innerHTML = html;
            bindInspectorInputs(el);
        }

        function refreshSelectedCardPreview() {
            if (selectedIdx < 0) return;
            const el = STATE.elements[selectedIdx];
            const card = document.querySelector('.canvas-el[data-idx="' + selectedIdx + '"]');
            if (!card) return;
            if (el.type !== 'button') {
                card.style.background = el.styles.bg_color || '#ffffff';
                card.style.color = el.styles.text_color || '#0f172a';
            }
            if (el.type !== 'header' && el.type !== 'paragraph') {
                card.querySelector('.el-body').innerHTML = renderElementBody(el, selectedIdx);
            }
        }

        function bindInspectorInputs(el) {
            const bgIn = document.getElementById('insp_bg');
            const txIn = document.getElementById('insp_tx');

            bgIn.addEventListener('input', function () {
                el.styles.bg_color = bgIn.value;
                document.getElementById('insp_bg_hex').value = bgIn.value;
                markDirty();
                refreshSelectedCardPreview();
            });
            txIn.addEventListener('input', function () {
                el.styles.text_color = txIn.value;
                document.getElementById('insp_tx_hex').value = txIn.value;
                markDirty();
                refreshSelectedCardPreview();
            });

            if (el.type === 'button') {
                document.getElementById('insp_btn_text').addEventListener('input', function (e) {
                    el.content = e.target.value;
                    markDirty();
                    refreshSelectedCardPreview();
                });
                document.getElementById('insp_btn_link').addEventListener('input', function (e) {
                    el.styles.link = e.target.value;
                    markDirty();
                });
            } else if (el.type === 'image') {
                document.getElementById('insp_img').addEventListener('input', function (e) {
                    el.content = e.target.value.trim();
                    markDirty();
                    refreshSelectedCardPreview();
                });
                document.getElementById('insp_alt').addEventListener('input', function (e) {
                    el.styles.alt_text = e.target.value;
                    markDirty();
                });
            } else if (el.type === 'youtube') {
                document.getElementById('insp_yt').addEventListener('input', function (e) {
                    let v = e.target.value.trim();
                    const m = v.match(/(?:v=|youtu\.be\/|embed\/)([a-zA-Z0-9_-]{11})/);
                    if (m) v = m[1];
                    el.content = v;
                    markDirty();
                    refreshSelectedCardPreview();
                });
            } else if (el.type === 'divider') {
                document.getElementById('insp_thick').addEventListener('input', function (e) {
                    el.styles.thickness = e.target.value;
                    markDirty();
                    refreshSelectedCardPreview();
                });
                document.getElementById('insp_dstyle').addEventListener('change', function (e) {
                    el.styles.divider_style = e.target.value;
                    markDirty();
                    refreshSelectedCardPreview();
                });
            } else if (el.type === 'form') {
                const syncForm = function () {
                    el.content = JSON.stringify({
                        produk_id: document.getElementById('insp_f_pid').value.trim(),
                        btn_text: document.getElementById('insp_f_btn').value.trim() || 'Dapatkan Panduan Gratis',
                        action_url: document.getElementById('insp_f_act').value.trim()
                    });
                    markDirty();
                    refreshSelectedCardPreview();
                };
                ['insp_f_pid', 'insp_f_btn', 'insp_f_act'].forEach(function (id) {
                    document.getElementById(id).addEventListener('input', syncForm);
                });
            } else if (el.type === 'faq') {
                document.querySelectorAll('.faq-q-in, .faq-a-in').forEach(function (inp) {
                    inp.addEventListener('input', syncFaqFromDOM);
                });
            } else if (el.type === 'html') {
                document.getElementById('insp_html').addEventListener('input', function (e) {
                    el.content = e.target.value;
                    markDirty();
                    refreshSelectedCardPreview();
                });
            }
        }

        function syncFaqFromDOM() {
            if (selectedIdx < 0) return;
            const qs = document.querySelectorAll('#faqEditorList .faq-q-in');
            const as = document.querySelectorAll('#faqEditorList .faq-a-in');
            const rows = [];
            qs.forEach(function (qEl, i) {
                rows.push({ q: qEl.value, a: as[i] ? as[i].value : '' });
            });
            STATE.elements[selectedIdx].content = JSON.stringify(rows);
            markDirty();
            refreshSelectedCardPreview();
        }

        function addFaqRow() {
            if (selectedIdx < 0) return;
            let faqs = [];
            try { faqs = JSON.parse(STATE.elements[selectedIdx].content || '[]'); } catch (e) { faqs = []; }
            if (!Array.isArray(faqs)) faqs = [];
            faqs.push({ q: '', a: '' });
            STATE.elements[selectedIdx].content = JSON.stringify(faqs);
            markDirty();
            renderInspector();
            refreshSelectedCardPreview();
        }

        function removeFaqRow(i) {
            if (selectedIdx < 0) return;
            let faqs = [];
            try { faqs = JSON.parse(STATE.elements[selectedIdx].content || '[]'); } catch (e) { faqs = []; }
            faqs.splice(i, 1);
            STATE.elements[selectedIdx].content = JSON.stringify(faqs);
            markDirty();
            renderInspector();
            refreshSelectedCardPreview();
        }

        function applyWaToButton() {
            if (selectedIdx < 0) return;
            let phone = document.getElementById('wa_num').value.replace(/\D/g, '');
            if (!phone) {
                showToast('Masukkan nomor WhatsApp terlebih dahulu.', false);
                document.getElementById('wa_num').focus();
                return;
            }
            if (phone.startsWith('0')) phone = '62' + phone.slice(1);
            const msg = encodeURIComponent(document.getElementById('wa_msg').value.trim());
            const url = 'https://api.whatsapp.com/send?phone=' + phone + (msg ? '&text=' + msg : '');

            const el = STATE.elements[selectedIdx];
            el.styles.link = url;
            el.styles.bg_color = '#075e54'; // WCAG AAA 7.67:1 with white
            el.styles.text_color = '#ffffff';
            markDirty();
            renderInspector();
            refreshSelectedCardPreview();
            showToast('Tautan WhatsApp berhasil dipasang ke tombol.', true);
        }

        function addNewElement(type) {
            if (STATE.settings.is_pure_html) return;
            const defaults = {
                header: { content: '<h2>Judul Bagian Baru</h2>', styles: { bg_color: '#ffffff', text_color: '#0f172a' } },
                paragraph: { content: '<p>Tulis penjelasan produk Anda di sini.</p>', styles: { bg_color: '#ffffff', text_color: '#0f172a' } },
                button: { content: 'Pesan Sekarang', styles: { bg_color: '#2563eb', text_color: '#ffffff', link: '#' } },
                image: { content: '', styles: { bg_color: '#ffffff', text_color: '#0f172a', alt_text: '' } },
                youtube: { content: '', styles: { bg_color: '#ffffff', text_color: '#0f172a' } },
                form: { content: JSON.stringify({ produk_id: '', btn_text: 'Dapatkan Panduan Gratis', action_url: '' }), styles: { bg_color: '#ffffff', text_color: '#0f172a' } },
                faq: { content: JSON.stringify([{ q: 'Bagaimana cara mengakses produk?', a: 'Akses dikirim otomatis setelah pemesanan selesai.' }]), styles: { bg_color: '#ffffff', text_color: '#0f172a' } },
                divider: { content: '', styles: { bg_color: '#ffffff', text_color: '#cbd5e1', thickness: 2, divider_style: 'solid' } },
                html: { content: '', styles: { bg_color: '#ffffff', text_color: '#0f172a' } }
            };
            const tpl = defaults[type] || { content: '', styles: {} };
            STATE.elements.push({
                type: type,
                content: tpl.content,
                styles: Object.assign({}, tpl.styles)
            });
            selectedIdx = STATE.elements.length - 1;
            markDirty();
            renderCanvas();
            renderInspector();
            closeMobileDrawers();
        }

        function moveEl(idx, delta) {
            const target = idx + delta;
            if (target < 0 || target >= STATE.elements.length) return;
            const tmp = STATE.elements[idx];
            STATE.elements[idx] = STATE.elements[target];
            STATE.elements[target] = tmp;
            selectedIdx = target;
            markDirty();
            renderCanvas();
            renderInspector();
        }

        function duplicateEl(idx) {
            const orig = STATE.elements[idx];
            if (!orig) return;
            const copy = JSON.parse(JSON.stringify(orig));
            STATE.elements.splice(idx + 1, 0, copy);
            selectedIdx = idx + 1;
            markDirty();
            renderCanvas();
            renderInspector();
        }

        function removeEl(idx) {
            if (!confirm('Hapus elemen #' + (idx + 1) + ' ini?')) return;
            STATE.elements.splice(idx, 1);
            if (selectedIdx === idx) selectedIdx = -1;
            else if (selectedIdx > idx) selectedIdx--;
            markDirty();
            renderCanvas();
            renderInspector();
        }

        // Settings Accordion & Mobile Drawers
        function toggleSettingsDrawer(fromDock) {
            if (fromDock) closeMobileDrawers();
            const drawer = document.getElementById('settingsDrawer');
            const btn = document.getElementById('settingsBarBtn');
            const chev = document.getElementById('settingsChevron');
            const open = drawer.classList.toggle('is-open');
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            chev.textContent = open ? 'expand_less' : 'expand_more';
        }

        function openMobileDrawer(side) {
            const left = document.getElementById('leftPane');
            const right = document.getElementById('rightPane');
            const scrim = document.getElementById('drawerScrim');
            const isAlreadyOpen = (side === 'left' && left.classList.contains('is-open'))
                || (side === 'right' && right.classList.contains('is-open'));

            left.classList.remove('is-open');
            right.classList.remove('is-open');
            scrim.classList.remove('is-open');

            if (!isAlreadyOpen) {
                (side === 'left' ? left : right).classList.add('is-open');
                scrim.classList.add('is-open');
            }
        }

        function closeMobileDrawers() {
            document.getElementById('leftPane').classList.remove('is-open');
            document.getElementById('rightPane').classList.remove('is-open');
            document.getElementById('drawerScrim').classList.remove('is-open');
        }

        async function saveCurrentPage() {
            if (isSaving) return;
            syncSettingsFromDOM();

            if (!STATE.settings.title) {
                const drawer = document.getElementById('settingsDrawer');
                if (!drawer.classList.contains('is-open')) toggleSettingsDrawer();
                document.getElementById('set_title').focus();
                showToast('Judul halaman wajib diisi sebelum menyimpan.', false);
                return;
            }

            isSaving = true;
            const btn = document.getElementById('savePageBtn');
            const lbl = document.getElementById('saveBtnLabel');
            btn.disabled = true;
            lbl.textContent = 'Menyimpan...';

            try {
                const res = await fetch('../actions/save_page.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-Token': STATE.csrf_token
                    },
                    body: JSON.stringify({
                        csrf_token: STATE.csrf_token,
                        page_id: STATE.page_id,
                        settings: STATE.settings,
                        elements: STATE.elements
                    })
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    throw new Error(data.message || 'Gagal menyimpan halaman.');
                }

                STATE.page_id = data.page_id;
                STATE.settings.slug = data.slug;
                document.getElementById('set_slug').value = data.slug;
                document.getElementById('headerPageTitle').textContent = STATE.settings.title;
                document.title = 'Editor - ' + STATE.settings.title;

                const previewLink = document.getElementById('previewNavLink');
                const exportLink = document.getElementById('exportNavLink');
                previewLink.href = 'preview.php?id=' + data.page_id;
                exportLink.href = 'export_html.php?id=' + data.page_id;
                previewLink.style.display = 'inline-flex';
                exportLink.style.display = 'inline-flex';

                history.replaceState(null, '', 'builder.php?id=' + data.page_id);
                clearDirty();
                showToast('Halaman berhasil disimpan.', true);
            } catch (err) {
                showToast(err.message || 'Terjadi gangguan jaringan saat menyimpan.', false);
            } finally {
                isSaving = false;
                btn.disabled = false;
                lbl.textContent = 'Simpan';
            }
        }

        // Event Listeners
        document.querySelectorAll('.palette-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                addNewElement(btn.dataset.addType);
            });
        });

        ['set_title', 'set_slug', 'set_project', 'set_status', 'set_pixel', 'set_event', 'set_sched_status', 'set_sched_time', 'pureHtmlTextarea'].forEach(function (id) {
            document.getElementById(id).addEventListener('input', function () {
                if (id === 'set_title') {
                    document.getElementById('headerPageTitle').textContent = this.value.trim() || 'Halaman Baru';
                }
                markDirty();
            });
        });

        document.getElementById('set_pure_html').addEventListener('change', function () {
            STATE.settings.is_pure_html = this.checked ? 1 : 0;
            applyPureHtmlMode(this.checked);
            markDirty();
        });

        Sortable.create(document.getElementById('canvasList'), {
            animation: 180,
            handle: '.drag-handle',
            ghostClass: 'sortable-ghost',
            onEnd: function (evt) {
                if (evt.oldIndex === evt.newIndex) return;
                const moved = STATE.elements.splice(evt.oldIndex, 1)[0];
                STATE.elements.splice(evt.newIndex, 0, moved);
                selectedIdx = evt.newIndex;
                markDirty();
                renderCanvas();
                renderInspector();
            }
        });

        document.addEventListener('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
                e.preventDefault();
                saveCurrentPage();
            } else if (e.key === 'Escape') {
                closeMobileDrawers();
            }
        });

        window.addEventListener('beforeunload', function (e) {
            if (isDirty) {
                e.preventDefault();
                e.returnValue = '';
            }
        });

        hydrateSettingsForm();
        renderCanvas();
    </script>
</body>
</html>
