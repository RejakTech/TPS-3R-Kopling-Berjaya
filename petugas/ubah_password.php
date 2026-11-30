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

    <style>

        /* ========================================
           DASAR HALAMAN
        ======================================== */

        body {
            margin: 0;
            background: #F4F9FA;
            overflow-x: hidden;
        }

        .admin-main {
            margin-left: 250px;
            width: calc(100% - 250px);
            min-height: 100vh;
            background: #F4F9FA;
            box-sizing: border-box;
        }

        .admin-content {
            width: 100%;
            max-width: none;
            margin: 0;
            padding: 38px 40px;
            box-sizing: border-box;
        }

        /* =========================================================
           SIDEBAR PETUGAS - SAMA DENGAN ADMIN
        ========================================================= */

        .admin-sidebar {
            position: fixed !important;
            left: 0 !important;
            top: 0 !important;
            bottom: 0 !important;

            width: 250px !important;
            min-width: 250px !important;
            max-width: 250px !important;
            height: 100vh !important;

            background: linear-gradient(180deg, #071F33 0%, #0B2D46 100%) !important;
            border-right: none !important;
            z-index: 1000 !important;

            display: flex !important;
            flex-direction: column !important;

            overflow-y: scroll !important;
            overflow-x: hidden !important;
            scrollbar-color: #9fb0ba #ffffff;

            box-sizing: border-box !important;
        }

        .sidebar-brand {
            padding: 24px 22px 20px !important;
            border-bottom: 1px solid rgba(255,255,255,.08) !important;
            flex-shrink: 0;
        }

        .sidebar-brand-top {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .sidebar-logo {
            width: 48px !important;
            height: 48px !important;
            min-width: 48px !important;
            border-radius: 50% !important;
            background: #ffffff !important;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            flex-shrink: 0;
        }

        .sidebar-logo img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            padding: 2px;
        }

        .sidebar-brand h2 {
            margin: 0 !important;
            color: #ffffff !important;
            font-size: 15px !important;
            font-weight: 700;
            line-height: 1.15;
        }

        .sidebar-brand p {
            margin: 5px 0 0 !important;
            color: #8FB3C2 !important;
            font-size: 10px !important;
            line-height: 1.25;
        }

        .sidebar-nav {
            padding: 14px 12px 24px !important;
            box-sizing: border-box;
            flex: 1;
        }

        .sidebar-section-title {
            padding: 0 12px !important;
            margin: 12px 0 8px !important;
            color: #6F98A9 !important;
            font-size: 10px !important;
            font-weight: 800;
            letter-spacing: .09em;
            text-transform: uppercase;
        }

        .sidebar-link {
            display: flex !important;
            align-items: center;
            gap: 12px;
            width: 100%;
            padding: 11px 12px !important;
            margin: 3px 0 !important;
            border-radius: 10px;
            color: #B8CDD7 !important;
            text-decoration: none;
            font-size: 13px !important;
            font-weight: 600;
            box-sizing: border-box;
            transition: .18s ease;
        }

        .sidebar-link:hover {
            background: rgba(24,195,216,.10) !important;
            color: #ffffff !important;
        }

        .sidebar-link.active {
            background: rgba(24,195,216,.14) !important;
            color: #18C3D8 !important;
            box-shadow: inset 3px 0 0 #18C3D8;
        }

        .sidebar-icon {
            width: 22px;
            text-align: center;
            font-size: 16px;
            flex: 0 0 22px;
        }

        @media (min-width: 801px) {

            .admin-sidebar { transform: none !important; }

            .admin-main {
                margin-left: 250px !important;
                width: calc(100% - 250px) !important;
            }

        }

        /* ========================================
           HAMBURGER
        ======================================== */

        .mobile-menu-button {
            display: none;
            width: 43px;
            height: 43px;
            flex: 0 0 43px;
            align-items: center;
            justify-content: center;
            border: none;
            border-radius: 11px;
            background: linear-gradient(110deg, #0B354D, #17B8C8);
            color: #FFFFFF;
            font-size: 23px;
            cursor: pointer;
            box-shadow: 0 4px 12px rgba(11,53,77,.17);
        }

        /* ========================================
           HEADER (tanpa lonceng dan sapaan)
        ======================================== */

        .petugas-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 28px;
        }

        .petugas-heading-left { min-width: 0; }

        .petugas-header h1 {
            margin: 0 0 8px;
            color: #0B4650;
            font-size: 29px;
            font-weight: 700;
            line-height: 1.3;
        }

        .petugas-header p {
            margin: 0;
            color: #718995;
            font-size: 14px;
            line-height: 1.6;
        }

        /* ========================================
           TOMBOL KEMBALI
        ======================================== */

        .pw-back {
            display: inline-flex;
            align-items: center;
            margin-bottom: 20px;
            padding: 11px 18px;
            border-radius: 10px;
            background: linear-gradient(110deg, #0B354D, #159BAE);
            color: #FFFFFF;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            transition: .25s ease;
        }

        .pw-back:hover {
            background: linear-gradient(110deg, #082B40, #117F91);
            color: #FFFFFF;
            transform: translateY(-2px);
        }

        /* ========================================
           ALERT
        ======================================== */

        .pw-alert {
            margin-bottom: 22px;
            padding: 14px 18px;
            border-radius: 12px;
            border: 1px solid transparent;
            font-size: 13px;
            font-weight: 600;
            line-height: 1.6;
        }

        .pw-alert.sukses {
            background: #E2F5F1;
            border-color: #BFE6DE;
            color: #087C72;
        }

        .pw-alert.gagal {
            background: #FCEBEC;
            border-color: #F5C9CC;
            color: #B42318;
        }

        /* ========================================
           FORM
        ======================================== */

        .pw-layout {
            max-width: 720px;
        }

        .petugas-setoran-section {
            background: #FFFFFF;
            border: 1px solid #E2EDF0;
            border-radius: 15px;
            padding: 26px 28px 28px;
            box-shadow: 0 4px 15px rgba(11,53,77,.035);
        }

        .petugas-section-heading { margin-bottom: 20px; }

        .petugas-section-heading h2 {
            margin: 0 0 7px;
            color: #0B4650;
            font-size: 19px;
            font-weight: 700;
        }

        .petugas-section-heading p {
            margin: 0;
            color: #81939B;
            font-size: 12px;
        }

        .pw-info {
            margin-bottom: 22px;
            padding: 14px 18px;
            border-radius: 11px;
            background: #EAF4F6;
            color: #315A69;
            font-size: 12px;
            line-height: 1.7;
        }

        .pw-info strong { color: #0B354D; }

        .pw-group {
            display: flex;
            flex-direction: column;
            gap: 7px;
            margin-bottom: 18px;
        }

        .pw-group label {
            color: #315A69;
            font-size: 12px;
            font-weight: 700;
        }

        .pw-group input {
            width: 100%;
            height: 44px;
            padding: 0 14px;
            border: 1px solid #D5E4E8;
            border-radius: 10px;
            background: #F8FCFD;
            color: #0B354D;
            font-size: 13px;
            font-family: inherit;
            box-sizing: border-box;
            outline: none;
            transition: .2s ease;
        }

        .pw-group input:focus {
            border-color: #17B8C8;
            background: #FFFFFF;
            box-shadow: 0 0 0 3px rgba(23,184,200,.14);
        }

        .pw-actions {
            display: flex;
            justify-content: flex-end;
            gap: 12px;
            margin-top: 26px;
            padding-top: 22px;
            border-top: 1px solid #EDF2F3;
        }

        .pw-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            height: 44px;
            padding: 0 22px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 600;
            font-family: inherit;
            text-decoration: none;
            cursor: pointer;
            box-sizing: border-box;
            transition: .25s ease;
        }

        .pw-btn-batal {
            border: 1px solid #D5E4E8;
            background: #FFFFFF;
            color: #526C78;
        }

        .pw-btn-batal:hover {
            background: #EAF3F6;
            color: #0B354D;
        }

        .pw-btn-simpan {
            border: none;
            background: linear-gradient(110deg, #0B354D, #159BAE);
            color: #FFFFFF;
        }

        .pw-btn-simpan:hover {
            background: linear-gradient(110deg, #082B40, #117F91);
            transform: translateY(-2px);
        }

        /* ========================================
           RESPONSIVE
        ======================================== */

        @media (max-width: 1100px) {
            .admin-content { padding: 30px; }
        }

        @media (max-width: 800px) {

            .admin-sidebar {
                width: 250px !important;
                z-index: 1001 !important;
                transform: translateX(-100%) !important;
                transition: transform .3s ease !important;
            }

            .admin-sidebar.open { transform: translateX(0) !important; }

            .sidebar-overlay.show {
                display: block !important;
                position: fixed;
                inset: 0;
                background: rgba(4,25,39,.55);
                z-index: 1000;
            }

            .admin-main {
                margin-left: 0 !important;
                width: 100% !important;
            }

            .admin-content { padding: 22px 20px 30px !important; }

            .mobile-menu-button {
                display: inline-flex !important;
                width: 40px;
                height: 40px;
                flex: 0 0 40px;
                font-size: 21px;
            }

            .petugas-header h1 { font-size: 25px; }
            .petugas-header p { font-size: 12px; }
        }

        @media (max-width: 600px) {

            .pw-actions { flex-direction: column-reverse; }
            .pw-btn { width: 100%; }
        }

        @media (max-width: 480px) {

            .admin-content { padding: 18px 14px 25px !important; }

            .petugas-header { gap: 10px; margin-bottom: 22px; }
            .petugas-header h1 { font-size: 22px; }
            .petugas-header p { font-size: 11px; }

            .petugas-setoran-section { padding: 18px 15px 20px; }
            .petugas-section-heading h2 { font-size: 17px; }

            .pw-back { width: 100%; justify-content: center; box-sizing: border-box; }
        }

    </style>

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

            <a href="profil.php" class="pw-back">← Kembali ke Profil</a>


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

                        <a href="profil.php" class="pw-btn pw-btn-batal">Batal</a>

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