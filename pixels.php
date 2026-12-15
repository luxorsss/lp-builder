<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';

requireLogin();
$user = getCurrentUser($pdo);
$userId = (int)$user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_pixel_id'])) {
    requireCsrf();
    $deleteId = (int)$_POST['delete_pixel_id'];
    $stmt = $pdo->prepare("DELETE FROM pixel_profiles WHERE id = ? AND user_id = ?");
    $stmt->execute([$deleteId, $userId]);
    $pdo->prepare("UPDATE landing_pages SET pixel_profile_id = NULL WHERE pixel_profile_id = ? AND user_id = ?")->execute([$deleteId, $userId]);
    header('Location: pixels.php?msg=deleted');
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM pixel_profiles WHERE user_id = ? ORDER BY created_at DESC");
$stmt->execute([$userId]);
$pixels = $stmt->fetchAll(PDO::FETCH_ASSOC);

$msgMap = [
    'saved' => ['type' => 'success', 'text' => 'Profil tracking berhasil disimpan.'],
    'deleted' => ['type' => 'success', 'text' => 'Profil tracking berhasil dihapus.'],
    'invalid' => ['type' => 'error', 'text' => 'Nama identitas dan Meta Pixel ID wajib diisi.'],
];
$flash = $msgMap[$_GET['msg'] ?? ''] ?? null;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Tracking - LP Builder Pro</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Material+Symbols+Outlined:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/admin.css">
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <div style="display:flex;align-items:center;gap:10px;">
                <a href="index.php" class="btn btn-ghost btn-icon" aria-label="Kembali ke Dashboard" title="Kembali ke Dashboard">
                    <span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>
                </a>
                <span style="font-size:16px;font-weight:700;">Manajemen Tracking</span>
            </div>
        </div>
    </header>

    <main class="container container-narrow">
        <?php if ($flash): ?>
            <div class="banner banner-<?= $flash['type'] ?>" role="status">
                <div class="banner-content">
                    <span class="material-symbols-outlined" aria-hidden="true"><?= $flash['type'] === 'error' ? 'error' : 'check_circle' ?></span>
                    <span><?= htmlspecialchars($flash['text'], ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <a href="pixels.php" class="btn btn-ghost btn-icon" aria-label="Tutup pesan">
                    <span class="material-symbols-outlined" aria-hidden="true">close</span>
                </a>
            </div>
        <?php endif; ?>

        <div class="page-head">
            <div>
                <h1 class="page-title">Profil Tracking</h1>
                <p class="page-subtitle">Simpan pasangan Meta Pixel, Conversions API (CAPI), dan Microsoft Clarity untuk dipakai ulang di landing page.</p>
            </div>
            <button type="button" class="btn btn-primary" onclick="openCreatePixel()">
                <span class="material-symbols-outlined" aria-hidden="true">add</span>
                <span>Tambah Profil</span>
            </button>
        </div>

        <?php if (empty($pixels)): ?>
            <div class="card empty-box">
                <div class="empty-icon">
                    <span class="material-symbols-outlined" style="font-size:26px;" aria-hidden="true">analytics</span>
                </div>
                <h2 class="empty-title">Belum ada profil tracking</h2>
                <p class="empty-desc">Tambahkan Meta Pixel ID beserta CAPI Token agar halaman bisa mengirim sinyal browser dan server sekaligus.</p>
                <button type="button" class="btn btn-primary" onclick="openCreatePixel()">
                    <span class="material-symbols-outlined" aria-hidden="true">add</span>
                    <span>Tambah Profil Pertama</span>
                </button>
            </div>
        <?php else: ?>
            <div class="card">
                <?php foreach ($pixels as $px):
                    $jsonPayload = htmlspecialchars(json_encode([
                        'id' => (int)$px['id'],
                        'name' => (string)($px['name'] ?? ''),
                        'pixel_id' => (string)($px['pixel_id'] ?? ''),
                        'capi_token' => (string)($px['capi_token'] ?? ''),
                        'capi_endpoint' => (string)($px['capi_endpoint'] ?? ''),
                        'clarity_project_id' => (string)($px['clarity_project_id'] ?? ''),
                    ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                ?>
                    <div class="list-row">
                        <div class="row-main">
                            <div class="row-icon" aria-hidden="true">
                                <span class="material-symbols-outlined">analytics</span>
                            </div>
                            <div class="row-body">
                                <h2 class="row-title"><?= htmlspecialchars((string)$px['name'], ENT_QUOTES, 'UTF-8') ?></h2>
                                <div class="row-meta" style="margin-top:6px;">
                                    <span class="badge badge-draft mono">Pixel: <?= htmlspecialchars((string)$px['pixel_id'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php if (!empty($px['capi_token'])): ?>
                                        <span class="badge badge-published">CAPI Aktif</span>
                                    <?php endif; ?>
                                    <?php if (!empty($px['clarity_project_id'])): ?>
                                        <span class="badge badge-info mono">Clarity: <?= htmlspecialchars((string)$px['clarity_project_id'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="row-actions">
                            <button
                                type="button"
                                class="btn btn-secondary"
                                data-pixel="<?= $jsonPayload ?>"
                                onclick="openEditPixel(this)"
                            >
                                <span class="material-symbols-outlined" aria-hidden="true">edit</span>
                                <span>Edit</span>
                            </button>

                            <form method="POST" style="margin:0;" onsubmit="return confirm('Hapus profil tracking ini?');">
                                <?= csrfField() ?>
                                <input type="hidden" name="delete_pixel_id" value="<?= (int)$px['id'] ?>">
                                <button type="submit" class="btn btn-danger-soft" aria-label="Hapus profil <?= htmlspecialchars((string)$px['name'], ENT_QUOTES, 'UTF-8') ?>">
                                    <span class="material-symbols-outlined" aria-hidden="true">delete</span>
                                    <span>Hapus</span>
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>

    <!-- Modal Tambah / Edit Pixel -->
    <div id="pixelModalBackdrop" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="modalTitle" aria-hidden="true">
        <div class="modal-panel">
            <form action="actions/save_pixel.php" method="POST" style="display:flex;flex-direction:column;flex:1;min-height:0;margin:0;">
                <?= csrfField() ?>
                <input type="hidden" name="pixel_id_internal" id="pixel_id_internal" value="0">

                <div class="modal-head">
                    <h2 class="modal-title" id="modalTitle">Tambah Profil Tracking</h2>
                    <button type="button" class="btn btn-ghost btn-icon" onclick="closePixelModal()" aria-label="Tutup dialog">
                        <span class="material-symbols-outlined" aria-hidden="true">close</span>
                    </button>
                </div>

                <div class="modal-body">
                    <div class="field">
                        <label class="label" for="px_name">Nama Identitas</label>
                        <input type="text" name="name" id="px_name" class="input" placeholder="Contoh: Tracking Buku Islami" required>
                    </div>

                    <div class="field">
                        <label class="label" for="px_val">Meta Pixel ID</label>
                        <input type="text" name="pixel_id" id="px_val" class="input mono" placeholder="Contoh: 300555229246452" required>
                    </div>

                    <div class="field">
                        <label class="label" for="px_token">CAPI Access Token (Opsional)</label>
                        <textarea name="capi_token" id="px_token" rows="3" class="textarea mono" placeholder="EAAB..."></textarea>
                        <span class="help-text">Jika diisi, event ViewContent dan Lead dikirim juga dari sisi server.</span>
                    </div>

                    <div class="field">
                        <label class="label" for="px_endpoint">CAPI Endpoint (Opsional)</label>
                        <input type="url" name="capi_endpoint" id="px_endpoint" class="input mono" placeholder="Otomatis ke graph.facebook.com/v22.0/{PIXEL_ID}/events">
                        <span class="help-text">Biarkan kosong untuk memakai endpoint resmi Meta Graph API secara otomatis.</span>
                    </div>

                    <div class="field">
                        <label class="label" for="px_clarity">Microsoft Clarity Project ID (Opsional)</label>
                        <input type="text" name="clarity_project_id" id="px_clarity" class="input mono" placeholder="Contoh: u9ebbwavns">
                    </div>
                </div>

                <div class="modal-foot">
                    <button type="button" class="btn btn-secondary" onclick="closePixelModal()">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan Profil</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const backdrop = document.getElementById('pixelModalBackdrop');

        function openModalShell() {
            backdrop.classList.add('is-open');
            backdrop.setAttribute('aria-hidden', 'false');
            requestAnimationFrame(function () {
                document.getElementById('px_name').focus();
            });
        }

        function closePixelModal() {
            backdrop.classList.remove('is-open');
            backdrop.setAttribute('aria-hidden', 'true');
        }

        function openCreatePixel() {
            document.getElementById('modalTitle').textContent = 'Tambah Profil Tracking';
            document.getElementById('pixel_id_internal').value = '0';
            document.getElementById('px_name').value = '';
            document.getElementById('px_val').value = '';
            document.getElementById('px_token').value = '';
            document.getElementById('px_endpoint').value = '';
            document.getElementById('px_clarity').value = '';
            openModalShell();
        }

        function openEditPixel(btn) {
            const data = JSON.parse(btn.dataset.pixel);
            document.getElementById('modalTitle').textContent = 'Edit Profil Tracking';
            document.getElementById('pixel_id_internal').value = data.id || 0;
            document.getElementById('px_name').value = data.name || '';
            document.getElementById('px_val').value = data.pixel_id || '';
            document.getElementById('px_token').value = data.capi_token || '';
            document.getElementById('px_endpoint').value = data.capi_endpoint || '';
            document.getElementById('px_clarity').value = data.clarity_project_id || '';
            openModalShell();
        }

        backdrop.addEventListener('click', function (e) {
            if (e.target === backdrop) {
                closePixelModal();
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closePixelModal();
            }
        });
    </script>
</body>
</html>
