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
$errors  = [];
$success = '';

function e($value) {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/* =========================
   NOTIFIKASI BELUM DIBACA
========================= */
$stmt_notifikasi = mysqli_prepare(
    $conn,
    "SELECT COUNT(*) AS total FROM notifikasi WHERE user_id = ? AND dibaca = 0"
);
mysqli_stmt_bind_param($stmt_notifikasi, "i", $user_id);
mysqli_stmt_execute($stmt_notifikasi);
$data_notifikasi = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_notifikasi));
$jumlah_notifikasi = (int) ($data_notifikasi['total'] ?? 0);
mysqli_stmt_close($stmt_notifikasi);

/* =========================
   AMBIL DATA PROFIL
========================= */
$stmt = mysqli_prepare(
    $conn,
    "SELECT id, nama_lengkap, username, email, no_hp, alamat, status
     FROM users
     WHERE id = ? AND role = 'petugas'
     LIMIT 1"
);

if (!$stmt) {
    die("Gagal menyiapkan query profil.");
}

mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);

$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

mysqli_stmt_close($stmt);

if (!$user) {
    session_destroy();
    header("Location: ../auth/login.php");
    exit;
}

/* =========================
   PROSES UPDATE
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrf_token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $csrf_token)) {
        $errors[] = "Token keamanan tidak valid. Silakan coba lagi.";
    }

    $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
    $username     = trim($_POST['username'] ?? '');
    $email        = trim($_POST['email'] ?? '');
    $no_hp        = trim($_POST['no_hp'] ?? '');
    $alamat       = trim($_POST['alamat'] ?? '');

    /* VALIDASI */

    if ($nama_lengkap === '') {
        $errors[] = "Nama lengkap wajib diisi.";
    } elseif (mb_strlen($nama_lengkap) > 100) {
        $errors[] = "Nama lengkap maksimal 100 karakter.";
    }

    if ($username === '') {
        $errors[] = "Username wajib diisi.";
    } elseif (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
        $errors[] = "Username hanya boleh berisi huruf, angka, titik, underscore, dan tanda minus.";
    }

    if ($email === '') {
        $errors[] = "Email wajib diisi.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Format email tidak valid.";
    } elseif (mb_strlen($email) > 150) {
        $errors[] = "Email maksimal 150 karakter.";
    }

    if ($no_hp !== '' && !preg_match('/^[0-9+\-\s()]{8,20}$/', $no_hp)) {
        $errors[] = "Format nomor HP tidak valid.";
    }

    if (mb_strlen($alamat) > 500) {
        $errors[] = "Alamat maksimal 500 karakter.";
    }

    /* CEK DUPLIKAT USERNAME / EMAIL */

    if (empty($errors)) {

        $stmt = mysqli_prepare(
            $conn,
            "SELECT id
             FROM users
             WHERE (username = ? OR email = ?)
             AND id != ?
             LIMIT 1"
        );

        if (!$stmt) {
            $errors[] = "Gagal menyiapkan pemeriksaan data.";
        } else {

            mysqli_stmt_bind_param($stmt, "ssi", $username, $email, $user_id);
            mysqli_stmt_execute($stmt);

            $duplicate_result = mysqli_stmt_get_result($stmt);

            if (mysqli_num_rows($duplicate_result) > 0) {
                $errors[] = "Username atau email sudah digunakan oleh pengguna lain.";
            }

            mysqli_stmt_close($stmt);
        }
    }

    /* UPDATE DATA */

    if (empty($errors)) {

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE users
             SET nama_lengkap = ?,
                 username = ?,
                 email = ?,
                 no_hp = ?,
                 alamat = ?
             WHERE id = ? AND role = 'petugas'"
        );

        if (!$stmt) {
            $errors[] = "Gagal menyiapkan proses update profil.";
        } else {

            mysqli_stmt_bind_param(
                $stmt,
                "sssssi",
                $nama_lengkap,
                $username,
                $email,
                $no_hp,
                $alamat,
                $user_id
            );

            if (mysqli_stmt_execute($stmt)) {

                $_SESSION['nama'] = $nama_lengkap;

                catatAktivitas(
                    $conn,
                    'Edit Profil',
                    'Petugas memperbarui data profilnya.'
                );

                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                $success = "Profil berhasil diperbarui.";

                /* Update data yang tampil di form */
                $user['nama_lengkap'] = $nama_lengkap;
                $user['username']     = $username;
                $user['email']        = $email;
                $user['no_hp']        = $no_hp;
                $user['alamat']       = $alamat;

            } else {
                $errors[] = "Profil gagal diperbarui. Silakan coba lagi.";
            }

            mysqli_stmt_close($stmt);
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

    <title>Edit Profil - Bank Sampah Digital</title>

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
           TOMBOL KEMBALI
        ======================================== */

        .ep-back {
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

        .ep-back:hover {
            background: linear-gradient(110deg, #082B40, #117F91);
            color: #FFFFFF;
            transform: translateY(-2px);
        }

        /* ========================================
           ALERT
        ======================================== */

        .ep-alert {
            margin-bottom: 22px;
            padding: 14px 18px;
            border-radius: 12px;
            border: 1px solid transparent;
            font-size: 13px;
            font-weight: 600;
            line-height: 1.6;
        }

        .ep-alert.sukses {
            background: #E2F5F1;
            border-color: #BFE6DE;
            color: #087C72;
        }

        .ep-alert.gagal {
            background: #FCEBEC;
            border-color: #F5C9CC;
            color: #B42318;
        }

        .ep-alert ul {
            margin: 0;
            padding-left: 20px;
        }

        /* ========================================
           FORM
        ======================================== */

        .petugas-setoran-section {
            background: #FFFFFF;
            border: 1px solid #E2EDF0;
            border-radius: 15px;
            padding: 26px 28px 28px;
            box-shadow: 0 4px 15px rgba(11,53,77,.035);
        }

        .petugas-section-heading {
            margin-bottom: 22px;
        }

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

        .ep-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
        }

        .ep-group {
            display: flex;
            flex-direction: column;
            gap: 7px;
            min-width: 0;
        }

        .ep-group.full { grid-column: 1 / -1; }

        .ep-group label {
            color: #315A69;
            font-size: 12px;
            font-weight: 700;
        }

        .ep-group input,
        .ep-group textarea {
            width: 100%;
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

        .ep-group input {
            height: 44px;
        }

        .ep-group textarea {
            min-height: 110px;
            padding: 12px 14px;
            line-height: 1.6;
            resize: vertical;
        }

        .ep-group input:focus,
        .ep-group textarea:focus {
            border-color: #17B8C8;
            background: #FFFFFF;
            box-shadow: 0 0 0 3px rgba(23,184,200,.14);
        }

        .ep-help {
            color: #81939B;
            font-size: 11px;
            line-height: 1.5;
        }

        .ep-status-info {
            margin-top: 24px;
            padding: 15px 18px;
            border-radius: 11px;
            background: #EAF4F6;
            color: #315A69;
            font-size: 12px;
            line-height: 1.8;
        }

        .ep-status-info strong { color: #0B354D; }

        .ep-actions {
            display: flex;
            justify-content: flex-end;
            gap: 12px;
            margin-top: 26px;
            padding-top: 22px;
            border-top: 1px solid #EDF2F3;
        }

        .ep-btn {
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

        .ep-btn-batal {
            border: 1px solid #D5E4E8;
            background: #FFFFFF;
            color: #526C78;
        }

        .ep-btn-batal:hover {
            background: #EAF3F6;
            color: #0B354D;
        }

        .ep-btn-simpan {
            border: none;
            background: linear-gradient(110deg, #0B354D, #159BAE);
            color: #FFFFFF;
        }

        .ep-btn-simpan:hover {
            background: linear-gradient(110deg, #082B40, #117F91);
            transform: translateY(-2px);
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

            .ep-grid { grid-template-columns: 1fr; gap: 18px; }
            .ep-group.full { grid-column: auto; }

            .ep-actions { flex-direction: column-reverse; }
            .ep-btn { width: 100%; }
        }

        @media (max-width: 480px) {

            .admin-content { padding: 18px 14px 25px !important; }

            .petugas-header { gap: 10px; margin-bottom: 22px; }
            .petugas-header h1 { font-size: 22px; }
            .petugas-header p { font-size: 11px; }

            .petugas-setoran-section { padding: 18px 15px 20px; }
            .petugas-section-heading h2 { font-size: 17px; }

            .ep-back { width: 100%; justify-content: center; box-sizing: border-box; }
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
                <h1>Edit Profil</h1>
                <p>Perbarui informasi pribadi akun petugas Anda.</p>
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


        <a href="profil.php" class="ep-back">← Kembali ke Profil</a>


        <?php if ($success !== ''): ?>
            <div class="ep-alert sukses">
                <?= e($success); ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="ep-alert gagal">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>


        <!-- FORM EDIT PROFIL -->
        <section class="petugas-setoran-section">

            <div class="petugas-section-heading">
                <h2>Data Pribadi</h2>
                <p>Pastikan data yang Anda masukkan sudah benar sebelum disimpan.</p>
            </div>

            <form method="POST" action="">

                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']); ?>">

                <div class="ep-grid">

                    <div class="ep-group full">
                        <label for="nama_lengkap">Nama Lengkap</label>
                        <input
                            type="text"
                            id="nama_lengkap"
                            name="nama_lengkap"
                            maxlength="100"
                            required
                            value="<?= e($user['nama_lengkap'] ?? ''); ?>"
                        >
                    </div>

                    <div class="ep-group">
                        <label for="username">Username</label>
                        <input
                            type="text"
                            id="username"
                            name="username"
                            maxlength="50"
                            required
                            value="<?= e($user['username'] ?? ''); ?>"
                        >
                        <div class="ep-help">
                            3–50 karakter. Gunakan huruf, angka, titik, underscore, atau tanda minus.
                        </div>
                    </div>

                    <div class="ep-group">
                        <label for="email">Email</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            maxlength="150"
                            required
                            value="<?= e($user['email'] ?? ''); ?>"
                        >
                    </div>

                    <div class="ep-group full">
                        <label for="no_hp">Nomor HP</label>
                        <input
                            type="text"
                            id="no_hp"
                            name="no_hp"
                            maxlength="20"
                            value="<?= e($user['no_hp'] ?? ''); ?>"
                        >
                    </div>

                    <div class="ep-group full">
                        <label for="alamat">Alamat</label>
                        <textarea
                            id="alamat"
                            name="alamat"
                            maxlength="500"
                        ><?= e($user['alamat'] ?? ''); ?></textarea>
                    </div>

                </div>


                <div class="ep-status-info">

                    Status akun:
                    <strong><?= e(ucfirst($user['status'] ?? '-')); ?></strong>

                    <br>

                    Perubahan password dilakukan melalui menu
                    <strong>Ubah Password</strong>.

                </div>


                <div class="ep-actions">

                    <a href="profil.php" class="ep-btn ep-btn-batal">Batal</a>

                    <button type="submit" class="ep-btn ep-btn-simpan">
                        Simpan Perubahan
                    </button>

                </div>

            </form>

        </section>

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