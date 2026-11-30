<?php
session_start();

// =============================
// VALIDASI AKSES PETUGAS
// =============================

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
// TOKEN KEAMANAN
// =============================

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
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
// AMBIL ID SETORAN
// =============================

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id <= 0) {
    header("Location: setoran.php");
    exit;
}

// =============================
// AMBIL DETAIL SETORAN
// =============================

$stmt = mysqli_prepare(
    $conn,
    "SELECT
        s.*,
        u.nama_lengkap,
        u.username,
        u.email,
        u.no_hp,
        u.alamat,
        k.nama_kategori
     FROM setoran_sampah s
     LEFT JOIN users u ON s.user_id = u.id
     LEFT JOIN kategori_sampah k ON s.kategori_id = k.id
     WHERE s.id = ?
     LIMIT 1"
);

mysqli_stmt_bind_param($stmt, "i", $id);
mysqli_stmt_execute($stmt);

$setoran = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

mysqli_stmt_close($stmt);

if (!$setoran) {
    header("Location: setoran.php");
    exit;
}

$status = $setoran['status'];

$label_status = [
    'menunggu' => 'Menunggu Verifikasi',
    'diterima' => 'Diterima',
    'ditolak'  => 'Ditolak'
];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <link rel="icon" type="image/png" href="../assets/images/logo-kopling-berjaya.png">

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Detail Setoran - Bank Sampah Digital</title>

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
            margin-bottom: 22px;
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

        .dt-back {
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

        .dt-back:hover {
            background: linear-gradient(110deg, #082B40, #117F91);
            color: #FFFFFF;
            transform: translateY(-2px);
        }

        /* ========================================
           PANEL
        ======================================== */

        .petugas-setoran-section {
            background: #FFFFFF;
            border: 1px solid #E2EDF0;
            border-radius: 15px;
            padding: 23px;
            margin-bottom: 22px;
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

        .petugas-status {
            display: inline-flex;
            align-items: center;
            padding: 7px 13px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }

        .petugas-status.menunggu { background: #FFF4DF; color: #B7791F; }
        .petugas-status.diterima { background: #E2F5F1; color: #087C72; }
        .petugas-status.ditolak  { background: #FCEBEC; color: #B42318; }

        /* ========================================
           DETAIL DATA
        ======================================== */

        .dt-block-title {
            margin: 0 0 14px;
            color: #0B354D;
            font-size: 15px;
            font-weight: 700;
        }

        .dt-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
        }

        .dt-item {
            min-width: 0;
            padding: 14px 16px;
            border: 1px solid #E2EDF0;
            border-radius: 11px;
            background: #F8FCFD;
        }

        .dt-item.full { grid-column: 1 / -1; }

        .dt-item span {
            display: block;
            margin-bottom: 6px;
            color: #81939B;
            font-size: 11px;
            font-weight: 600;
        }

        .dt-item strong {
            display: block;
            color: #0B354D;
            font-size: 14px;
            font-weight: 700;
            line-height: 1.55;
            overflow-wrap: anywhere;
        }

        .dt-item.total {
            background: linear-gradient(115deg, #0B354D, #117F91, #17B8C8);
            border-color: transparent;
        }

        .dt-item.total span { color: rgba(255,255,255,.8); }
        .dt-item.total strong { color: #FFFFFF; font-size: 20px; }

        /* ========================================
           VERIFIKASI
        ======================================== */

        .dt-verifikasi-desc {
            margin: -8px 0 18px;
            color: #718995;
            font-size: 13px;
        }

        .dt-verifikasi-grid {
            display: grid;
            grid-template-columns: 1fr 1.4fr;
            gap: 16px;
            align-items: start;
        }

        .dt-action-card {
            padding: 18px;
            border: 1px solid #E2EDF0;
            border-radius: 12px;
            background: #F8FCFD;
        }

        .dt-action-card h4 {
            margin: 0 0 6px;
            color: #0B354D;
            font-size: 14px;
        }

        .dt-action-card > p {
            margin: 0 0 14px;
            color: #81939B;
            font-size: 12px;
            line-height: 1.6;
        }

        .dt-action-card form { margin: 0; }

        .dt-alasan-group {
            display: flex;
            flex-direction: column;
            gap: 7px;
            margin-bottom: 14px;
        }

        .dt-alasan-group label {
            color: #315A69;
            font-size: 12px;
            font-weight: 700;
        }

        .dt-alasan-group label span { color: #E53935; }

        .dt-alasan-group textarea {
            width: 100%;
            padding: 11px 13px;
            border: 1px solid #D5E4E8;
            border-radius: 10px;
            background: #FFFFFF;
            color: #0B354D;
            font-size: 13px;
            font-family: inherit;
            line-height: 1.6;
            resize: vertical;
            box-sizing: border-box;
            outline: none;
            transition: .2s ease;
        }

        .dt-alasan-group textarea:focus {
            border-color: #17B8C8;
            box-shadow: 0 0 0 3px rgba(23,184,200,.14);
        }

        .dt-alasan-group small {
            color: #81939B;
            font-size: 11px;
        }

        .dt-btn-terima,
        .dt-btn-tolak {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            height: 44px;
            border: none;
            border-radius: 10px;
            color: #FFFFFF;
            font-size: 13px;
            font-weight: 700;
            font-family: inherit;
            cursor: pointer;
            transition: .25s ease;
        }

        .dt-btn-terima { background: linear-gradient(110deg, #0D9488, #34BFA8); }
        .dt-btn-tolak  { background: linear-gradient(110deg, #D94545, #F07C7C); }

        .dt-btn-terima:hover,
        .dt-btn-tolak:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 14px rgba(11,53,77,.15);
        }

        /* SUDAH DIVERIFIKASI */

        .dt-selesai {
            padding: 18px 20px;
            border-radius: 12px;
            background: #EAF4F6;
            color: #315A69;
            font-size: 13px;
            line-height: 1.7;
        }

        .dt-selesai strong.judul {
            display: block;
            margin-bottom: 4px;
            color: #0B354D;
            font-size: 14px;
        }

        .dt-selesai p { margin: 0; }

        /* ALASAN DITOLAK */

        .dt-alasan-ditolak {
            margin-top: 18px;
            padding: 18px 20px;
            border: 1px solid #F5C9CC;
            border-radius: 12px;
            background: #FDF3F3;
        }

        .dt-alasan-ditolak-head {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 12px;
        }

        .dt-alasan-icon {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 34px;
            height: 34px;
            flex-shrink: 0;
            border-radius: 10px;
            background: #FCEBEC;
            color: #B42318;
            font-size: 16px;
            font-weight: 800;
        }

        .dt-alasan-ditolak h4 {
            margin: 0 0 3px;
            color: #B42318;
            font-size: 14px;
        }

        .dt-alasan-ditolak-head p {
            margin: 0;
            color: #A8686C;
            font-size: 11px;
        }

        .dt-alasan-ditolak-isi {
            color: #5B3A3C;
            font-size: 13px;
            line-height: 1.7;
            overflow-wrap: anywhere;
        }

        .dt-divider {
            height: 1px;
            margin: 24px 0;
            background: #EDF2F3;
        }

        /* ========================================
           RESPONSIVE TABLET
        ======================================== */

        @media (max-width: 1100px) {

            .admin-content { padding: 30px; }

            .dt-verifikasi-grid { grid-template-columns: 1fr; }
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

        @media (max-width: 600px) {

            .dt-grid { grid-template-columns: 1fr; }
        }

        @media (max-width: 480px) {

            .admin-content { padding: 18px 14px 25px !important; }

            .petugas-header { gap: 10px; margin-bottom: 18px; }
            .petugas-header h1 { font-size: 22px; }
            .petugas-header p { font-size: 11px; }

            .petugas-setoran-section { padding: 15px; }

            .petugas-section-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .petugas-section-heading h2 { font-size: 17px; }

            .dt-back { width: 100%; justify-content: center; box-sizing: border-box; }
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

        <a href="setoran.php" class="sidebar-link active">
            <span class="sidebar-icon">📦</span>
            <span>Data Setoran</span>
        </a>

        <a href="notifikasi.php" class="sidebar-link">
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
                <h1>Detail Setoran Sampah</h1>
                <p>Periksa informasi pengajuan sebelum melakukan verifikasi.</p>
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


        <!-- TOMBOL KEMBALI -->
        <a href="setoran.php" class="dt-back">← Kembali ke Data Setoran</a>


        <!-- INFORMASI SETORAN -->
        <section class="petugas-setoran-section">

            <div class="petugas-section-heading">

                <div>
                    <h2>Informasi Setoran #<?= (int) $setoran['id']; ?></h2>
                    <p>Detail pengajuan setoran sampah warga.</p>
                </div>

                <div>
                    <span class="petugas-status <?= e($status); ?>">
                        <?= e($label_status[$status] ?? ucfirst((string) $status)); ?>
                    </span>
                </div>

            </div>


            <!-- DATA WARGA -->
            <h3 class="dt-block-title">Informasi Warga</h3>

            <div class="dt-grid">

                <div class="dt-item">
                    <span>Nama Lengkap</span>
                    <strong><?= e($setoran['nama_lengkap'] ?? '-'); ?></strong>
                </div>

                <div class="dt-item">
                    <span>Username</span>
                    <strong><?= e($setoran['username'] ?? '-'); ?></strong>
                </div>

                <div class="dt-item">
                    <span>Email</span>
                    <strong><?= e($setoran['email'] ?? '-'); ?></strong>
                </div>

                <div class="dt-item">
                    <span>Nomor HP</span>
                    <strong><?= e($setoran['no_hp'] ?? '-'); ?></strong>
                </div>

                <div class="dt-item full">
                    <span>Alamat</span>
                    <strong><?= e($setoran['alamat'] ?? '-'); ?></strong>
                </div>

            </div>

            <div class="dt-divider"></div>


            <!-- DATA SAMPAH -->
            <h3 class="dt-block-title">Informasi Sampah</h3>

            <div class="dt-grid">

                <div class="dt-item">
                    <span>Kategori Sampah</span>
                    <strong><?= e($setoran['nama_kategori'] ?? '-'); ?></strong>
                </div>

                <div class="dt-item">
                    <span>Tanggal Setor</span>
                    <strong>
                        <?php
                        $tanggal_setor = $setoran['tanggal_setor'] ?? '';

                        if ($tanggal_setor !== '' && strtotime($tanggal_setor) !== false) {
                            echo date('d/m/Y', strtotime($tanggal_setor));
                        } else {
                            echo '-';
                        }
                        ?>
                    </strong>
                </div>

                <div class="dt-item">
                    <span>Berat Sampah</span>
                    <strong><?= number_format((float) $setoran['berat_kg'], 2, ',', '.'); ?> Kg</strong>
                </div>

                <div class="dt-item">
                    <span>Harga per Kg</span>
                    <strong>Rp <?= number_format((float) $setoran['harga_per_kg'], 0, ',', '.'); ?></strong>
                </div>

                <div class="dt-item total full">
                    <span>Total Nilai Setoran</span>
                    <strong>Rp <?= number_format((float) $setoran['total_harga'], 0, ',', '.'); ?></strong>
                </div>

                <div class="dt-item full">
                    <span>Catatan Warga</span>
                    <strong>
                        <?= !empty($setoran['catatan'])
                            ? nl2br(e($setoran['catatan']))
                            : 'Tidak ada catatan.'; ?>
                    </strong>
                </div>

            </div>

        </section>


        <!-- VERIFIKASI -->
        <section class="petugas-setoran-section">

            <?php if ($status === 'menunggu'): ?>

                <div class="petugas-section-heading">
                    <div>
                        <h2>Verifikasi Pengajuan</h2>
                        <p>Pastikan data setoran sudah diperiksa sebelum menentukan keputusan.</p>
                    </div>
                </div>

                <div class="dt-verifikasi-grid">

                    <!-- FORM TERIMA -->
                    <div class="dt-action-card">

                        <h4>Terima Setoran</h4>
                        <p>Saldo tabungan warga akan bertambah sesuai total nilai setoran.</p>

                        <form
                            action="../admin/proses_verifikasi_setoran.php"
                            method="POST"
                            onsubmit="return confirm('Apakah Anda yakin ingin menerima setoran ini? Saldo tabungan warga akan bertambah.');"
                        >

                            <input type="hidden" name="id" value="<?= (int) $setoran['id']; ?>">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="aksi" value="terima">

                            <button type="submit" class="dt-btn-terima">
                                ✓ Terima Setoran
                            </button>

                        </form>

                    </div>


                    <!-- FORM TOLAK -->
                    <div class="dt-action-card">

                        <h4>Tolak Setoran</h4>
                        <p>Berikan alasan yang jelas agar warga mengetahui penyebab penolakan.</p>

                        <form
                            action="../admin/proses_verifikasi_setoran.php"
                            method="POST"
                            onsubmit="return confirm('Apakah Anda yakin ingin menolak setoran ini?');"
                        >

                            <input type="hidden" name="id" value="<?= (int) $setoran['id']; ?>">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="aksi" value="tolak">

                            <div class="dt-alasan-group">

                                <label for="alasan_penolakan">
                                    Alasan Penolakan <span>*</span>
                                </label>

                                <textarea
                                    name="alasan_penolakan"
                                    id="alasan_penolakan"
                                    rows="3"
                                    maxlength="1000"
                                    placeholder="Contoh: Sampah masih tercampur dengan bahan lain..."
                                    required
                                ></textarea>

                                <small>Maksimal 1.000 karakter.</small>

                            </div>

                            <button type="submit" class="dt-btn-tolak">
                                ✕ Tolak Setoran
                            </button>

                        </form>

                    </div>

                </div>

            <?php else: ?>

                <div class="dt-selesai">

                    <strong class="judul">Setoran Sudah Diverifikasi</strong>

                    <p>
                        Pengajuan ini telah memiliki status
                        <strong><?= e($status); ?></strong>
                        dan tidak dapat diproses kembali.
                    </p>

                </div>

            <?php endif; ?>


            <?php if ($status === 'ditolak' && !empty($setoran['alasan_penolakan'])): ?>

                <div class="dt-alasan-ditolak">

                    <div class="dt-alasan-ditolak-head">

                        <span class="dt-alasan-icon">!</span>

                        <div>
                            <h4>Alasan Penolakan</h4>
                            <p>Catatan dari petugas mengenai pengajuan ini.</p>
                        </div>

                    </div>

                    <div class="dt-alasan-ditolak-isi">
                        <?= nl2br(e($setoran['alasan_penolakan'])); ?>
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