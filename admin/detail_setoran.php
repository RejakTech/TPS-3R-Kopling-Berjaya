<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit;
}

include '../config/koneksi.php';

// Token keamanan
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Ambil ID setoran
$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id <= 0) {
    header("Location: setoran.php");
    exit;
}

// Ambil detail setoran
$query = mysqli_prepare(
    $conn,
    "SELECT
        s.*,
        u.nama_lengkap,
        u.username,
        k.nama_kategori
     FROM setoran_sampah s
     INNER JOIN users u ON s.user_id = u.id
     INNER JOIN kategori_sampah k ON s.kategori_id = k.id
     WHERE s.id = ?
     LIMIT 1"
);

mysqli_stmt_bind_param($query, "i", $id);
mysqli_stmt_execute($query);

$result = mysqli_stmt_get_result($query);
$setoran = mysqli_fetch_assoc($result);

mysqli_stmt_close($query);

if (!$setoran) {
    header("Location: setoran.php");
    exit;
}

// Kelas warna badge status
if ($setoran['status'] === 'menunggu') {
    $status_class = 'status-setoran-menunggu';
} elseif ($setoran['status'] === 'ditolak') {
    $status_class = 'status-setoran-ditolak';
} else {
    $status_class = 'status-setoran-diterima';
}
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

/* =========================================
   DETAIL SETORAN
   NAVY - TEAL - CYAN
   KONSISTEN DENGAN HALAMAN PENARIKAN
========================================= */

* {
    box-sizing: border-box;
}

html,
body {
    width: 100%;
    min-height: 100%;
    margin: 0;
}

body {
    background: #f4f9f8;
    overflow-x: hidden;
}

/* AREA KONTEN */

.admin-main {
    margin-left: 250px;
    width: calc(100% - 250px);
    min-height: 100vh;
    background: #f4f9f8;
    box-sizing: border-box;
    overflow-x: hidden;
}

.admin-content {
    width: 100%;
    max-width: none;
    margin: 0;
    padding: 38px 42px;
    box-sizing: border-box;
}

.setoran-page {
    width: 100%;
    max-width: none;
    min-width: 0;
    margin: 0;
}

/* HEADER */

.admin-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 28px;
}

.admin-heading h1 {
    margin: 0;
    color: #0B4650;
    font-size: 29px;
    font-weight: 700;
    line-height: 1.3;
}

.admin-heading p {
    margin: 6px 0 0;
    color: #718995;
    font-size: 13px;
    line-height: 1.6;
}

/* TOMBOL KEMBALI */

.btn-batal-petugas {
    flex-shrink: 0;
    align-self: center;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    min-height: 40px;
    padding: 10px 18px;
    border-radius: 9px;
    background: linear-gradient(110deg, #0B354D, #17B8C8);
    color: #fff;
    text-decoration: none;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
    box-shadow: 0 4px 12px rgba(11, 53, 77, .13);
    transition: .2s ease;
}

.btn-batal-petugas:hover {
    background: linear-gradient(110deg, #082B40, #109EAF);
    color: #fff;
    transform: translateY(-2px);
}

/* KARTU UTAMA */

.petugas-form-container {
    width: 100%;
    padding: 30px;
    margin-bottom: 25px;
    background: #fff;
    border: 1px solid #E1EAED;
    border-radius: 14px;
    box-shadow: 0 4px 15px rgba(11, 45, 70, .045);
}

.petugas-form-heading {
    margin-bottom: 24px;
    padding-bottom: 18px;
    border-bottom: 1px solid #EDF2F3;
}

.petugas-form-heading h2 {
    margin: 0 0 6px;
    color: #0B4650;
    font-size: 20px;
    font-weight: 700;
}

.petugas-form-heading p {
    margin: 0;
    color: #718995;
    font-size: 13px;
    line-height: 1.6;
}

/* GRID DETAIL */

.detail-setoran-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
    margin-bottom: 26px;
}

.detail-setoran-item {
    position: relative;
    min-width: 0;
    padding: 16px 18px 16px 22px;
    background: #F7FBFC;
    border: 1px solid #E1EAED;
    border-radius: 12px;
    overflow: hidden;
    transition: .2s ease;
}

.detail-setoran-item::before {
    content: "";
    position: absolute;
    top: 0;
    left: 0;
    width: 4px;
    height: 100%;
    background: linear-gradient(180deg, #159BAE, #17B8C8);
}

.detail-setoran-item:hover {
    border-color: #C9E1E6;
    box-shadow: 0 6px 16px rgba(11, 45, 70, .06);
    transform: translateY(-2px);
}

.detail-setoran-item span {
    display: block;
    margin-bottom: 6px;
    color: #718995;
    font-size: 11px;
    font-weight: 600;
    letter-spacing: .4px;
    text-transform: uppercase;
}

.detail-setoran-item strong {
    display: block;
    color: #0B4650;
    font-size: 15px;
    font-weight: 700;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

/* TOTAL NILAI (SOROTAN) */

.detail-setoran-total {
    grid-column: 1 / -1;
    padding: 22px 24px 22px 28px;
    background: linear-gradient(110deg, #0B354D, #159BAE 70%, #17B8C8);
    border: none;
}

.detail-setoran-total::before {
    background: rgba(255, 255, 255, .45);
}

.detail-setoran-item.detail-setoran-total span {
    color: rgba(255, 255, 255, .8);
}

.detail-setoran-item.detail-setoran-total strong {
    color: #fff;
    font-size: 28px;
}

/* CATATAN */

.detail-setoran-note {
    grid-column: 1 / -1;
}

.detail-setoran-note strong {
    font-weight: 500;
    color: #315A69;
}

/* BADGE STATUS */

.status-setoran-badge {
    display: inline-flex;
    align-items: center;
    padding: 6px 13px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 700;
    font-style: normal;
    line-height: 1.4;
}

.status-setoran-menunggu {
    background: #FFF3D5;
    color: #95620B;
}

.status-setoran-diterima {
    background: #E2F5F1;
    color: #087C72;
}

.status-setoran-ditolak {
    background: #FCEBEC;
    color: #B42318;
}

/* ALASAN PENOLAKAN */

.petugas-alasan-ditolak {
    margin-bottom: 26px;
    padding: 20px;
    background: #FEF5F5;
    border: 1px solid #F4CACA;
    border-radius: 12px;
}

.petugas-alasan-ditolak-heading {
    display: flex;
    align-items: center;
    gap: 13px;
    margin-bottom: 14px;
}

.petugas-alasan-icon {
    flex: 0 0 34px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 34px;
    height: 34px;
    border-radius: 50%;
    background: linear-gradient(110deg, #D84B4B, #ED7777);
    color: #fff;
    font-size: 16px;
    font-weight: 700;
}

.petugas-alasan-ditolak-heading h4 {
    margin: 0 0 2px;
    color: #A52B2B;
    font-size: 15px;
    font-weight: 700;
}

.petugas-alasan-ditolak-heading p {
    margin: 0;
    color: #B86B6B;
    font-size: 12px;
}

.petugas-alasan-ditolak-content {
    padding: 14px 16px;
    background: #fff;
    border: 1px solid #F4D6D6;
    border-radius: 9px;
    color: #6B3A3A;
    font-size: 13px;
    line-height: 1.7;
    overflow-wrap: anywhere;
}

/* AREA AKSI VERIFIKASI */

.detail-setoran-actions {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
    align-items: stretch;
}

.detail-setoran-actions form {
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    gap: 14px;
    padding: 20px;
    border-radius: 12px;
}

.detail-setoran-actions form:first-child {
    background: #F0FAF8;
    border: 1px solid #BFE6DF;
}

.detail-setoran-actions form:last-child {
    background: #FEF7F7;
    border: 1px solid #F4D6D6;
}

/* TOMBOL TERIMA / TOLAK */

.btn-terima-setoran,
.btn-tolak-setoran {
    width: 100%;
    min-height: 44px;
    padding: 11px 18px;
    border: none;
    border-radius: 10px;
    color: #fff;
    font-family: inherit;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    transition: .2s ease;
}

.btn-terima-setoran {
    background: linear-gradient(110deg, #0D9488, #34BFA8);
    box-shadow: 0 4px 12px rgba(13, 148, 136, .22);
}

.btn-tolak-setoran {
    background: linear-gradient(110deg, #D84B4B, #ED7777);
    box-shadow: 0 4px 12px rgba(216, 75, 75, .2);
}

.btn-terima-setoran:hover,
.btn-tolak-setoran:hover {
    opacity: .9;
    transform: translateY(-2px);
}

.btn-terima-setoran:active,
.btn-tolak-setoran:active {
    transform: translateY(0);
}

button:disabled {
    opacity: .6;
    cursor: not-allowed;
}

/* FORM ALASAN PENOLAKAN */

.petugas-alasan-group {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.petugas-alasan-group label {
    color: #0B4650;
    font-size: 13px;
    font-weight: 700;
}

.petugas-alasan-group label span {
    color: #D84B4B;
}

.petugas-alasan-group textarea {
    width: 100%;
    min-height: 90px;
    padding: 12px 14px;
    border: 1px solid #DCE7EC;
    border-radius: 9px;
    background: #fff;
    color: #344D59;
    font-family: inherit;
    font-size: 13px;
    line-height: 1.6;
    outline: none;
    resize: vertical;
    transition: .2s ease;
}

.petugas-alasan-group textarea:focus {
    border-color: #17AEBE;
    box-shadow: 0 0 0 3px rgba(23, 184, 200, .12);
}

.petugas-alasan-group small {
    color: #91A3AA;
    font-size: 11px;
}

/* ALERT INFO */

.form-alert-success {
    padding: 14px 17px;
    border: 1px solid #b9e7ca;
    border-radius: 10px;
    background: #e5f7eb;
    color: #176b3a;
    font-size: 13px;
    line-height: 1.6;
}

/* TABLET */

@media screen and (max-width: 1100px) {
    .admin-content {
        padding: 30px 25px;
    }
}

/* HP */

@media screen and (max-width: 600px) {
    .admin-heading {
        flex-direction: column;
        align-items: flex-start;
    }

    .petugas-form-container {
        padding: 20px 16px;
        border-radius: 12px;
    }

    .petugas-form-heading h2 {
        font-size: 17px;
    }

    .detail-setoran-grid {
        grid-template-columns: 1fr;
        gap: 11px;
    }

    .detail-setoran-item strong {
        font-size: 14px;
    }

    .detail-setoran-item.detail-setoran-total strong {
        font-size: 23px;
    }

    .detail-setoran-actions form {
        padding: 16px;
    }
}

/* =========================================
   RESPONSIVE SIDEBAR DAN HAMBURGER
========================================= */

.mobile-menu-button {
    display: none !important;
}

/* TAMPILAN HP DAN TABLET */
@media screen and (max-width: 800px) {

    body {
        overflow-x: hidden;
    }

    /* SIDEBAR */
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

    /* OVERLAY */
    .sidebar-overlay {
        display: none !important;
    }

    .sidebar-overlay.show {
        display: block !important;
        position: fixed !important;
        inset: 0 !important;
        background: rgba(4, 25, 39, .55) !important;
        z-index: 1000 !important;
    }

    /* KONTEN */
    .admin-main {
        margin-left: 0 !important;
        width: 100% !important;
        min-height: 100vh;
    }

    .admin-content {
        width: 100% !important;
        padding: 22px 16px !important;
    }

    /* HEADER */
    .admin-heading {
        display: flex !important;
        flex-direction: column !important;
        align-items: stretch !important;
        gap: 13px !important;
        margin-bottom: 22px !important;
    }

    .admin-heading-title {
        width: 100%;
        min-width: 0;
    }

    .admin-title-line {
        display: flex !important;
        align-items: center !important;
        justify-content: space-between !important;
        gap: 12px !important;
        width: 100%;
    }

    .admin-heading h1 {
        font-size: 23px !important;
        line-height: 1.3;
        margin: 0 !important;
    }

    .admin-heading p {
        font-size: 12px !important;
        margin-top: 7px !important;
    }

    /* TOMBOL HAMBURGER */
    .mobile-menu-button {
        display: inline-flex !important;
        position: static !important;
        flex: 0 0 42px !important;
        width: 42px !important;
        height: 42px !important;
        align-items: center !important;
        justify-content: center !important;
        border: none !important;
        border-radius: 10px !important;
        background: linear-gradient(110deg, #0B354D, #17B8C8) !important;
        color: #FFFFFF !important;
        font-size: 23px !important;
        cursor: pointer;
        box-shadow: 0 4px 12px rgba(11, 53, 77, .18);
    }

    /* TOMBOL KEMBALI */
    .btn-batal-petugas {
        align-self: flex-start !important;
        width: auto !important;
    }

    /* AKSI */
    .detail-setoran-actions {
        grid-template-columns: 1fr;
    }
}

/* HP KECIL */
@media screen and (max-width: 380px) {

    .admin-content {
        padding: 18px 12px !important;
    }

    .admin-heading h1 {
        font-size: 20px !important;
    }
}

/* DESKTOP */
@media screen and (min-width: 801px) {

    .mobile-menu-button {
        display: none !important;
    }

    .sidebar-overlay {
        display: none !important;
    }
}
</style>

</head>

<body>

<div class="admin-dashboard">

    <!-- OVERLAY SIDEBAR -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- SIDEBAR KIRI -->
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

        <a href="dashboard.php" class="sidebar-link">
            <span class="sidebar-icon">🏠</span>
            <span>Dashboard</span>
        </a>

        <div class="sidebar-section-title">
            Pengelolaan
        </div>

        <a href="warga.php" class="sidebar-link">
            <span class="sidebar-icon">👥</span>
            <span>Data Warga</span>
        </a>

        <a href="petugas.php" class="sidebar-link">
            <span class="sidebar-icon">👤</span>
            <span>Data Petugas</span>
        </a>

        <a href="kelola_admin.php" class="sidebar-link">
            <span class="sidebar-icon">🛡️</span>
            <span>Kelola Admin</span>
        </a>

        <a href="kategori.php" class="sidebar-link">
            <span class="sidebar-icon">♻️</span>
            <span>Kategori Sampah</span>
        </a>

        <!-- DATA SETORAN AKTIF -->
        <a href="setoran.php" class="sidebar-link active">
            <span class="sidebar-icon">📦</span>
            <span>Data Setoran</span>
        </a>

        <a href="tabungan.php" class="sidebar-link">
            <span class="sidebar-icon">💰</span>
            <span>Tabungan Warga</span>
        </a>

        <a href="mutasi_tabungan.php" class="sidebar-link">
            <span class="sidebar-icon">↕️</span>
            <span>Mutasi Tabungan</span>
        </a>

        <a href="penarikan.php" class="sidebar-link">
            <span class="sidebar-icon">💸</span>
            <span>Penarikan Tabungan</span>
        </a>

        <a href="laporan.php" class="sidebar-link">
            <span class="sidebar-icon">📊</span>
            <span>Laporan</span>
        </a>

        <a href="backup_database.php" class="sidebar-link">
            <span class="sidebar-icon">💾</span>
            <span>Backup Database</span>
        </a>

        <a href="pengumuman.php" class="sidebar-link">
            <span class="sidebar-icon">📢</span>
            <span>Kelola Pengumuman</span>
        </a>

        <a href="log_aktivitas.php" class="sidebar-link">
            <span class="sidebar-icon">📋</span>
            <span>Log Aktivitas</span>
        </a>

        <div class="sidebar-section-title">
            Akun
        </div>

        <a href="profil.php" class="sidebar-link">
            <span class="sidebar-icon">⚙️</span>
            <span>Profil</span>
        </a>

        <a href="ubah_password.php" class="sidebar-link">
            <span class="sidebar-icon">🔑</span>
            <span>Ubah Password</span>
        </a>

    </nav>
</aside>

<!-- KONTEN DETAIL SETORAN -->
<main class="admin-main">
    <div class="admin-content">
        <div class="setoran-page">

            <!-- HEADER -->
            <div class="admin-heading">

                <div class="admin-heading-title">

                    <div class="admin-title-line">
                        <h1>Detail Setoran Sampah</h1>

                        <button
                            type="button"
                            class="mobile-menu-button"
                            id="mobileMenuButton"
                            aria-label="Buka menu"
                        >
                            ☰
                        </button>
                    </div>

                    <p>Periksa informasi setoran warga sebelum melakukan verifikasi.</p>

                </div>

                <a href="setoran.php" class="btn-batal-petugas">
                    ← Kembali ke Data Setoran
                </a>

            </div>

            <div class="petugas-form-container">

                <div class="petugas-form-heading">
                    <h2>Informasi Setoran #<?php echo (int) $setoran['id']; ?></h2>
                    <p>Detail data pengajuan setoran sampah warga.</p>
                </div>

                <div class="detail-setoran-grid">

                    <div class="detail-setoran-item">
                        <span>Nama Warga</span>
                        <strong><?php echo htmlspecialchars($setoran['nama_lengkap']); ?></strong>
                    </div>

                    <div class="detail-setoran-item">
                        <span>Username</span>
                        <strong>@<?php echo htmlspecialchars($setoran['username']); ?></strong>
                    </div>

                    <div class="detail-setoran-item">
                        <span>Kategori Sampah</span>
                        <strong><?php echo htmlspecialchars($setoran['nama_kategori']); ?></strong>
                    </div>

                    <div class="detail-setoran-item">
                        <span>Tanggal Setor</span>
                        <strong><?php echo date('d-m-Y', strtotime($setoran['tanggal_setor'])); ?></strong>
                    </div>

                    <div class="detail-setoran-item">
                        <span>Berat Sampah</span>
                        <strong><?php echo number_format((float)$setoran['berat_kg'], 2, ',', '.'); ?> Kg</strong>
                    </div>

                    <div class="detail-setoran-item">
                        <span>Harga per Kg</span>
                        <strong>Rp <?php echo number_format((float)$setoran['harga_per_kg'], 0, ',', '.'); ?></strong>
                    </div>

                    <div class="detail-setoran-item detail-setoran-total">
                        <span>Total Nilai Setoran</span>
                        <strong>
                            Rp <?php echo number_format((float)$setoran['total_harga'], 0, ',', '.'); ?>
                        </strong>
                    </div>

                    <div class="detail-setoran-item">
                        <span>Status Setoran</span>
                        <strong>
                            <em class="status-setoran-badge <?php echo $status_class; ?>">
                                <?php echo htmlspecialchars(ucfirst($setoran['status'])); ?>
                            </em>
                        </strong>
                    </div>

                    <div class="detail-setoran-item detail-setoran-note">
                        <span>Catatan Warga</span>
                        <strong><?php echo htmlspecialchars($setoran['catatan'] ?: '-'); ?></strong>
                    </div>

                </div>


                <?php if (
                    $setoran['status'] === 'ditolak' &&
                    !empty($setoran['alasan_penolakan'])
                ) : ?>

                    <div class="petugas-alasan-ditolak">

                        <div class="petugas-alasan-ditolak-heading">

                            <span class="petugas-alasan-icon">!</span>

                            <div>
                                <h4>Alasan Penolakan</h4>
                                <p>Catatan dari petugas mengenai pengajuan ini.</p>
                            </div>

                        </div>

                        <div class="petugas-alasan-ditolak-content">

                            <?php echo nl2br(htmlspecialchars($setoran['alasan_penolakan'])); ?>

                        </div>

                    </div>

                <?php endif; ?>


                <?php if ($setoran['status'] === 'menunggu') : ?>

                    <div class="detail-setoran-actions">

                        <form action="proses_verifikasi_setoran.php" method="POST"
                            onsubmit="return confirm('Apakah Anda yakin ingin menerima setoran ini? Saldo warga akan bertambah.');">

                            <input type="hidden" name="id"
                                value="<?php echo (int)$setoran['id']; ?>">

                            <input type="hidden" name="csrf_token"
                                value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

                            <input type="hidden" name="aksi" value="terima">

                            <button type="submit" class="btn-terima-setoran">
                                ✓ Terima Setoran
                            </button>

                        </form>


                        <!-- FORM TOLAK -->
                        <form
                            action="proses_verifikasi_setoran.php"
                            method="POST"
                            onsubmit="return confirm('Apakah Anda yakin ingin menolak setoran ini?');"
                        >

                            <input type="hidden" name="id"
                                value="<?php echo (int)$setoran['id']; ?>">

                            <input type="hidden" name="csrf_token"
                                value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

                            <input type="hidden" name="aksi" value="tolak">

                            <div class="petugas-alasan-group">

                                <label for="alasan_penolakan">
                                    Alasan Penolakan <span>*</span>
                                </label>

                                <textarea
                                    name="alasan_penolakan"
                                    id="alasan_penolakan"
                                    rows="3"
                                    maxlength="1000"
                                    placeholder="Tuliskan alasan penolakan setoran..."
                                    required
                                ></textarea>

                                <small>
                                    Alasan ini akan ditampilkan kepada warga.
                                </small>

                            </div>

                            <button type="submit" class="btn-tolak-setoran">
                                ✕ Tolak Setoran
                            </button>

                        </form>

                    </div>

                <?php else : ?>

                    <div class="form-alert-success">
                        Setoran ini sudah diproses dan tidak dapat diverifikasi kembali.
                    </div>

                <?php endif; ?>

            </div>

        </div> <!-- setoran-page -->
    </div> <!-- admin-content -->
</main>

</div> <!-- admin-dashboard -->

<!-- SCRIPT SIDEBAR HAMBURGER -->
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