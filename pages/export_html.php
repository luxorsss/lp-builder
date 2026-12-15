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
    exit('Halaman tidak ditemukan atau bukan milik Anda.');
}

$elements = [];
if (empty($page['is_pure_html'])) {
    $stmt = $pdo->prepare("SELECT * FROM page_elements WHERE page_id = ? ORDER BY order_position ASC");
    $stmt->execute([$page_id]);
    $elements = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$pix = resolveTrackingConfig($page);
$full_html = renderLandingPageHTML($page, $elements, $pix, ['mode' => 'export']);

if (isset($_GET['download'])) {
    header('Content-Type: text/html; charset=UTF-8');
    header('Content-Disposition: attachment; filename="landing-page-' . preg_replace('/[^a-zA-Z0-9_-]/', '-', (string)$page['slug']) . '.html"');
    echo $full_html;
    exit;
}

if (isset($_GET['raw'])) {
    header('Content-Type: text/plain; charset=UTF-8');
    echo $full_html;
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Export HTML - <?= htmlspecialchars((string)$page['title'], ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Material+Symbols+Outlined:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/admin.css">
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <div style="display:flex;align-items:center;gap:10px;">
                <a href="builder.php?id=<?= $page_id ?>" class="btn btn-ghost btn-icon" title="Kembali ke Editor" aria-label="Kembali ke Editor">
                    <span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>
                </a>
                <span style="font-size:16px;font-weight:700;">Export HTML Mandiri</span>
            </div>
            <a href="preview.php?id=<?= $page_id ?>" target="_blank" rel="noopener" class="btn btn-secondary">
                <span class="material-symbols-outlined" aria-hidden="true">visibility</span>
                <span>Pratinjau</span>
            </a>
        </div>
    </header>

    <div id="toastStack" class="toast-stack" aria-live="polite"></div>

    <main class="container container-narrow">
        <div class="page-head">
            <div>
                <h1 class="page-title"><?= htmlspecialchars((string)$page['title'], ENT_QUOTES, 'UTF-8') ?></h1>
                <p class="page-subtitle">Unduh atau salin file HTML mandiri lengkap dengan Meta Pixel, Clarity, dan pelacakan parameter iklan (<code>fbclid</code>, <code>lead_id</code>, <code>utm_*</code>).</p>
            </div>
            <span class="badge <?= ($page['status'] ?? '') === 'published' ? 'badge-published' : 'badge-draft' ?>">
                <?= ($page['status'] ?? '') === 'published' ? 'Status: Aktif (Pixel Disertakan)' : 'Status: Draft (Pixel Belum Disertakan)' ?>
            </span>
        </div>

        <?php if (($page['status'] ?? '') !== 'published'): ?>
            <div class="banner banner-info">
                <div class="banner-content">
                    <span class="material-symbols-outlined" aria-hidden="true">info</span>
                    <span>Halaman ini masih berstatus <strong>Draft</strong>. Ubah status menjadi <strong>Aktif</strong> di editor jika ingin script Meta Pixel & Clarity ikut disertakan dalam hasil export.</span>
                </div>
            </div>
        <?php endif; ?>

        <div class="grid-2" style="margin-bottom:20px;">
            <div class="card" style="padding:20px;display:flex;flex-direction:column;justify-content:space-between;gap:16px;">
                <div>
                    <h2 style="margin:0 0 6px;font-size:16px;font-weight:700;">Unduh File .html</h2>
                    <p style="margin:0;font-size:13px;color:var(--ink-muted);">Simpan sebagai satu file HTML utuh yang siap diunggah ke cPanel atau server statis mana pun.</p>
                </div>
                <a href="export_html.php?id=<?= $page_id ?>&download=1" class="btn btn-primary" style="width:100%;">
                    <span class="material-symbols-outlined" aria-hidden="true">download</span>
                    <span>Download File HTML</span>
                </a>
            </div>

            <div class="card" style="padding:20px;display:flex;flex-direction:column;justify-content:space-between;gap:16px;">
                <div>
                    <h2 style="margin:0 0 6px;font-size:16px;font-weight:700;">Salin Kode Sumber</h2>
                    <p style="margin:0;font-size:13px;color:var(--ink-muted);">Salin seluruh dokumen HTML ke clipboard untuk ditempelkan ke platform lain tanpa membocorkan token rahasia CAPI.</p>
                </div>
                <button type="button" id="copyHtmlBtn" class="btn btn-secondary" style="width:100%;" onclick="copyFullHTML(this)">
                    <span class="material-symbols-outlined" aria-hidden="true">content_copy</span>
                    <span>Salin ke Clipboard</span>
                </button>
            </div>
        </div>

        <div class="code-box">
            <div class="code-box-head">
                <span style="font-weight:600;">Ringkasan Kode Sumber</span>
                <span class="mono"><?= number_format(strlen($full_html)) ?> byte</span>
            </div>
            <pre class="code-pre mono"><?= htmlspecialchars(substr($full_html, 0, 2000), ENT_QUOTES, 'UTF-8') . (strlen($full_html) > 2000 ? "\n\n... [Dipangkas untuk pratinjau, total " . number_format(strlen($full_html)) . " byte]" : '') ?></pre>
        </div>
    </main>

    <script>
        function showToast(message, isSuccess) {
            const stack = document.getElementById('toastStack');
            const el = document.createElement('div');
            el.className = 'toast ' + (isSuccess ? 'toast-success' : 'toast-error');
            el.innerHTML = '<span class="material-symbols-outlined" aria-hidden="true">' + (isSuccess ? 'check_circle' : 'error') + '</span>'
                + '<span>' + message + '</span>';
            stack.appendChild(el);
            requestAnimationFrame(function () {
                el.classList.add('is-visible');
            });
            setTimeout(function () {
                el.classList.remove('is-visible');
                setTimeout(function () { el.remove(); }, 200);
            }, 3500);
        }

        function copyFullHTML(btn) {
            const prev = btn.innerHTML;
            btn.disabled = true;
            btn.textContent = 'Menyalin...';

            fetch('export_html.php?id=<?= $page_id ?>&raw=1')
                .then(function (r) { return r.text(); })
                .then(function (txt) { return navigator.clipboard.writeText(txt); })
                .then(function () {
                    showToast('Seluruh kode HTML berhasil disalin.', true);
                })
                .catch(function () {
                    showToast('Gagal menyalin ke clipboard.', false);
                })
                .finally(function () {
                    btn.innerHTML = prev;
                    btn.disabled = false;
                });
        }
    </script>
</body>
</html>
