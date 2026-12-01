<?php
session_start();

require_once '../config/koneksi.php';
require_once '../config/log_aktivitas.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'petugas') {
    header("Location: ../auth/login.php");
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$user_id = (int) $_SESSION['user_id'];

$pesan = '';
$error = '';

function e($value) {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrf_token = $_POST['csrf_token'] ?? '';

    if (empty($csrf_token) || !hash_equals($_SESSION['csrf_token'], $csrf_token)) {

        $error = "Permintaan tidak valid. Silakan coba lagi.";

    } else {

        $password_lama       = $_POST['password_lama'] ?? '';
        $password_baru       = $_POST['password_baru'] ?? '';
        $konfirmasi_password = $_POST['konfirmasi_password'] ?? '';

        if ($password_lama === '' || $password_baru === '' || $konfirmasi_password === '') {

            $error = "Semua field password wajib diisi.";

        } elseif (strlen($password_baru) < 8) {

            $error = "Password baru minimal 8 karakter.";

        } elseif ($password_baru !== $konfirmasi_password) {

            $error = "Konfirmasi password tidak sama.";

        } elseif ($password_baru === $password_lama) {

            $error = "Password baru harus berbeda dari password lama.";

        } else {

            $stmt = mysqli_prepare(
                $conn,
                "SELECT password
                 FROM users
                 WHERE id = ? AND role = 'petugas'
                 LIMIT 1"
            );

            if (!$stmt) {

                $error = "Terjadi kesalahan saat mengambil data akun.";

            } else {

                mysqli_stmt_bind_param($stmt, "i", $user_id);
                mysqli_stmt_execute($stmt);

                $petugas = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

                mysqli_stmt_close($stmt);

                if (!$petugas) {

                    $error = "Data akun petugas tidak ditemukan.";

                } elseif (!password_verify($password_lama, $petugas['password'])) {

                    $error = "Password lama yang Anda masukkan salah.";

                } else {

                    $password_hash = password_hash($password_baru, PASSWORD_DEFAULT);

                    $stmt_update = mysqli_prepare(
                        $conn,
                        "UPDATE users
                         SET password = ?
                         WHERE id = ? AND role = 'petugas'"
                    );

                    if (!$stmt_update) {

                        $error = "Password gagal diperbarui.";

                    } else {

                        mysqli_stmt_bind_param($stmt_update, "si", $password_hash, $user_id);

                        if (mysqli_stmt_execute($stmt_update)) {

                            catatAktivitas(
                                $conn,
                                'Ubah Password',
                                'Petugas mengubah password akun sendiri.'
                            );

                            $pesan = "Password berhasil diperbarui.";

                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                        } else {

                            $error = "Password gagal diperbarui.";

                        }

                        mysqli_stmt_close($stmt_update);
                    }
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <link rel="icon" type="image/png" href="../assets/images/logo-kopling-berjaya.png">

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Ubah Password - Bank Sampah Digital</title>

    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/petugas.css">

</head>

<body>

<!-- OVERLAY SIDEBAR -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>


<!-- SIDEBAR PETUGAS -->
<aside class="admin-sidebar" id="adminSidebar">

    <div class="sidebar-brand">

        <div class="sidebar-brand-top">

            <div class="sidebar-logo">
                <img src="../assets/images/logo-tps3r.png" alt="Logo TPS 3R">
            </div>

            <div>
                <h2>Bank Sampah TPS 3R Kopling Berjaya</h2>
                <p>TPS 3R KELURAHAN PULAU KAROMAH</p>
            </div>

        </div>

    </div>

    <nav class="sidebar-nav">

        <div class="sidebar-section-title">Utama</div>

        <a href="dashboard.php" class="sidebar-link">
            <span class="sidebar-icon">🏠</span>
            <span>Dashboard</span>
        </a>

        <div class="sidebar-section-title">Pengelolaan</div>

        <a href="setoran.php" class="sidebar-link">
            <span class="sidebar-icon">📦</span>
            <span>Data Setoran</span>
        </a>

        <a href="notifikasi.php" class="sidebar-link">
            <span class="sidebar-icon">🔔</span>
            <span>Notifikasi</span>
        </a>

        <div class="sidebar-section-title">Akun</div>

        <a href="profil.php" class="sidebar-link active">
            <span class="sidebar-icon">⚙️</span>
            <span>Profil</span>
        </a>

        <a href="../auth/logout.php" class="sidebar-link">
            <span class="sidebar-icon">🚪</span>
            <span>Logout</span>
        </a>

    </nav>

</aside>


<!-- KONTEN UTAMA -->
<main class="admin-main">

    <div class="admin-content">

        <!-- HEADER (hanya hamburger di HP) -->
        <div class="petugas-header">

            <div class="petugas-heading-left">
                <h1>Ubah Password</h1>
                <p>Perbarui password akun petugas untuk menjaga keamanan akun.</p>
            </div>

            <button
                type="button"
                class="mobile-menu-button"
                id="mobileMenuButton"
                aria-label="Buka menu"
            >
                ☰
            </button>

        </div>


        <div class="pw-layout">


            <?php if ($pesan !== ''): ?>
                <div class="pw-alert sukses">
                    <?= e($pesan); ?>
                </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="pw-alert gagal">
                    <?= e($error); ?>
                </div>
            <?php endif; ?>


            <!-- FORM UBAH PASSWORD -->
            <section class="petugas-setoran-section">

                <div class="petugas-section-heading">
                    <h2>Keamanan Akun</h2>
                    <p>Masukkan password lama, lalu tentukan password baru Anda.</p>
                </div>

                <div class="pw-info">
                    Password baru minimal <strong>8 karakter</strong>
                    dan harus berbeda dari password lama.
                </div>

                <form method="POST">

                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']); ?>">

                    <div class="pw-group">
                        <label for="password_lama">Password Lama</label>
                        <input
                            type="password"
                            id="password_lama"
                            name="password_lama"
                            autocomplete="current-password"
                            required
                        >
                    </div>

                    <div class="pw-group">
                        <label for="password_baru">Password Baru</label>
                        <input
                            type="password"
                            id="password_baru"
                            name="password_baru"
                            minlength="8"
                            autocomplete="new-password"
                            required
                        >
                    </div>

                    <div class="pw-group">
                        <label for="konfirmasi_password">Konfirmasi Password Baru</label>
                        <input
                            type="password"
                            id="konfirmasi_password"
                            name="konfirmasi_password"
                            minlength="8"
                            autocomplete="new-password"
                            required
                        >
                    </div>


<div class="pw-actions">

    <a href="profil.php" class="pw-btn pw-btn-kembali">
        Kembali ke Profil
    </a>

    <a href="profil.php" class="pw-btn pw-btn-batal">
        Batal
    </a>

    <button type="submit" class="pw-btn pw-btn-simpan">
        Simpan Password
    </button>

</div>


                </form>

            </section>

        </div>

    </div>

</main>


<!-- JAVASCRIPT SIDEBAR -->
<script>

document.addEventListener('DOMContentLoaded', function () {

    const menuButton = document.getElementById('mobileMenuButton');
    const sidebar = document.getElementById('adminSidebar');
    const overlay = document.getElementById('sidebarOverlay');

    if (!menuButton || !sidebar || !overlay) {
        return;
    }

    function openSidebar() {
        sidebar.classList.add('open');
        overlay.classList.add('show');
    }

    function closeSidebar() {
        sidebar.classList.remove('open');
        overlay.classList.remove('show');
    }

    menuButton.addEventListener('click', function () {
        if (sidebar.classList.contains('open')) {
            closeSidebar();
        } else {
            openSidebar();
        }
    });

    overlay.addEventListener('click', closeSidebar);

    sidebar.querySelectorAll('a').forEach(function (link) {
        link.addEventListener('click', closeSidebar);
    });

    window.addEventListener('resize', function () {
        if (window.innerWidth > 800) {
            closeSidebar();
        }
    });

});

</script>

</body>
</html>