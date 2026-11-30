<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'petugas') {
    header("Location: ../auth/login.php");
    exit;
}

require_once '../config/koneksi.php';

$user_id = (int) $_SESSION['user_id'];

function e($value) {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// =============================
// PROSES TANDAI NOTIFIKASI
// =============================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !isset($_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        header("Location: notifikasi.php?status=token_gagal");
        exit;
    }

    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'baca_semua') {

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE notifikasi SET dibaca = 1 WHERE user_id = ?"
        );

        mysqli_stmt_bind_param($stmt, "i", $user_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

    } elseif ($aksi === 'baca_satu') {

        $notifikasi_id = filter_var(
            $_POST['notifikasi_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($notifikasi_id && $notifikasi_id > 0) {

            $stmt = mysqli_prepare(
                $conn,
                "UPDATE notifikasi SET dibaca = 1 WHERE id = ? AND user_id = ?"
            );

            mysqli_stmt_bind_param($stmt, "ii", $notifikasi_id, $user_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
    }

    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    header("Location: notifikasi.php");
    exit;
}

// =============================
// CSRF TOKEN
// =============================

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$status_notifikasi = $_GET['status'] ?? '';

// =============================
// RINGKASAN NOTIFIKASI
// =============================

$stmt = mysqli_prepare(
    $conn,
    "SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN dibaca = 0 THEN 1 ELSE 0 END) AS belum_dibaca
     FROM notifikasi
     WHERE user_id = ?"
);

mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);

$ringkasan = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

mysqli_stmt_close($stmt);

$total_notifikasi = (int) ($ringkasan['total'] ?? 0);
$belum_dibaca     = (int) ($ringkasan['belum_dibaca'] ?? 0);
$sudah_dibaca     = $total_notifikasi - $belum_dibaca;

// =============================
// DAFTAR NOTIFIKASI
// =============================

$stmt = mysqli_prepare(
    $conn,
    "SELECT id, judul, pesan, tipe, link, dibaca, tanggal_dibuat
     FROM notifikasi
     WHERE user_id = ?
     ORDER BY tanggal_dibuat DESC, id DESC"
);

mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <link rel="icon" type="image/png" href="../assets/images/logo-kopling-berjaya.png">

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Notifikasi Petugas - Bank Sampah Digital</title>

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
            background: #D2ECEF;
            color: #0B6472;
            text-decoration: none;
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
           ALERT
        ======================================== */

        .nt-alert {
            margin-bottom: 22px;
            padding: 14px 18px;
            border-radius: 12px;
            background: #FCEBEC;
            border: 1px solid #F5C9CC;
            color: #B42318;
            font-size: 13px;
            font-weight: 600;
        }

        /* ========================================
           RINGKASAN
        ======================================== */

        .petugas-statistics {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 17px;
            margin-bottom: 22px;
        }

        .petugas-stat-card {
            position: relative;
            overflow: hidden;
            min-width: 0;
            background: #FFFFFF;
            border: 1px solid #E2EDF0;
            border-radius: 15px;
            padding: 21px 20px 20px 24px;
            box-shadow: 0 4px 14px rgba(11,53,77,.045);
            transition: .25s ease;
        }

        .petugas-stat-card::before {
            content: "";
            position: absolute;
            left: 0;
            top: 0;
            width: 5px;
            height: 100%;
            background: linear-gradient(180deg, #159BAE, #17B8C8);
        }

        .petugas-stat-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 9px 22px rgba(11,53,77,.09);
        }

        .petugas-stat-card:nth-child(2)::before { background: linear-gradient(180deg, #E49A0F, #F5BD48); }
        .petugas-stat-card:nth-child(3)::before { background: linear-gradient(180deg, #0D9488, #34BFA8); }

        .petugas-stat-label {
            display: block;
            margin-bottom: 13px;
            color: #718995;
            font-size: 12px;
            font-weight: 600;
        }

        .petugas-stat-number {
            display: block;
            color: #0B354D;
            font-size: 29px;
            font-weight: 800;
            line-height: 1.2;
        }

        /* ========================================
           PANEL NOTIFIKASI
        ======================================== */

        .petugas-setoran-section {
            background: #FFFFFF;
            border: 1px solid #E2EDF0;
            border-radius: 15px;
            padding: 23px;
            box-shadow: 0 4px 15px rgba(11,53,77,.035);
        }

        .petugas-section-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            margin-bottom: 20px;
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

        .nt-btn-baca-semua {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 15px;
            border: none;
            border-radius: 9px;
            background: linear-gradient(110deg, #0B354D, #159BAE);
            color: #FFFFFF;
            font-size: 12px;
            font-weight: 600;
            font-family: inherit;
            white-space: nowrap;
            cursor: pointer;
            transition: .25s ease;
        }

        .nt-btn-baca-semua:hover {
            background: linear-gradient(110deg, #082B40, #117F91);
            transform: translateY(-2px);
        }

        .nt-list {
            border: 1px solid #E2EDF0;
            border-radius: 11px;
            overflow: hidden;
        }

        .nt-item {
            display: flex;
            gap: 15px;
            padding: 18px 20px;
            border-bottom: 1px solid #EDF2F3;
            background: #FFFFFF;
            transition: background .2s ease;
        }

        .nt-item:last-child { border-bottom: none; }
        .nt-item:hover { background: #F2F9FA; }

        .nt-item.belum-dibaca {
            background: #EEF8FA;
            box-shadow: inset 4px 0 0 #17B8C8;
        }

        .nt-icon {
            width: 42px;
            height: 42px;
            min-width: 42px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 11px;
            background: #EAF4F6;
            color: #0B6472;
            font-size: 18px;
            font-weight: 800;
        }

        .nt-icon.sukses     { background: #E2F5F1; color: #087C72; }
        .nt-icon.peringatan { background: #FFF4DF; color: #B7791F; }
        .nt-icon.informasi  { background: #E5F0FB; color: #1F5FA8; }

        .nt-detail {
            flex: 1;
            min-width: 0;
        }

        .nt-title {
            margin-bottom: 6px;
            color: #0B354D;
            font-size: 14px;
            font-weight: 700;
        }

        .nt-pesan {
            color: #526671;
            font-size: 13px;
            line-height: 1.7;
            overflow-wrap: anywhere;
        }

        .nt-waktu {
            margin-top: 8px;
            color: #81939B;
            font-size: 11px;
        }

        .nt-actions {
            display: flex;
            align-items: center;
            gap: 14px;
            margin-top: 12px;
            flex-wrap: wrap;
        }

        .nt-actions form { margin: 0; }

        .nt-link {
            color: #0B6472;
            text-decoration: none;
            font-size: 12px;
            font-weight: 700;
        }

        .nt-link:hover { text-decoration: underline; }

        .nt-baca {
            background: none;
            border: none;
            padding: 0;
            color: #718995;
            font-size: 12px;
            font-family: inherit;
            cursor: pointer;
        }

        .nt-baca:hover { color: #0B354D; text-decoration: underline; }

        .nt-dot {
            width: 9px;
            height: 9px;
            min-width: 9px;
            margin-top: 6px;
            border-radius: 50%;
            background: #17B8C8;
        }

        .nt-empty {
            padding: 55px 20px;
            text-align: center;
            color: #81939B;
        }

        .nt-empty .nt-empty-icon {
            font-size: 36px;
            margin-bottom: 12px;
        }

        .nt-empty strong {
            display: block;
            color: #315A69;
            font-size: 15px;
        }

        .nt-empty p {
            margin: 7px 0 0;
            font-size: 12px;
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

            .petugas-statistics { gap: 12px; }
            .petugas-stat-card { padding: 17px 14px 16px 19px; }
            .petugas-stat-number { font-size: 25px; }
        }

        @media (max-width: 480px) {

            .admin-content { padding: 18px 14px 25px !important; }

            .petugas-header { gap: 10px; margin-bottom: 22px; }
            .petugas-header h1 { font-size: 22px; }
            .petugas-header p { font-size: 11px; }

            .petugas-statistics {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 10px;
            }

            .petugas-statistics .petugas-stat-card:last-child {
                grid-column: 1 / -1;
            }

            .petugas-stat-card {
                padding: 15px 11px 15px 15px;
                border-radius: 12px;
            }

            .petugas-stat-label { font-size: 10px; margin-bottom: 10px; }
            .petugas-stat-number { font-size: 22px; }

            .petugas-setoran-section { padding: 15px; }

            .petugas-section-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .petugas-section-heading h2 { font-size: 17px; }

            .nt-btn-baca-semua { width: 100%; box-sizing: border-box; }

            .nt-item { padding: 15px 12px; gap: 11px; }
            .nt-icon { width: 36px; height: 36px; min-width: 36px; font-size: 16px; }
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

        <a href="notifikasi.php" class="sidebar-link active">
            <span class="sidebar-icon">🔔</span>
            <span>Notifikasi</span>
        </a>

        <div class="sidebar-section-title">Akun</div>

        <a href="profil.php" class="sidebar-link">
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
                <h1>Notifikasi Petugas</h1>
                <p>Informasi dan pemberitahuan terkait aktivitas sistem Bank Sampah Digital.</p>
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
                    title="Notifikasi"
                    aria-label="Notifikasi"
                >
                    <span class="petugas-notification-icon">🔔</span>

                    <?php if ($belum_dibaca > 0): ?>
                        <span class="petugas-notification-badge">
                            <?= $belum_dibaca > 99 ? '99+' : $belum_dibaca; ?>
                        </span>
                    <?php endif; ?>
                </a>

            </div>

        </div>


        <?php if ($status_notifikasi === 'token_gagal'): ?>
            <div class="nt-alert">
                Sesi keamanan tidak valid. Silakan muat ulang halaman lalu coba lagi.
            </div>
        <?php endif; ?>


        <!-- RINGKASAN -->
        <div class="petugas-statistics">

            <div class="petugas-stat-card">
                <span class="petugas-stat-label">Total Notifikasi</span>
                <strong class="petugas-stat-number">
                    <?= number_format($total_notifikasi, 0, ',', '.'); ?>
                </strong>
            </div>

            <div class="petugas-stat-card">
                <span class="petugas-stat-label">Belum Dibaca</span>
                <strong class="petugas-stat-number">
                    <?= number_format($belum_dibaca, 0, ',', '.'); ?>
                </strong>
            </div>

            <div class="petugas-stat-card">
                <span class="petugas-stat-label">Sudah Dibaca</span>
                <strong class="petugas-stat-number">
                    <?= number_format($sudah_dibaca, 0, ',', '.'); ?>
                </strong>
            </div>

        </div>


        <!-- DAFTAR NOTIFIKASI -->
        <section class="petugas-setoran-section">

            <div class="petugas-section-heading">

                <div>
                    <h2>Semua Pemberitahuan</h2>
                    <p>Notifikasi terbaru tampil paling atas.</p>
                </div>

                <?php if ($belum_dibaca > 0): ?>

                    <form method="POST" style="margin:0;">

                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']); ?>">
                        <input type="hidden" name="aksi" value="baca_semua">

                        <button class="nt-btn-baca-semua" type="submit">
                            ✓ Tandai Semua Dibaca
                        </button>

                    </form>

                <?php endif; ?>

            </div>


            <?php if (mysqli_num_rows($result) > 0): ?>

                <div class="nt-list">

                    <?php while ($row = mysqli_fetch_assoc($result)): ?>

                        <?php
                        $ikon = '🔔';

                        if ($row['tipe'] === 'sukses') {
                            $ikon = '✓';
                        } elseif ($row['tipe'] === 'peringatan') {
                            $ikon = '!';
                        } elseif ($row['tipe'] === 'informasi') {
                            $ikon = 'ℹ';
                        }
                        ?>

                        <div class="nt-item <?= (int) $row['dibaca'] === 0 ? 'belum-dibaca' : ''; ?>">

                            <div class="nt-icon <?= e($row['tipe']); ?>">
                                <?= $ikon; ?>
                            </div>

                            <div class="nt-detail">

                                <div class="nt-title">
                                    <?= e($row['judul']); ?>
                                </div>

                                <div class="nt-pesan">
                                    <?= nl2br(e($row['pesan'])); ?>
                                </div>

                                <div class="nt-waktu">
                                    <?php
                                    $tanggal_dibuat = $row['tanggal_dibuat'] ?? '';

                                    if ($tanggal_dibuat !== '' && strtotime($tanggal_dibuat) !== false) {
                                        echo date('d M Y, H:i', strtotime($tanggal_dibuat));
                                    } else {
                                        echo '-';
                                    }
                                    ?>
                                </div>

                                <div class="nt-actions">

                                    <?php if (!empty($row['link'])): ?>
                                        <a
                                            class="nt-link"
                                            href="buka_notifikasi.php?id=<?= (int) $row['id']; ?>"
                                        >
                                            Lihat Detail →
                                        </a>
                                    <?php endif; ?>

                                    <?php if ((int) $row['dibaca'] === 0): ?>

                                        <form method="POST">

                                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']); ?>">
                                            <input type="hidden" name="aksi" value="baca_satu">
                                            <input type="hidden" name="notifikasi_id" value="<?= (int) $row['id']; ?>">

                                            <button class="nt-baca" type="submit">
                                                Tandai sudah dibaca
                                            </button>

                                        </form>

                                    <?php endif; ?>

                                </div>

                            </div>

                            <?php if ((int) $row['dibaca'] === 0): ?>
                                <div class="nt-dot" title="Belum dibaca"></div>
                            <?php endif; ?>

                        </div>

                    <?php endwhile; ?>

                </div>

            <?php else: ?>

                <div class="nt-list">
                    <div class="nt-empty">
                        <div class="nt-empty-icon">🔔</div>
                        <strong>Belum Ada Notifikasi</strong>
                        <p>Pemberitahuan baru akan muncul di sini.</p>
                    </div>
                </div>

            <?php endif; ?>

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
<?php
mysqli_stmt_close($stmt);