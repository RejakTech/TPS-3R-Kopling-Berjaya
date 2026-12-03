
<?php
session_start();
date_default_timezone_set('Asia/Jakarta');

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'warga') {
    header("Location: ../auth/login.php");
    exit;
}

include '../config/koneksi.php';

$user_id    = (int) $_SESSION['user_id'];
$nama_warga = htmlspecialchars($_SESSION['nama'] ?? 'Warga', ENT_QUOTES, 'UTF-8');

/* =========================================
   FOTO PROFIL WARGA
========================================= */

$stmt = mysqli_prepare(
    $conn,
    "SELECT foto_profil FROM users WHERE id = ? LIMIT 1"
);

mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);

$data_profil = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
$foto_profil = $data_profil['foto_profil'] ?? '';

mysqli_stmt_close($stmt);

$url_foto_profil = '';

if (!empty($foto_profil)) {
    $url_foto_profil = '../uploads/profil/' . rawurlencode(basename($foto_profil));
}

/* =========================================
   SALAM BERDASARKAN WAKTU
========================================= */

$jam = (int) date('G');

if ($jam < 11) {
    $salam = 'Selamat pagi';
} elseif ($jam < 15) {
    $salam = 'Selamat siang';
} elseif ($jam < 18) {
    $salam = 'Selamat sore';
} else {
    $salam = 'Selamat malam';
}

/* =========================================
   1. NOTIFIKASI TERBARU
========================================= */

$stmt = mysqli_prepare(
    $conn,
    "SELECT id, judul, pesan, tipe, dibaca, tanggal_dibuat, link
     FROM notifikasi
     WHERE user_id = ?
     ORDER BY tanggal_dibuat DESC, id DESC
     LIMIT 3"
);

mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);

$query_notifikasi_terbaru = mysqli_stmt_get_result($stmt);

$notifikasi = [];

while ($row = mysqli_fetch_assoc($query_notifikasi_terbaru)) {
    $notifikasi[] = $row;
}

mysqli_stmt_close($stmt);


/* =========================================
   2. JUMLAH NOTIFIKASI BELUM DIBACA
========================================= */

$stmt = mysqli_prepare(
    $conn,
    "SELECT COUNT(*) AS total
     FROM notifikasi
     WHERE user_id = ? AND dibaca = 0"
);

mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);

$data_notifikasi = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
$jumlah_notifikasi = (int) ($data_notifikasi['total'] ?? 0);

mysqli_stmt_close($stmt);


/* =========================================
   3. SETORAN TERBARU
========================================= */

$stmt = mysqli_prepare(
    $conn,
    "SELECT
        s.id,
        s.tanggal_setor,
        s.berat_kg,
        s.total_harga,
        s.status,
        s.alasan_penolakan,
        k.nama_kategori
     FROM setoran_sampah s
     INNER JOIN kategori_sampah k ON s.kategori_id = k.id
     WHERE s.user_id = ?
     ORDER BY s.id DESC
     LIMIT 1"
);

mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);

$setoran_terbaru = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

mysqli_stmt_close($stmt);


/* =========================================
   4. SALDO TABUNGAN
========================================= */

$stmt = mysqli_prepare(
    $conn,
    "SELECT COALESCE(MAX(saldo), 0) AS saldo
     FROM tabungan_warga
     WHERE user_id = ?"
);

mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);

$data_saldo = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
$saldo = (float) ($data_saldo['saldo'] ?? 0);

mysqli_stmt_close($stmt);


/* =========================================
   5. TOTAL BERAT SETORAN DITERIMA
========================================= */

$stmt = mysqli_prepare(
    $conn,
    "SELECT COALESCE(SUM(berat_kg), 0) AS total_berat
     FROM setoran_sampah
     WHERE user_id = ? AND status = 'diterima'"
);

mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);

$data_setoran = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
$total_berat = (float) ($data_setoran['total_berat'] ?? 0);

mysqli_stmt_close($stmt);


/* =========================================
   6. TOTAL TRANSAKSI TABUNGAN
========================================= */

$stmt = mysqli_prepare(
    $conn,
    "SELECT COUNT(m.id) AS total_transaksi
     FROM mutasi_tabungan m
     INNER JOIN tabungan_warga t ON m.tabungan_id = t.id
     WHERE t.user_id = ?"
);

mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);

$data_transaksi = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
$total_transaksi = (int) ($data_transaksi['total_transaksi'] ?? 0);

mysqli_stmt_close($stmt);


/* =========================================
   7. FORMAT TANGGAL
========================================= */

function tanggalIndonesia($tanggal)
{
    if (!$tanggal) {
        return '-';
    }

    $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April',
        'Mei', 'Juni', 'Juli', 'Agustus',
        'September', 'Oktober', 'November', 'Desember'
    ];

    $waktu = strtotime($tanggal);

    return date('d', $waktu) . ' ' .
        $bulan[(int) date('n', $waktu)] . ' ' .
        date('Y', $waktu);
}


/* =========================================
   8. DAFTAR LAYANAN
========================================= */

$layanan = [
    ['qr_saya.php', 'fa-qrcode', 'QR Code Saya', 'Lihat QR Code keanggotaan untuk proses pengangkutan sampah oleh petugas.', 'Lihat QR Code', true],
    ['ajukan_setoran.php', 'fa-recycle', 'Ajukan Setoran', 'Ajukan penyetoran sampah dan dapatkan saldo tabungan.', 'Mulai Setoran', false],
    ['riwayat_setoran.php', 'fa-box-open', 'Riwayat Setoran', 'Lihat daftar pengajuan dan status setoran sampah.', 'Lihat Riwayat', false],
    ['riwayat_tabungan.php', 'fa-coins', 'Riwayat Tabungan', 'Pantau transaksi masuk dan keluar saldo tabungan.', 'Lihat Transaksi', false],
    ['ajukan_penarikan.php', 'fa-money-bill-transfer', 'Penarikan Tabungan', 'Ajukan pencairan saldo tabungan yang kamu miliki.', 'Ajukan Penarikan', false],
    ['riwayat_penarikan.php', 'fa-clipboard-list', 'Riwayat Penarikan', 'Lihat status pengajuan penarikan saldo tabungan.', 'Lihat Riwayat', false],
];

?>
<!DOCTYPE html>
<html lang="id">

<head>

    <link rel="icon" type="image/png" href="../assets/images/logo-kopling-berjaya.png">

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard Warga - Bank Sampah Digital</title>

    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/warga.css">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>
        /* FOTO PROFIL TOPBAR */

        .topbar-avatar {
            width: 38px;
            height: 38px;
            min-width: 38px;
            border-radius: 50%;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .topbar-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            border-radius: 50%;
        }

        /* TAMPILAN HP */

        @media (max-width: 700px) {

            .topbar-actions {
                display: flex;
                align-items: center;
                justify-content: flex-end;
                gap: 10px;
                flex-shrink: 0;
            }

            .topbar-profile {
                display: flex !important;
                align-items: center;
                justify-content: center;
                width: 40px;
                height: 40px;
                min-width: 40px;
                padding: 0 !important;
                border-radius: 50%;
                overflow: hidden;
            }

            .topbar-profile span {
                display: none;
            }

            .topbar-avatar {
                width: 40px;
                height: 40px;
                min-width: 40px;
                margin: 0;
            }

        }
    </style>

</head>

<body>

<div class="dashboard-layout">

    <!-- =================================
         SIDEBAR
    ================================== -->

    <aside class="warga-sidebar" id="wargaSidebar">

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

            <a href="dashboard.php" class="sidebar-link active">
                <span class="sidebar-icon">🏠</span>
                <span>Dashboard</span>
            </a>

            <div class="sidebar-section-title">Layanan Warga</div>

            <a href="qr_saya.php" class="sidebar-link">
                <span class="sidebar-icon">▣</span>
                <span>QR Code Saya</span>
            </a>

            <a href="ajukan_setoran.php" class="sidebar-link">
                <span class="sidebar-icon">♻️</span>
                <span>Ajukan Setoran</span>
            </a>

            <a href="riwayat_setoran.php" class="sidebar-link">
                <span class="sidebar-icon">📦</span>
                <span>Riwayat Setoran</span>
            </a>

            <a href="riwayat_tabungan.php" class="sidebar-link">
                <span class="sidebar-icon">💰</span>
                <span>Riwayat Tabungan</span>
            </a>

            <a href="ajukan_penarikan.php" class="sidebar-link">
                <span class="sidebar-icon">💸</span>
                <span>Penarikan Tabungan</span>
            </a>

            <a href="riwayat_penarikan.php" class="sidebar-link">
                <span class="sidebar-icon">📋</span>
                <span>Riwayat Penarikan</span>
            </a>

            <a href="notifikasi.php" class="sidebar-link">

                <span class="sidebar-icon">🔔</span>
                <span>Notifikasi</span>

                <?php if ($jumlah_notifikasi > 0): ?>
                    <span class="sidebar-badge">
                        <?= $jumlah_notifikasi > 99 ? '99+' : $jumlah_notifikasi; ?>
                    </span>
                <?php endif; ?>

            </a>

            <div class="sidebar-section-title">Akun</div>

            <a href="profil.php" class="sidebar-link">
                <span class="sidebar-icon">⚙️</span>
                <span>Profil Saya</span>
            </a>

            <a href="aktivitas.php" class="sidebar-link">
                <span class="sidebar-icon">🕘</span>
                <span>Aktivitas Saya</span>
            </a>

            <a href="../auth/logout.php" class="sidebar-link sidebar-logout">
                <span class="sidebar-icon">🚪</span>
                <span>Logout</span>
            </a>

        </nav>

    </aside>

    <div class="sidebar-overlay" id="sidebarOverlay"></div>


    <!-- =================================
         KONTEN DASHBOARD
    ================================== -->

    <main class="main-area">

        <!-- =================================
             TOPBAR
        ================================== -->

        <header class="topbar">

            <div class="topbar-title">
                <h1>Dashboard Warga</h1>
                <p>Selamat datang kembali! Pantau aktivitas bank sampah kamu.</p>
            </div>

            <div class="topbar-actions">

                <!-- NOTIFIKASI -->
                <a
                    href="notifikasi.php"
                    class="notification-button"
                    title="Notifikasi"
                    aria-label="Notifikasi"
                >

                    <i class="fa-solid fa-bell gradient-icon"></i>

                    <?php if ($jumlah_notifikasi > 0): ?>
                        <span class="notification-badge">
                            <?= $jumlah_notifikasi > 99 ? '99+' : $jumlah_notifikasi; ?>
                        </span>
                    <?php endif; ?>

                </a>

                <!-- FOTO PROFIL -->
                <a href="profil.php" class="topbar-profile">

                    <div class="topbar-avatar">

                        <?php if (!empty($url_foto_profil)): ?>

                            <img
                                src="<?= htmlspecialchars($url_foto_profil, ENT_QUOTES, 'UTF-8'); ?>"
                                alt="Foto Profil"
                            >

                        <?php else: ?>

                            <?= htmlspecialchars(
                                strtoupper(mb_substr($_SESSION['nama'] ?? 'W', 0, 1, 'UTF-8')),
                                ENT_QUOTES,
                                'UTF-8'
                            ); ?>

                        <?php endif; ?>

                    </div>

                    <span><?= $nama_warga; ?></span>

                </a>

                <!-- MENU HAMBURGER -->
                <button
                    type="button"
                    class="mobile-menu-button"
                    id="mobileMenuButton"
                    aria-label="Buka menu"
                    aria-expanded="false"
                >
                    ☰
                </button>

            </div>

        </header>


        <!-- =================================
             BANNER
        ================================== -->

        <section class="wd-banner">

            <div class="wd-banner-text">

                <span class="wd-banner-tag">
                    <i class="fa-solid fa-recycle"></i>
                    Bank Sampah Digital
                </span>

                <h2><?= $salam; ?>, <?= $nama_warga; ?>!</h2>

                <p>
                    Terima kasih sudah menjadi bagian dari gerakan peduli lingkungan.
                    Yuk, kelola sampah menjadi sesuatu yang lebih bermanfaat!
                </p>

            </div>

            <div class="wd-banner-actions">

                <a href="ajukan_setoran.php" class="wd-btn wd-btn-light">
                    <i class="fa-solid fa-recycle"></i>
                    Ajukan Setoran
                </a>

                <a href="qr_saya.php" class="wd-btn wd-btn-glass">
                    <i class="fa-solid fa-qrcode"></i>
                    QR Code Saya
                </a>

            </div>

        </section>


        <!-- =================================
             RINGKASAN
        ================================== -->

        <div class="wd-heading">
            <h2>Ringkasan Aktivitas</h2>
            <p>Informasi tabungan dan aktivitas bank sampah kamu.</p>
        </div>

        <section class="wd-stats">

            <div class="wd-stat">

                <div class="wd-stat-icon">
                    <i class="fa-solid fa-wallet gradient-icon"></i>
                </div>

                <div class="wd-stat-info">
                    <span>Saldo Tabungan</span>
                    <strong>Rp <?= number_format($saldo, 0, ',', '.'); ?></strong>
                </div>

            </div>

            <div class="wd-stat">

                <div class="wd-stat-icon">
                    <i class="fa-solid fa-recycle gradient-icon green"></i>
                </div>

                <div class="wd-stat-info">
                    <span>Total Sampah Diterima</span>
                    <strong><?= number_format($total_berat, 2, ',', '.'); ?> Kg</strong>
                </div>

            </div>

            <div class="wd-stat">

                <div class="wd-stat-icon">
                    <i class="fa-solid fa-chart-column gradient-icon blue"></i>
                </div>

                <div class="wd-stat-info">
                    <span>Total Transaksi</span>
                    <strong><?= number_format($total_transaksi, 0, ',', '.'); ?></strong>
                </div>

            </div>

        </section>


        <!-- =================================
             SETORAN + NOTIFIKASI
        ================================== -->

        <section class="wd-grid">

            <!-- SETORAN TERBARU -->
            <div class="wd-panel">

                <div class="wd-panel-head">

                    <h3>
                        <i class="fa-solid fa-box-open gradient-icon"></i>
                        Setoran Terbaru
                    </h3>

                    <a href="riwayat_setoran.php">Lihat Semua →</a>

                </div>

                <div class="wd-panel-body">

                    <?php if ($setoran_terbaru): ?>

                        <div class="wd-setoran-top">

                            <div class="wd-setoran-icon">
                                <i class="fa-solid fa-recycle gradient-icon"></i>
                            </div>

                            <div>

                                <strong class="wd-setoran-name">
                                    <?= htmlspecialchars($setoran_terbaru['nama_kategori'], ENT_QUOTES, 'UTF-8'); ?>
                                </strong>

                                <span class="wd-setoran-meta">
                                    <?= tanggalIndonesia($setoran_terbaru['tanggal_setor']); ?>
                                    ·
                                    <?= number_format((float) $setoran_terbaru['berat_kg'], 2, ',', '.'); ?> Kg
                                </span>

                            </div>

                        </div>

                        <div class="wd-setoran-bottom">

                            <?php if ($setoran_terbaru['status'] === 'menunggu'): ?>

                                <span class="wd-badge menunggu">
                                    <i class="fa-solid fa-hourglass-half"></i>
                                    Menunggu Verifikasi
                                </span>

                            <?php elseif ($setoran_terbaru['status'] === 'diterima'): ?>

                                <span class="wd-badge diterima">
                                    <i class="fa-solid fa-circle-check"></i>
                                    Diterima
                                </span>

                                <strong class="wd-setoran-price">
                                    Rp <?= number_format((float) $setoran_terbaru['total_harga'], 0, ',', '.'); ?>
                                </strong>

                            <?php elseif ($setoran_terbaru['status'] === 'ditolak'): ?>

                                <span class="wd-badge ditolak">
                                    <i class="fa-solid fa-circle-xmark"></i>
                                    Ditolak
                                </span>

                                <?php if (!empty($setoran_terbaru['alasan_penolakan'])): ?>

                                    <div class="wd-reason">
                                        <strong>Alasan:</strong>
                                        <?= htmlspecialchars($setoran_terbaru['alasan_penolakan'], ENT_QUOTES, 'UTF-8'); ?>
                                    </div>

                                <?php endif; ?>

                            <?php endif; ?>

                        </div>

                    <?php else: ?>

                        <div class="wd-empty">

                            <div class="wd-empty-icon">
                                <i class="fa-solid fa-recycle gradient-icon"></i>
                            </div>

                            <strong>Belum Ada Setoran</strong>

                            <p>Kamu belum mengajukan setoran sampah.</p>

                            <a href="ajukan_setoran.php" class="wd-empty-btn">
                                Ajukan Setoran
                                <i class="fa-solid fa-arrow-right"></i>
                            </a>

                        </div>

                    <?php endif; ?>

                </div>

            </div>


            <!-- NOTIFIKASI TERBARU -->
            <div class="wd-panel">

                <div class="wd-panel-head">

                    <h3>
                        <i class="fa-solid fa-bell gradient-icon"></i>
                        Notifikasi Terbaru
                    </h3>

                    <a href="notifikasi.php">Lihat Semua →</a>

                </div>

                <div class="wd-panel-body">

                    <?php if (count($notifikasi) > 0): ?>

                        <?php foreach ($notifikasi as $notif): ?>

                            <?php

                            if ($notif['tipe'] === 'sukses') {
                                $ikon_notif = 'fa-circle-check';
                                $warna_notif = 'green';
                            } elseif ($notif['tipe'] === 'peringatan') {
                                $ikon_notif = 'fa-triangle-exclamation';
                                $warna_notif = 'amber';
                            } else {
                                $ikon_notif = 'fa-circle-info';
                                $warna_notif = '';
                            }

                            ?>

                            <div class="wd-notif <?= (int) $notif['dibaca'] === 0 ? 'unread' : ''; ?>">

                                <div class="wd-notif-icon <?= htmlspecialchars($notif['tipe'], ENT_QUOTES, 'UTF-8'); ?>">

                                    <i class="fa-solid <?= $ikon_notif; ?> gradient-icon <?= $warna_notif; ?>"></i>

                                </div>

                                <div class="wd-notif-body">

                                    <strong>
                                        <?= htmlspecialchars($notif['judul'], ENT_QUOTES, 'UTF-8'); ?>
                                    </strong>

                                    <p>
                                        <?= htmlspecialchars($notif['pesan'], ENT_QUOTES, 'UTF-8'); ?>
                                    </p>

                                    <small>
                                        <?= date('d/m/Y H:i', strtotime($notif['tanggal_dibuat'])); ?>
                                    </small>

                                </div>

                                <?php if ((int) $notif['dibaca'] === 0): ?>
                                    <span class="wd-notif-dot" title="Belum dibaca"></span>
                                <?php endif; ?>

                            </div>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <div class="wd-notif-empty">
                            Belum ada notifikasi terbaru.
                        </div>

                    <?php endif; ?>

                </div>

            </div>

        </section>


        <!-- =================================
             LAYANAN
        ================================== -->

        <div class="wd-heading">
            <h2>Layanan Bank Sampah</h2>
            <p>Pilih layanan yang ingin kamu gunakan.</p>
        </div>

        <section class="wd-services">

            <?php foreach ($layanan as $item): ?>

                <a href="<?= $item[0]; ?>" class="wd-service <?= $item[5] ? 'utama' : ''; ?>">

                    <div class="wd-service-icon">
                        <i class="fa-solid <?= $item[1]; ?> gradient-icon"></i>
                    </div>

                    <h3><?= $item[2]; ?></h3>

                    <p><?= $item[3]; ?></p>

                    <span class="wd-service-link">
                        <?= $item[4]; ?>
                        <i class="fa-solid fa-arrow-right"></i>
                    </span>

                </a>

            <?php endforeach; ?>

        </section>


        <!-- FOOTER -->
        <footer class="dashboard-footer">
            © <?= date('Y'); ?> Bank Sampah Digital. Bersama Jaga Lingkungan.
        </footer>

    </main>

</div>


<!-- =================================
     JAVASCRIPT SIDEBAR
================================== -->

<script>

document.addEventListener('DOMContentLoaded', function () {

    const menuButton = document.getElementById('mobileMenuButton');
    const sidebar = document.getElementById('wargaSidebar');
    const overlay = document.getElementById('sidebarOverlay');

    if (!menuButton || !sidebar || !overlay) {
        return;
    }

    function setSidebar(open) {

        sidebar.classList.toggle('open', open);
        overlay.classList.toggle('show', open);

        menuButton.innerHTML = open ? '✕' : '☰';

        menuButton.setAttribute(
            'aria-expanded',
            open ? 'true' : 'false'
        );

    }

    menuButton.addEventListener('click', function () {

        setSidebar(!sidebar.classList.contains('open'));

    });

    overlay.addEventListener('click', function () {

        setSidebar(false);

    });

    sidebar.querySelectorAll('.sidebar-link').forEach(function (link) {

        link.addEventListener('click', function () {

            setSidebar(false);

        });

    });

    window.addEventListener('resize', function () {

        if (window.innerWidth > 700) {
            setSidebar(false);
        }

    });

});

</script>

</body>
</html>
