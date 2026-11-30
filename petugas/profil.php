<?php
session_start();

require_once '../config/koneksi.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'petugas') {
    header("Location: ../auth/login.php");
    exit;
}

$user_id = (int) $_SESSION['user_id'];

function e($value) {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// =============================
// NOTIFIKASI BELUM DIBACA
// =============================

$stmt_notifikasi = mysqli_prepare(
    $conn,
    "SELECT COUNT(*) AS total FROM notifikasi WHERE user_id = ? AND dibaca = 0"
);
mysqli_stmt_bind_param($stmt_notifikasi, "i", $user_id);
mysqli_stmt_execute($stmt_notifikasi);
$data_notifikasi = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_notifikasi));
$jumlah_notifikasi = (int) ($data_notifikasi['total'] ?? 0);
mysqli_stmt_close($stmt_notifikasi);

// =============================
// DATA PROFIL PETUGAS
// =============================

$stmt = mysqli_prepare(
    $conn,
    "SELECT id, nama_lengkap, username, email, no_hp, alamat, role, status
     FROM users
     WHERE id = ? AND role = 'petugas'
     LIMIT 1"
);

if (!$stmt) {
    die("Terjadi kesalahan saat mengambil data profil.");
}

mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);

$petugas = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

mysqli_stmt_close($stmt);

if (!$petugas) {
    session_unset();
    session_destroy();

    header("Location: ../auth/login.php");
    exit;
}

$nama_lengkap = $petugas['nama_lengkap'] ?? '-';
$username     = $petugas['username'] ?? '-';
$email        = $petugas['email'] ?? '-';
$no_hp        = $petugas['no_hp'] ?? '-';
$alamat       = $petugas['alamat'] ?? '-';
$status       = $petugas['status'] ?? '-';

$status_label = ucfirst(strtolower($status));
$status_class = ($status === 'aktif') ? 'status-aktif' : 'status-nonaktif';
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <link rel="icon" type="image/png" href="../assets/images/logo-kopling-berjaya.png">

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Profil Petugas - Bank Sampah Digital</title>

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
           HEADER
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

        .petugas-header-right {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .petugas-welcome {
            color: #526C78;
            font-size: 13px;
            font-weight: 600;
        }

        .petugas-notification-link {
            position: relative;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 46px;
            height: 46px;
            flex-shrink: 0;
            border-radius: 12px;
            background: #E5F3F5;
            color: #0B6472;
            text-decoration: none;
            transition: .25s ease;
        }

        .petugas-notification-link:hover {
            background: #D2ECEF;
            transform: translateY(-3px);
        }

        .petugas-notification-icon { font-size: 21px; }

        .petugas-notification-badge {
            position: absolute;
            top: -6px;
            right: -6px;
            min-width: 19px;
            height: 19px;
            padding: 0 4px;
            border-radius: 20px;
            background: #E53935;
            color: white;
            font-size: 10px;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid white;
            box-sizing: content-box;
        }

        /* ========================================
           KARTU PROFIL
        ======================================== */

        .pf-card {
            background: #FFFFFF;
            border: 1px solid #E2EDF0;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 4px 15px rgba(11,53,77,.035);
        }

        .pf-top {
            display: flex;
            align-items: center;
            gap: 20px;
            padding: 28px 30px;
            background: linear-gradient(115deg, #0B354D, #117F91, #17B8C8);
            color: #FFFFFF;
        }

        .pf-avatar {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 72px;
            height: 72px;
            min-width: 72px;
            border-radius: 50%;
            background: rgba(255,255,255,.18);
            border: 2px solid rgba(255,255,255,.45);
            color: #FFFFFF;
            font-size: 29px;
            font-weight: 800;
        }

        .pf-top-info { min-width: 0; }

        .pf-top-info h3 {
            margin: 0 0 6px;
            color: #FFFFFF;
            font-size: 21px;
            font-weight: 800;
            overflow-wrap: anywhere;
        }

        .pf-top-info p {
            margin: 0;
            color: rgba(255,255,255,.82);
            font-size: 13px;
        }

        .pf-content { padding: 28px 30px 30px; }

        .pf-section-title {
            margin: 0 0 16px;
            color: #0B354D;
            font-size: 16px;
            font-weight: 700;
        }

        .pf-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
        }

        .pf-item {
            min-width: 0;
            padding: 14px 16px;
            border: 1px solid #E2EDF0;
            border-radius: 11px;
            background: #F8FCFD;
        }

        .pf-item.full { grid-column: 1 / -1; }

        .pf-label {
            display: block;
            margin-bottom: 6px;
            color: #81939B;
            font-size: 11px;
            font-weight: 600;
        }

        .pf-value {
            color: #0B354D;
            font-size: 14px;
            font-weight: 700;
            line-height: 1.55;
            overflow-wrap: anywhere;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
        }

        .status-aktif    { background: #E2F5F1; color: #087C72; }
        .status-nonaktif { background: #FCEBEC; color: #B42318; }

        /* ========================================
           TOMBOL
        ======================================== */

        .pf-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 26px;
            padding-top: 22px;
            border-top: 1px solid #EDF2F3;
        }

        .pf-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 11px 18px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            box-sizing: border-box;
            transition: .25s ease;
        }

        .pf-btn:hover { transform: translateY(-2px); }

        .pf-btn-kembali {
            background: linear-gradient(110deg, #0B354D, #159BAE);
            color: #FFFFFF;
        }

        .pf-btn-kembali:hover {
            background: linear-gradient(110deg, #082B40, #117F91);
            color: #FFFFFF;
        }

        .pf-btn-edit {
            background: #E5F3F5;
            border: 1px solid #C9E4E8;
            color: #0B6472;
        }

        .pf-btn-edit:hover {
            background: #D2ECEF;
            color: #0B354D;
        }

        .pf-btn-password {
            background: linear-gradient(110deg, #0D9488, #34BFA8);
            color: #FFFFFF;
        }

        .pf-btn-password:hover {
            background: linear-gradient(110deg, #0B7D73, #2BAA94);
            color: #FFFFFF;
        }

        /* ========================================
           RESPONSIVE TABLET
        ======================================== */

        @media (max-width: 1100px) {
            .admin-content { padding: 30px; }
        }

        /* ========================================
           RESPONSIVE HP + SIDEBAR HAMBURGER
        ======================================== */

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

            .petugas-header-right { gap: 6px; flex-shrink: 0; }
            .petugas-welcome { display: none; }
            .petugas-notification-link { width: 40px; height: 40px; }

            .petugas-header h1 { font-size: 25px; }
            .petugas-header p { font-size: 12px; }
        }

        @media (max-width: 650px) {

            .pf-grid { grid-template-columns: 1fr; }
            .pf-item.full { grid-column: auto; }

            .pf-actions { flex-direction: column; }
            .pf-btn { width: 100%; }
        }

        @media (max-width: 480px) {

            .admin-content { padding: 18px 14px 25px !important; }

            .petugas-header { gap: 10px; margin-bottom: 22px; }
            .petugas-header h1 { font-size: 22px; }
            .petugas-header p { font-size: 11px; }

            .pf-top { padding: 22px 18px; gap: 14px; }

            .pf-avatar {
                width: 56px;
                height: 56px;
                min-width: 56px;
                font-size: 23px;
            }

            .pf-top-info h3 { font-size: 18px; }

            .pf-content { padding: 22px 16px 24px; }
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

        <!-- HEADER -->
        <div class="petugas-header">

            <div class="petugas-heading-left">
                <h1>Profil Petugas</h1>
                <p>Informasi akun petugas yang sedang digunakan.</p>
            </div>

            <div class="petugas-header-right">

                <span class="petugas-welcome">
                    Halo, <?= e($_SESSION['nama'] ?? 'Petugas'); ?>!
                </span>

                <button
                    type="button"
                    class="mobile-menu-button"
                    id="mobileMenuButton"
                    aria-label="Buka menu"
                >
                    ☰
                </button>

                <a
                    href="notifikasi.php"
                    class="petugas-notification-link"
                    title="Lihat Notifikasi"
                    aria-label="Lihat Notifikasi"
                >
                    <span class="petugas-notification-icon">🔔</span>

                    <?php if ($jumlah_notifikasi > 0): ?>
                        <span class="petugas-notification-badge">
                            <?= $jumlah_notifikasi > 99 ? '99+' : $jumlah_notifikasi; ?>
                        </span>
                    <?php endif; ?>
                </a>

            </div>

        </div>


        <!-- KARTU PROFIL -->
        <div class="pf-card">

            <div class="pf-top">

                <div class="pf-avatar">
                    <?= e(strtoupper(mb_substr($nama_lengkap, 0, 1, 'UTF-8'))); ?>
                </div>

                <div class="pf-top-info">
                    <h3><?= e($nama_lengkap); ?></h3>
                    <p>Petugas · @<?= e($username); ?></p>
                </div>

            </div>


            <div class="pf-content">

                <h3 class="pf-section-title">Informasi Akun</h3>

                <div class="pf-grid">

                    <div class="pf-item">
                        <span class="pf-label">Nama Lengkap</span>
                        <div class="pf-value"><?= e($nama_lengkap); ?></div>
                    </div>

                    <div class="pf-item">
                        <span class="pf-label">Username</span>
                        <div class="pf-value"><?= e($username); ?></div>
                    </div>

                    <div class="pf-item">
                        <span class="pf-label">Email</span>
                        <div class="pf-value"><?= e($email); ?></div>
                    </div>

                    <div class="pf-item">
                        <span class="pf-label">Nomor HP</span>
                        <div class="pf-value"><?= e($no_hp); ?></div>
                    </div>

                    <div class="pf-item full">
                        <span class="pf-label">Alamat</span>
                        <div class="pf-value"><?= e($alamat); ?></div>
                    </div>

                    <div class="pf-item">
                        <span class="pf-label">Role</span>
                        <div class="pf-value">Petugas</div>
                    </div>

                    <div class="pf-item">
                        <span class="pf-label">Status Akun</span>
                        <div class="pf-value">
                            <span class="status-badge <?= $status_class; ?>">
                                <?= e($status_label); ?>
                            </span>
                        </div>
                    </div>

                </div>


                <div class="pf-actions">

                    <a href="dashboard.php" class="pf-btn pf-btn-kembali">
                        ← Kembali ke Dashboard
                    </a>

                    <a href="edit_profil.php" class="pf-btn pf-btn-edit">
                        ✎ Edit Profil
                    </a>

                    <a href="ubah_password.php" class="pf-btn pf-btn-password">
                        🔐 Ubah Password
                    </a>

                </div>

            </div>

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