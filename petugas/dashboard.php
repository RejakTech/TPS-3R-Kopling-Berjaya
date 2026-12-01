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
    <link rel="stylesheet" href="../assets/css/petugas.css">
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