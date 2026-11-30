<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'petugas') {
    header("Location: ../auth/login.php");
    exit;
}

require_once '../config/koneksi.php';

$user_id = (int) $_SESSION['user_id'];


// ========================================
// NOTIFIKASI PETUGAS
// ========================================

$stmt_notifikasi = mysqli_prepare(
    $conn,
    "SELECT COUNT(*) AS total
     FROM notifikasi
     WHERE user_id = ? AND dibaca = 0"
);

mysqli_stmt_bind_param($stmt_notifikasi, "i", $user_id);
mysqli_stmt_execute($stmt_notifikasi);

$data_notifikasi = mysqli_fetch_assoc(
    mysqli_stmt_get_result($stmt_notifikasi)
);

$jumlah_notifikasi = (int) ($data_notifikasi['total'] ?? 0);

mysqli_stmt_close($stmt_notifikasi);


// ========================================
// STATISTIK SETORAN
// ========================================

$query_statistik = mysqli_query(
    $conn,
    "SELECT
        COUNT(*) AS total_setoran,

        SUM(CASE
            WHEN status = 'menunggu' THEN 1
            ELSE 0
        END) AS total_menunggu,

        SUM(CASE
            WHEN status = 'diterima' THEN 1
            ELSE 0
        END) AS total_diterima,

        SUM(CASE
            WHEN status = 'ditolak' THEN 1
            ELSE 0
        END) AS total_ditolak,

        COALESCE(SUM(
            CASE
                WHEN status = 'diterima' THEN berat_kg
                ELSE 0
            END
        ), 0) AS total_berat

     FROM setoran_sampah"
);

if (!$query_statistik) {
    die("Gagal mengambil statistik setoran.");
}

$statistik = mysqli_fetch_assoc($query_statistik);


// ========================================
// SETORAN TERBARU
// ========================================

$query_setoran = mysqli_query(
    $conn,
    "SELECT
        s.id,
        s.tanggal_setor,
        s.berat_kg,
        s.total_harga,
        s.status,
        u.nama_lengkap,
        k.nama_kategori

     FROM setoran_sampah s

     LEFT JOIN users u
        ON s.user_id = u.id

     LEFT JOIN kategori_sampah k
        ON s.kategori_id = k.id

     ORDER BY s.id DESC
     LIMIT 8"
);

if (!$query_setoran) {
    die("Gagal mengambil data setoran terbaru.");
}

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <link rel="icon" type="image/png" href="../assets/images/logo-kopling-berjaya.png">

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard Petugas - Bank Sampah Digital</title>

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
   SIDEBAR PETUGAS - SAMA PERSIS DENGAN ADMIN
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

    background: linear-gradient(
        180deg,
        #071F33 0%,
        #0B2D46 100%
    ) !important;

    border-right: none !important;

    z-index: 1000 !important;

    display: flex !important;
    flex-direction: column !important;

    overflow-y: scroll !important;
    overflow-x: hidden !important;

    box-sizing: border-box !important;
}

/* SCROLLBAR */
.admin-sidebar {
    scrollbar-color: #9fb0ba #ffffff;
}

/* BRAND */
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


/* NAVIGASI */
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

/* =========================================
   UKURAN SIDEBAR DAN KONTEN LAPTOP
   ========================================= */

@media (min-width: 801px) {

    .admin-sidebar {
        position: fixed !important;
        left: 0 !important;
        top: 0 !important;
        bottom: 0 !important;

        width: 250px !important;
        height: 100vh !important;

        transform: none !important;
    }

    .admin-main {
        margin-left: 250px !important;
        width: calc(100% - 250px) !important;
        min-height: 100vh;
        box-sizing: border-box;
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
           HEADER DASHBOARD
        ======================================== */

        .petugas-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 28px;
        }

        .petugas-heading-left {
            min-width: 0;
        }

        .petugas-title-row {
            display: flex;
            align-items: center;
            gap: 12px;
        }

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


        /* ========================================
           NOTIFIKASI
        ======================================== */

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

        .petugas-notification-icon {
            font-size: 21px;
        }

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

        .petugas-stat-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 37px;
            height: 37px;
            margin-top: 15px;
            border-radius: 10px;
            background: #EAF4F6;
            font-size: 18px;
        }

        .petugas-stat-card:nth-child(2)::before {
            background: linear-gradient(180deg, #E49A0F, #F5BD48);
        }

        .petugas-stat-card:nth-child(2) .petugas-stat-icon {
            background: #FFF4DF;
        }

        .petugas-stat-card:nth-child(3)::before {
            background: linear-gradient(180deg, #0D9488, #34BFA8);
        }

        .petugas-stat-card:nth-child(3) .petugas-stat-icon {
            background: #E2F5F1;
        }

        .petugas-stat-card:nth-child(4)::before {
            background: linear-gradient(180deg, #E05252, #F58B8B);
        }

        .petugas-stat-card:nth-child(4) .petugas-stat-icon {
            background: #FDECEC;
        }


        /* ========================================
           TOTAL BERAT
        ======================================== */

        .petugas-berat-card {
            position: relative;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            overflow: hidden;
            margin-bottom: 28px;
            padding: 26px 30px;
            border-radius: 16px;
            background: linear-gradient(115deg, #0B354D, #117F91, #17B8C8);
            color: #FFFFFF;
            box-shadow: 0 7px 20px rgba(11,53,77,.13);
        }

        .petugas-berat-card span {
            display: block;
            color: rgba(255,255,255,.82);
            font-size: 13px;
            font-weight: 600;
        }

        .petugas-berat-card h2 {
            margin: 10px 0 7px;
            color: #FFFFFF;
            font-size: 34px;
            font-weight: 800;
        }

        .petugas-berat-card p {
            margin: 0;
            color: rgba(255,255,255,.78);
            font-size: 12px;
        }

        .petugas-berat-icon {
            display: flex !important;
            align-items: center;
            justify-content: center;
            width: 75px;
            height: 75px;
            flex-shrink: 0;
            border-radius: 20px;
            background: rgba(255,255,255,.15);
            color: #FFFFFF !important;
            font-size: 43px !important;
        }


        /* ========================================
           BAGIAN SETORAN TERBARU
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

        .btn-lihat-setoran {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 15px;
            border-radius: 9px;
            background: linear-gradient(110deg, #0B354D, #159BAE);
            color: #FFFFFF;
            font-size: 12px;
            font-weight: 600;
            text-decoration: none;
            white-space: nowrap;
            transition: .25s ease;
        }

        .btn-lihat-setoran:hover {
            background: linear-gradient(110deg, #082B40, #117F91);
            color: #FFFFFF;
            transform: translateY(-2px);
        }


        /* ========================================
           TABEL
        ======================================== */

        .petugas-table-container {
            width: 100%;
            overflow-x: auto;
            border: 1px solid #E2EDF0;
            border-radius: 11px;
            -webkit-overflow-scrolling: touch;
        }

        .petugas-table {
            width: 100%;
            min-width: 850px;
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

        .petugas-table tbody tr:hover {
            background: #F2F9FA;
        }

        .petugas-table tbody tr:last-child td {
            border-bottom: none;
        }

        .petugas-status {
            display: inline-flex;
            align-items: center;
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }

        .petugas-status.menunggu {
            background: #FFF4DF;
            color: #B7791F;
        }

        .petugas-status.diterima {
            background: #E2F5F1;
            color: #087C72;
        }

        .petugas-status.ditolak {
            background: #FCEBEC;
            color: #B42318;
        }

        .petugas-empty {
            padding: 35px 20px !important;
            text-align: center;
            color: #81939B !important;
        }


        /* ========================================
           RESPONSIVE TABLET
        ======================================== */

        @media (max-width: 1100px) {

            .admin-content {
                padding: 30px;
            }

            .petugas-statistics {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }


        /* ========================================
           RESPONSIVE HP DAN SIDEBAR
        ======================================== */

        @media (max-width: 800px) {

            body {
                overflow-x: hidden;
            }

            .admin-sidebar {
                position: fixed !important;
                top: 0 !important;
                left: 0 !important;
                width: 250px !important;
                height: 100vh !important;
                z-index: 1001 !important;
                transform: translateX(-100%) !important;
                transition: transform .3s ease !important;
                overflow-y: auto !important;
            }

            .admin-sidebar.open {
                transform: translateX(0) !important;
            }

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
                min-height: 100vh;
            }

            .admin-content {
                width: 100%;
                padding: 22px 20px 30px !important;
            }

            .mobile-menu-button {
                display: inline-flex !important;
            }

            .petugas-header {
                align-items: flex-start;
            }

            .petugas-header h1 {
                font-size: 25px;
            }

            .petugas-header p {
                font-size: 12px;
            }

            .petugas-welcome {
                display: none;
            }

            .petugas-statistics {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 12px;
            }

            .petugas-stat-card {
                padding: 17px 14px 16px 19px;
            }

            .petugas-stat-number {
                font-size: 25px;
            }

            .petugas-berat-card {
                padding: 22px;
            }

            .petugas-berat-card h2 {
                font-size: 29px;
            }

        }


        /* ========================================
           RESPONSIVE HP KECIL
        ======================================== */

        @media (max-width: 480px) {

            .admin-content {
                padding: 18px 14px 25px !important;
            }

            .petugas-header {
                gap: 10px;
                margin-bottom: 22px;
            }

            .petugas-header h1 {
                font-size: 22px;
            }

            .petugas-header p {
                font-size: 11px;
            }

            .mobile-menu-button {
                width: 40px;
                height: 40px;
                flex-basis: 40px;
                font-size: 21px;
            }

            .petugas-notification-link {
                width: 40px;
                height: 40px;
            }

            .petugas-statistics {
                gap: 10px;
            }

            .petugas-stat-card {
                padding: 15px 11px 15px 15px;
                border-radius: 12px;
            }

            .petugas-stat-label {
                font-size: 10px;
                margin-bottom: 10px;
            }

            .petugas-stat-number {
                font-size: 22px;
            }

            .petugas-stat-icon {
                width: 32px;
                height: 32px;
                font-size: 15px;
                margin-top: 12px;
            }

            .petugas-berat-card {
                padding: 19px;
                border-radius: 13px;
            }

            .petugas-berat-card h2 {
                font-size: 25px;
            }

            .petugas-berat-card p {
                font-size: 10px;
                line-height: 1.5;
            }

            .petugas-berat-icon {
                width: 52px;
                height: 52px;
                border-radius: 14px;
                font-size: 29px !important;
            }

            .petugas-setoran-section {
                padding: 15px;
            }

            .petugas-section-heading {
                align-items: flex-start;
                flex-direction: column;
            }

            .petugas-section-heading h2 {
                font-size: 17px;
            }

            .btn-lihat-setoran {
                width: 100%;
                box-sizing: border-box;
            }

        }
        @media (max-width: 800px) {

    .petugas-header {
        align-items: center;
    }

    .petugas-header-right {
        display: flex;
        align-items: center;
        gap: 6px;
        flex-shrink: 0;
    }

    .mobile-menu-button {
        display: inline-flex !important;
        width: 40px;
        height: 40px;
        flex: 0 0 40px;
        font-size: 21px;
        border-radius: 11px;
    }

    .petugas-notification-link {
        width: 40px;
        height: 40px;
    }

    .petugas-welcome {
        display: none;
    }

}

    </style>

</head>

<body>

<!-- ========================================
     OVERLAY SIDEBAR
======================================== -->

<div class="sidebar-overlay" id="sidebarOverlay"></div>


<!-- ========================================
     SIDEBAR PETUGAS
======================================== -->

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

        <div class="sidebar-section-title">
            Utama
        </div>

        <a href="dashboard.php" class="sidebar-link active">
            <span class="sidebar-icon">🏠</span>
            <span>Dashboard</span>
        </a>


        <div class="sidebar-section-title">
            Pengelolaan
        </div>

        <a href="setoran.php" class="sidebar-link">
            <span class="sidebar-icon">📦</span>
            <span>Data Setoran</span>
        </a>

        <a href="notifikasi.php" class="sidebar-link">
            <span class="sidebar-icon">🔔</span>
            <span>Notifikasi</span>
        </a>


        <div class="sidebar-section-title">
            Akun
        </div>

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


<!-- ========================================
     KONTEN UTAMA
======================================== -->

<main class="admin-main">

    <div class="admin-content">


        <!-- ========================================
             HEADER
        ======================================== -->

        <div class="petugas-header">

            <div class="petugas-heading-left">

                <div class="petugas-title-row">

                    <h1>Dashboard Petugas</h1>

                </div>

                <p>
                    Selamat datang! Kelola dan verifikasi setoran sampah warga.
                </p>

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


        <!-- ========================================
             STATISTIK
        ======================================== -->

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


        <!-- ========================================
             TOTAL BERAT
        ======================================== -->

        <div class="petugas-berat-card">

            <div>

                <span>Total Sampah Diterima</span>

                <h2>
                    <?= number_format((float) $statistik['total_berat'], 2, ',', '.'); ?> Kg
                </h2>

                <p>
                    Akumulasi berat seluruh setoran yang sudah diterima.
                </p>

            </div>

            <span class="petugas-berat-icon">♻</span>

        </div>


        <!-- ========================================
             SETORAN TERBARU
        ======================================== -->

        <section class="petugas-setoran-section">

            <div class="petugas-section-heading">

                <div>

                    <h2>Setoran Terbaru</h2>

                    <p>
                        Daftar pengajuan setoran sampah dari warga.
                    </p>

                </div>

                <a href="setoran.php" class="btn-lihat-setoran">
                    Lihat Semua Setoran →
                </a>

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
                            <th>Total Harga</th>
                            <th>Status</th>
                        </tr>

                    </thead>


                    <tbody>

                        <?php if (mysqli_num_rows($query_setoran) > 0): ?>

                            <?php $no = 1; ?>

                            <?php while ($setoran = mysqli_fetch_assoc($query_setoran)): ?>

                                <tr>

                                    <td><?= $no++; ?></td>

                                    <td>
                                        <?= htmlspecialchars($setoran['nama_lengkap'] ?? '-', ENT_QUOTES, 'UTF-8'); ?>
                                    </td>

                                    <td>
                                        <?= htmlspecialchars($setoran['nama_kategori'] ?? '-', ENT_QUOTES, 'UTF-8'); ?>
                                    </td>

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

                                    <td>
                                        <?= number_format((float) $setoran['berat_kg'], 2, ',', '.'); ?> Kg
                                    </td>

                                    <td>
                                        Rp <?= number_format((float) $setoran['total_harga'], 0, ',', '.'); ?>
                                    </td>

                                    <td>

                                        <?php if ($setoran['status'] === 'menunggu'): ?>

                                            <span class="petugas-status menunggu">
                                                Menunggu
                                            </span>

                                        <?php elseif ($setoran['status'] === 'diterima'): ?>

                                            <span class="petugas-status diterima">
                                                Diterima
                                            </span>

                                        <?php elseif ($setoran['status'] === 'ditolak'): ?>

                                            <span class="petugas-status ditolak">
                                                Ditolak
                                            </span>

                                        <?php else: ?>

                                            <span class="petugas-status">
                                                <?= htmlspecialchars($setoran['status'] ?? '-', ENT_QUOTES, 'UTF-8'); ?>
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="7" class="petugas-empty">
                                    Belum ada data setoran sampah.
                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

    </div>

</main>


<!-- ========================================
     JAVASCRIPT SIDEBAR
======================================== -->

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
