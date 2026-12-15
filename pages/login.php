<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';

if (isLoggedIn()) {
    header('Location: ../index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken()) {
        $error = 'Sesi formulir kedaluwarsa, silakan coba lagi.';
    } else {
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        if ($username === '' || $password === '') {
            $error = 'Username/email dan password wajib diisi.';
        } else {
            $stmt = $pdo->prepare("SELECT id, password FROM users WHERE username = ? OR email = ? LIMIT 1");
            $stmt->execute([$username, $username]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && password_verify($password, $user['password'])) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = $user['id'];
                header('Location: ../index.php');
                exit;
            }
            $error = 'Username/email atau password salah.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk - LP Builder Pro</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Material+Symbols+Outlined:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/admin.css">
</head>
<body>
    <main class="auth-shell">
        <div class="auth-card">
            <div style="display:flex;align-items:center;gap:10px;margin-bottom:20px;">
                <span class="brand-mark">LP</span>
                <div>
                    <h1 style="margin:0;font-size:18px;font-weight:700;">LP Builder Pro</h1>
                    <p style="margin:2px 0 0;font-size:13px;color:var(--ink-muted);">Masuk ke ruang kerja internal</p>
                </div>
            </div>

            <?php if ($error !== ''): ?>
                <div class="banner banner-error" role="alert">
                    <div class="banner-content">
                        <span class="material-symbols-outlined" aria-hidden="true">error</span>
                        <span><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                </div>
            <?php endif; ?>

            <form method="POST" id="loginForm">
                <?= csrfField() ?>
                <div class="field">
                    <label class="label" for="username">Username atau Email</label>
                    <input
                        class="input"
                        type="text"
                        id="username"
                        name="username"
                        autocomplete="username"
                        placeholder="Masukkan username atau email"
                        value="<?= htmlspecialchars((string)($_POST['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                        required
                    >
                </div>

                <div class="field">
                    <label class="label" for="password">Password</label>
                    <div class="input-wrap">
                        <input
                            class="input"
                            type="password"
                            id="password"
                            name="password"
                            autocomplete="current-password"
                            placeholder="Masukkan password"
                            style="padding-right:48px;"
                            required
                        >
                        <button
                            type="button"
                            id="togglePassword"
                            class="btn btn-ghost btn-icon input-action"
                            aria-label="Tampilkan password"
                            aria-pressed="false"
                        >
                            <span class="material-symbols-outlined" id="eyeIcon" aria-hidden="true">visibility</span>
                        </button>
                    </div>
                </div>

                <button type="submit" id="loginSubmit" class="btn btn-primary" style="width:100%;margin-top:8px;">
                    <span>Masuk ke Dashboard</span>
                </button>
            </form>
        </div>
    </main>

    <script>
        const toggleBtn = document.getElementById('togglePassword');
        const pwdInput = document.getElementById('password');
        const eyeIcon = document.getElementById('eyeIcon');

        toggleBtn.addEventListener('click', function () {
            const show = pwdInput.type === 'password';
            pwdInput.type = show ? 'text' : 'password';
            eyeIcon.textContent = show ? 'visibility_off' : 'visibility';
            toggleBtn.setAttribute('aria-pressed', show ? 'true' : 'false');
            toggleBtn.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
        });

        document.getElementById('loginForm').addEventListener('submit', function () {
            const btn = document.getElementById('loginSubmit');
            btn.disabled = true;
            btn.textContent = 'Memverifikasi...';
        });
    </script>
</body>
</html>
