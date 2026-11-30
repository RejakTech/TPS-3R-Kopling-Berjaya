<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'petugas') {
    header("Location: ../auth/login.php");
    exit;
}

require_once '../config/koneksi.php';

$user_id = (int) $_SESSION['user_id'];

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
// PESAN STATUS (setelah verifikasi)
// =============================

$status_notifikasi = $_GET['status'] ?? '';

// =============================
// FILTER DAN PENCARIAN
// =============================

$cari           = trim($_GET['cari'] ?? '');
$status_filter  = $_GET['filter_status'] ?? '';
$tanggal_filter = $_GET['tanggal'] ?? '';

$status_valid = ['menunggu', 'diterima', 'ditolak'];

if (!in_array($status_filter, $status_valid, true)) {
    $status_filter = '';
}

if ($tanggal_filter !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_filter)) {
    $tanggal_filter = '';
}

// =============================
// STATISTIK
// =============================

$query_statistik = mysqli_query(
    $conn,
    "SELECT
        COUNT(*) AS total_setoran,
        SUM(CASE WHEN status = 'menunggu' THEN 1 ELSE 0 END) AS total_menunggu,
        SUM(CASE WHEN status = 'diterima' THEN 1 ELSE 0 END) AS total_diterima,
        SUM(CASE WHEN status = 'ditolak' THEN 1 ELSE 0 END) AS total_ditolak
     FROM setoran_sampah"
);

if (!$query_statistik) {
    die("Gagal mengambil statistik setoran.");
}

$statistik = mysqli_fetch_assoc($query_statistik);

// =============================
// PAGINATION + KONDISI FILTER
// =============================

$batas   = 10;
$halaman = isset($_GET['halaman']) ? (int) $_GET['halaman'] : 1;
if ($halaman < 1) {
    $halaman = 1;
}

$from_where = " FROM setoran_sampah s
                LEFT JOIN users u ON s.user_id = u.id
                LEFT JOIN kategori_sampah k ON s.kategori_id = k.id
                WHERE 1=1";

$types  = '';
$params = [];

if ($cari !== '') {
    $from_where .= " AND u.nama_lengkap LIKE ?";
    $types      .= 's';
    $params[]    = '%' . $cari . '%';
}

if ($status_filter !== '') {
    $from_where .= " AND s.status = ?";
    $types      .= 's';
    $params[]    = $status_filter;
}

if ($tanggal_filter !== '') {
    $from_where .= " AND DATE(s.tanggal_setor) = ?";
    $types      .= 's';
    $params[]    = $tanggal_filter;
}

// Hitung total data sesuai filter
$stmt_count = mysqli_prepare($conn, "SELECT COUNT(*) AS total " . $from_where);

if (!$stmt_count) {
    die("Gagal menghitung data setoran.");
}

if ($types !== '') {
    mysqli_stmt_bind_param($stmt_count, $types, ...$params);
}

mysqli_stmt_execute($stmt_count);
$data_count = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_count));
$total_data = (int) $data_count['total'];
mysqli_stmt_close($stmt_count);

$total_halaman = (int) ceil($total_data / $batas);

if ($total_halaman > 0 && $halaman > $total_halaman) {
    $halaman = $total_halaman;
}

$offset = ($halaman - 1) * $batas;

// Ambil data sesuai halaman
$sql = "SELECT
            s.id,
            s.tanggal_setor,
            s.berat_kg,
            s.harga_per_kg,
            s.total_harga,
            s.status,
            u.nama_lengkap,
            k.nama_kategori"
        . $from_where .
        " ORDER BY s.id DESC LIMIT ? OFFSET ?";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    die("Gagal menyiapkan query setoran.");
}

$types_data  = $types . 'ii';
$params_data = array_merge($params, [$batas, $offset]);

mysqli_stmt_bind_param($stmt, $types_data, ...$params_data);
mysqli_stmt_execute($stmt);

$query_setoran = mysqli_stmt_get_result($stmt);

if (!$query_setoran) {
    die("Gagal mengambil data setoran.");
}

$ada_filter = ($cari !== '' || $status_filter !== '' || $tanggal_filter !== '');

$parameter_filter = [
    'cari'          => $cari,
    'filter_status' => $status_filter,
    'tanggal'       => $tanggal_filter
];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <link rel="icon" type="image/png" href="../assets/images/logo-kopling-berjaya.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Data Setoran - Bank Sampah Digital</title>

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

            .admin-sidebar {
                transform: none !important;
            }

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
           ALERT
        ======================================== */

        .st-alert {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            margin-bottom: 22px;
            padding: 14px 18px;
            border-radius: 12px;
            font-size: 13px;
            font-weight: 600;
            line-height: 1.55;
            border: 1px solid transparent;
        }

        .st-alert.sukses {
            background: #E2F5F1;
            border-color: #BFE6DE;
            color: #087C72;
        }

        .st-alert.gagal {
            background: #FCEBEC;
            border-color: #F5C9CC;
            color: #B42318;
        }

        /* ========================================
           STATISTIK
        ======================================== */

        .petugas-statistics {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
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

        .petugas-stat-card:nth-child(2)::before { background: linear-gradient(180deg, #E49A0F, #F5BD48); }
        .petugas-stat-card:nth-child(3)::before { background: linear-gradient(180deg, #0D9488, #34BFA8); }
        .petugas-stat-card:nth-child(4)::before { background: linear-gradient(180deg, #E05252, #F58B8B); }

        /* ========================================
           PANEL (FILTER + TABEL)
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

        /* FILTER */

        .st-filter-form {
            display: grid;
            grid-template-columns: 1.4fr 1fr 1fr auto;
            gap: 15px;
            align-items: end;
        }

        .st-filter-group {
            display: flex;
            flex-direction: column;
            gap: 7px;
            min-width: 0;
        }

        .st-filter-group label {
            color: #315A69;
            font-size: 12px;
            font-weight: 700;
        }

        .st-filter-group input,
        .st-filter-group select {
            width: 100%;
            height: 42px;
            padding: 0 13px;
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

        .st-filter-group input:focus,
        .st-filter-group select:focus {
            border-color: #17B8C8;
            background: #FFFFFF;
            box-shadow: 0 0 0 3px rgba(23,184,200,.14);
        }

        .st-filter-actions {
            display: flex;
            gap: 10px;
        }

        .st-btn-filter,
        .st-btn-reset {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            height: 42px;
            padding: 0 18px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 600;
            font-family: inherit;
            text-decoration: none;
            white-space: nowrap;
            cursor: pointer;
            box-sizing: border-box;
            transition: .25s ease;
        }

        .st-btn-filter {
            border: none;
            background: linear-gradient(110deg, #0B354D, #159BAE);
            color: #FFFFFF;
        }

        .st-btn-filter:hover {
            background: linear-gradient(110deg, #082B40, #117F91);
            transform: translateY(-2px);
        }

        .st-btn-reset {
            border: 1px solid #D5E4E8;
            background: #FFFFFF;
            color: #526C78;
        }

        .st-btn-reset:hover {
            background: #EAF3F6;
            color: #0B354D;
        }

        /* HASIL */

        .st-result {
            display: inline-flex;
            align-items: center;
            margin-bottom: 16px;
            padding: 8px 14px;
            border-radius: 9px;
            background: #EAF4F6;
            color: #315A69;
            font-size: 12px;
        }

        .st-result strong {
            margin: 0 4px;
            color: #0B354D;
        }

        /* TABEL */

        .petugas-table-container {
            width: 100%;
            overflow-x: auto;
            border: 1px solid #E2EDF0;
            border-radius: 11px;
            -webkit-overflow-scrolling: touch;
        }

        .petugas-table {
            width: 100%;
            min-width: 950px;
            border-collapse: collapse;
            font-size: 13px;
        }

        .petugas-table th {
            padding: 15px 16px;
            background: #EAF3F6;
            color: #315A69;
            font-size: 12px;
            font-weight: 700;
            text-align: left;
            white-space: nowrap;
            border-bottom: 1px solid #DCE8EC;
        }

        .petugas-table td {
            padding: 15px 16px;
            color: #526671;
            border-bottom: 1px solid #EDF2F3;
            vertical-align: middle;
        }

        .petugas-table tbody tr:hover { background: #F2F9FA; }
        .petugas-table tbody tr:last-child td { border-bottom: none; }

        .petugas-status {
            display: inline-flex;
            align-items: center;
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }

        .petugas-status.menunggu { background: #FFF4DF; color: #B7791F; }
        .petugas-status.diterima { background: #E2F5F1; color: #087C72; }
        .petugas-status.ditolak  { background: #FCEBEC; color: #B42318; }

        .st-btn-detail {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 8px 15px;
            border-radius: 8px;
            background: #E5F3F5;
            color: #0B6472;
            font-size: 12px;
            font-weight: 700;
            text-decoration: none;
            transition: .22s ease;
        }

        .st-btn-detail:hover {
            background: linear-gradient(110deg, #0B354D, #159BAE);
            color: #FFFFFF;
        }

        .petugas-empty {
            padding: 35px 20px !important;
            text-align: center;
            color: #81939B !important;
        }

        /* PAGINATION */

        .st-pagination {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 20px;
        }

        .st-pagination-info {
            color: #718995;
            font-size: 12px;
            font-weight: 600;
        }

        .st-pagination-buttons {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }

        .st-page-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 36px;
            height: 36px;
            padding: 0 12px;
            border: 1px solid #D5E4E8;
            border-radius: 9px;
            background: #FFFFFF;
            color: #315A69;
            font-size: 12px;
            font-weight: 600;
            text-decoration: none;
            box-sizing: border-box;
            transition: .2s ease;
        }

        .st-page-link:hover {
            background: #EAF4F6;
            border-color: #17B8C8;
        }

        .st-page-link.active {
            background: linear-gradient(110deg, #0B354D, #159BAE);
            border-color: transparent;
            color: #FFFFFF;
        }

        /* ========================================
           RESPONSIVE TABLET
        ======================================== */

        @media (max-width: 1100px) {

            .admin-content { padding: 30px; }

            .petugas-statistics {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .st-filter-form {
                grid-template-columns: 1fr 1fr;
            }

            .st-filter-actions {
                grid-column: 1 / -1;
            }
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

            .petugas-statistics { gap: 10px; }

            .petugas-stat-card {
                padding: 15px 11px 15px 15px;
                border-radius: 12px;
            }

            .petugas-stat-label { font-size: 10px; margin-bottom: 10px; }
            .petugas-stat-number { font-size: 22px; }

            .petugas-setoran-section { padding: 15px; }
            .petugas-section-heading h2 { font-size: 17px; }

            .st-filter-form { grid-template-columns: 1fr; }
            .st-filter-actions .st-btn-filter { flex: 1; }

            .st-pagination { justify-content: center; }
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
                <h1>Data Setoran Sampah</h1>
                <p>Kelola dan verifikasi pengajuan setoran sampah dari warga.</p>
            </div>

            <div class="petugas-header-right">

                <span class="petugas-welcome">
                    Halo, <?= htmlspecialchars($_SESSION['nama'] ?? 'Petugas', ENT_QUOTES, 'UTF-8'); ?>!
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


        <!-- PESAN STATUS -->
        <?php if ($status_notifikasi === 'diterima'): ?>

            <div class="st-alert sukses">
                Setoran berhasil diterima dan saldo tabungan warga telah diperbarui.
            </div>

        <?php elseif ($status_notifikasi === 'ditolak'): ?>

            <div class="st-alert sukses">
                Pengajuan setoran berhasil ditolak.
            </div>

        <?php elseif ($status_notifikasi === 'token_gagal'): ?>

            <div class="st-alert gagal">
                Sesi keamanan tidak valid. Silakan muat ulang halaman.
            </div>

        <?php elseif ($status_notifikasi === 'verifikasi_gagal'): ?>

            <div class="st-alert gagal">
                Verifikasi gagal. Setoran mungkin sudah diproses atau terjadi kesalahan.
            </div>

        <?php elseif ($status_notifikasi === 'alasan_gagal'): ?>

            <div class="st-alert gagal">
                Alasan penolakan wajib diisi dan maksimal 1.000 karakter.
            </div>

        <?php endif; ?>


        <!-- STATISTIK -->
        <div class="petugas-statistics">

            <div class="petugas-stat-card">
                <span class="petugas-stat-label">Total Setoran</span>
                <strong class="petugas-stat-number">
                    <?= number_format((int) $statistik['total_setoran'], 0, ',', '.'); ?>
                </strong>
            </div>

            <div class="petugas-stat-card">
                <span class="petugas-stat-label">Menunggu Verifikasi</span>
                <strong class="petugas-stat-number">
                    <?= number_format((int) $statistik['total_menunggu'], 0, ',', '.'); ?>
                </strong>
            </div>

            <div class="petugas-stat-card">
                <span class="petugas-stat-label">Setoran Diterima</span>
                <strong class="petugas-stat-number">
                    <?= number_format((int) $statistik['total_diterima'], 0, ',', '.'); ?>
                </strong>
            </div>

            <div class="petugas-stat-card">
                <span class="petugas-stat-label">Setoran Ditolak</span>
                <strong class="petugas-stat-number">
                    <?= number_format((int) $statistik['total_ditolak'], 0, ',', '.'); ?>
                </strong>
            </div>

        </div>


        <!-- FILTER -->
        <section class="petugas-setoran-section">

            <div class="petugas-section-heading">
                <div>
                    <h2>Filter Data Setoran</h2>
                    <p>Cari dan temukan pengajuan setoran dengan mudah.</p>
                </div>
            </div>

            <form method="GET" action="setoran.php" class="st-filter-form">

                <div class="st-filter-group">
                    <label for="cari">Nama Warga</label>
                    <input
                        type="text"
                        name="cari"
                        id="cari"
                        placeholder="Cari nama warga..."
                        value="<?= htmlspecialchars($cari, ENT_QUOTES, 'UTF-8'); ?>"
                    >
                </div>

                <div class="st-filter-group">
                    <label for="filter_status">Status Setoran</label>
                    <select name="filter_status" id="filter_status">
                        <option value="">Semua Status</option>
                        <option value="menunggu" <?= $status_filter === 'menunggu' ? 'selected' : ''; ?>>Menunggu</option>
                        <option value="diterima" <?= $status_filter === 'diterima' ? 'selected' : ''; ?>>Diterima</option>
                        <option value="ditolak" <?= $status_filter === 'ditolak' ? 'selected' : ''; ?>>Ditolak</option>
                    </select>
                </div>

                <div class="st-filter-group">
                    <label for="tanggal">Tanggal Setoran</label>
                    <input
                        type="date"
                        name="tanggal"
                        id="tanggal"
                        value="<?= htmlspecialchars($tanggal_filter, ENT_QUOTES, 'UTF-8'); ?>"
                    >
                </div>

                <div class="st-filter-actions">
                    <button type="submit" class="st-btn-filter">Terapkan Filter</button>
                    <a href="setoran.php" class="st-btn-reset">Reset</a>
                </div>

            </form>

        </section>


        <!-- TABEL SETORAN -->
        <section class="petugas-setoran-section">

            <div class="petugas-section-heading">
                <div>
                    <h2>Seluruh Pengajuan Setoran</h2>
                    <p>Periksa data setoran dan lakukan verifikasi.</p>
                </div>
            </div>

            <div class="st-result">
                Menampilkan <strong><?= $total_data; ?></strong>
                <?= $ada_filter ? 'data sesuai filter yang dipilih.' : 'data dari seluruh pengajuan.'; ?>
            </div>

            <div class="petugas-table-container">

                <table class="petugas-table">

                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama Warga</th>
                            <th>Kategori Sampah</th>
                            <th>Tanggal Setor</th>
                            <th>Berat</th>
                            <th>Harga/Kg</th>
                            <th>Total Harga</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (mysqli_num_rows($query_setoran) > 0): ?>

                            <?php $no = $offset + 1; ?>

                            <?php while ($setoran = mysqli_fetch_assoc($query_setoran)): ?>

                                <tr>

                                    <td><?= $no++; ?></td>

                                    <td><?= htmlspecialchars($setoran['nama_lengkap'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></td>

                                    <td><?= htmlspecialchars($setoran['nama_kategori'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></td>

                                    <td>
                                        <?php
                                        $tanggal_setor = $setoran['tanggal_setor'] ?? '';

                                        if ($tanggal_setor !== '' && strtotime($tanggal_setor) !== false) {
                                            echo date('d/m/Y', strtotime($tanggal_setor));
                                        } else {
                                            echo '-';
                                        }
                                        ?>
                                    </td>

                                    <td><?= number_format((float) $setoran['berat_kg'], 2, ',', '.'); ?> Kg</td>

                                    <td>Rp <?= number_format((float) $setoran['harga_per_kg'], 0, ',', '.'); ?></td>

                                    <td>Rp <?= number_format((float) $setoran['total_harga'], 0, ',', '.'); ?></td>

                                    <td>
                                        <?php if ($setoran['status'] === 'menunggu'): ?>
                                            <span class="petugas-status menunggu">Menunggu</span>
                                        <?php elseif ($setoran['status'] === 'diterima'): ?>
                                            <span class="petugas-status diterima">Diterima</span>
                                        <?php elseif ($setoran['status'] === 'ditolak'): ?>
                                            <span class="petugas-status ditolak">Ditolak</span>
                                        <?php else: ?>
                                            <span class="petugas-status">
                                                <?= htmlspecialchars($setoran['status'] ?? '-', ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <a
                                            href="detail_setoran.php?id=<?= (int) $setoran['id']; ?>"
                                            class="st-btn-detail"
                                        >
                                            Detail
                                        </a>
                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="9" class="petugas-empty">
                                    <?= $ada_filter
                                        ? 'Tidak ada setoran yang cocok dengan filter. Coba ubah atau reset filter.'
                                        : 'Belum ada data setoran sampah.'; ?>
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>


            <!-- PAGINATION -->
            <?php if ($total_halaman > 1): ?>

                <div class="st-pagination">

                    <div class="st-pagination-info">
                        Halaman <?= $halaman; ?> dari <?= $total_halaman; ?>
                    </div>

                    <div class="st-pagination-buttons">

                        <?php if ($halaman > 1): ?>
                            <a
                                href="?<?= htmlspecialchars(http_build_query(array_merge($parameter_filter, ['halaman' => $halaman - 1])), ENT_QUOTES, 'UTF-8'); ?>"
                                class="st-page-link"
                            >
                                &laquo; Sebelumnya
                            </a>
                        <?php endif; ?>

                        <?php
                        $awal  = max(1, $halaman - 2);
                        $akhir = min($total_halaman, $halaman + 2);
                        ?>

                        <?php for ($i = $awal; $i <= $akhir; $i++): ?>
                            <a
                                href="?<?= htmlspecialchars(http_build_query(array_merge($parameter_filter, ['halaman' => $i])), ENT_QUOTES, 'UTF-8'); ?>"
                                class="st-page-link <?= $i === $halaman ? 'active' : ''; ?>"
                            >
                                <?= $i; ?>
                            </a>
                        <?php endfor; ?>

                        <?php if ($halaman < $total_halaman): ?>
                            <a
                                href="?<?= htmlspecialchars(http_build_query(array_merge($parameter_filter, ['halaman' => $halaman + 1])), ENT_QUOTES, 'UTF-8'); ?>"
                                class="st-page-link"
                            >
                                Berikutnya &raquo;
                            </a>
                        <?php endif; ?>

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