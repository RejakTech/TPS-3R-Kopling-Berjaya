<?php
session_start();

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'warga') {
    header("Location: ../auth/login.php");
    exit;
}

include '../config/koneksi.php';

$user_id = (int) $_SESSION['user_id'];
$nama_warga = htmlspecialchars($_SESSION['nama'] ?? 'Warga', ENT_QUOTES, 'UTF-8');
$setoran_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

/* =========================================
   1. AMBIL RIWAYAT SETORAN WARGA
========================================= */

$query = mysqli_prepare(
    $conn,
    "SELECT
        s.*,
        k.nama_kategori
    FROM setoran_sampah s
    INNER JOIN kategori_sampah k ON s.kategori_id = k.id
    WHERE s.user_id = ?
    ORDER BY s.id DESC"
);

mysqli_stmt_bind_param($query, "i", $user_id);
mysqli_stmt_execute($query);

$result = mysqli_stmt_get_result($query);

/* =========================================
   2. HITUNG RINGKASAN
========================================= */

$total_setoran = 0;
$total_berat = 0;
$total_diterima = 0;

$data_setoran = [];

while ($row = mysqli_fetch_assoc($result)) {
    $data_setoran[] = $row;

    $total_setoran++;
    $total_berat += (float) $row['berat_kg'];

    if ($row['status'] === 'diterima') {
        $total_diterima++;
    }
}

mysqli_stmt_close($query);

/* =========================================
   3. FORMAT RUPIAH
========================================= */

function rupiah($angka)
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

/* =========================================
   4. FORMAT TANGGAL
========================================= */

function tanggalIndonesia($tanggal)
{
    if (!$tanggal) {
        return '-';
    }

    $waktu = strtotime($tanggal);

    if (!$waktu) {
        return '-';
    }

    $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April',
        'Mei', 'Juni', 'Juli', 'Agustus',
        'September', 'Oktober', 'November', 'Desember'
    ];

    return date('d', $waktu) . ' ' .
        $bulan[(int) date('n', $waktu)] . ' ' .
        date('Y', $waktu);
}

/* =========================================
   5. HELPER HTML
========================================= */

function e($value)
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <link rel="icon" type="image/png" href="../assets/images/logo-kopling-berjaya.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Riwayat Setoran - Bank Sampah Digital</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/warga.css">
</head>
</head>

<body>
<div class="sidebar-overlay" id="sidebarOverlay"></div>
<div class="dashboard-layout">

    <!-- ==========================================
         SIDEBAR WARGA
    ========================================== -->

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

            <div class="sidebar-section-title">
                Utama
            </div>

            <a href="dashboard.php" class="sidebar-link">
                <span class="sidebar-icon">🏠</span>
                <span>Dashboard</span>
            </a>

            <div class="sidebar-section-title">
                Layanan Warga
            </div>

            <a href="qr_saya.php" class="sidebar-link">
                <span class="sidebar-icon">▣</span>
                <span>QR Code Saya</span>
            </a>

            <a href="ajukan_setoran.php" class="sidebar-link">
                <span class="sidebar-icon">♻️</span>
                <span>Ajukan Setoran</span>
            </a>

            <a href="riwayat_setoran.php" class="sidebar-link active">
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
            </a>

            <div class="sidebar-section-title">
                Akun
            </div>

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


    <!-- ==========================================
         KONTEN UTAMA
    ========================================== -->

    <main class="main-area">

  
<div class="page-header-row">

    <div class="warga-heading">

        <div class="warga-title-line">
            <h1>Riwayat Setoran</h1>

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

        <p>
            Pantau seluruh pengajuan setoran sampah yang telah kamu lakukan.
        </p>

    </div>

    <a href="dashboard.php" class="btn-kembali">
        <span>←</span>
        Kembali ke Dashboard
    </a>

</div>

        <!-- ==========================================
             RINGKASAN SETORAN
        ========================================== -->

        <section class="stats-grid">

            <div class="stat-card">

<div class="stat-icon total">
    <i class="fa-solid fa-box-open gradient-icon"></i>
</div>

                <div class="stat-info">
                    <span>Total Pengajuan</span>

                    <strong>
                        <?= number_format($total_setoran, 0, ',', '.'); ?>
                    </strong>
                </div>

            </div>


            <div class="stat-card">
<div class="stat-icon berat">
    <i class="fa-solid fa-recycle gradient-icon green"></i>
</div>
                <div class="stat-info">
                    <span>Total Berat Sampah</span>

                    <strong>
                        <?= number_format($total_berat, 2, ',', '.'); ?> Kg
                    </strong>
                </div>

            </div>


            <div class="stat-card">

                <div class="stat-icon diterima">
                    ✓
                </div>

                <div class="stat-info">
                    <span>Setoran Diterima</span>

                    <strong>
                        <?= number_format($total_diterima, 0, ',', '.'); ?>
                    </strong>
                </div>

            </div>

        </section>


        <!-- ==========================================
             TABEL RIWAYAT SETORAN
        ========================================== -->

        <section class="table-panel">

            <div class="table-panel-header">

                <div class="table-panel-title">
                    <h2>Daftar Pengajuan Setoran</h2>

                    <p>
                        Berikut adalah daftar seluruh aktivitas setoran sampah kamu.
                    </p>
                </div>

                <a href="ajukan_setoran.php" class="btn-ajukan">
                    <span>＋</span>
                    Ajukan Setoran
                </a>

            </div>


            <div class="table-container">

                <table class="riwayat-table">

                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Kategori Sampah</th>
                            <th>Tanggal Setor</th>
                            <th>Berat</th>
                            <th>Harga/Kg</th>
                            <th>Total Harga</th>
                            <th>Status</th>
                            <th>Catatan Warga</th>
                            <th>Alasan Penolakan</th>
                        </tr>
                    </thead>


                    <tbody>

                        <?php if (count($data_setoran) > 0): ?>

                            <?php foreach ($data_setoran as $index => $setoran): ?>

                                <tr
                                    id="setoran-<?= (int) $setoran['id']; ?>"
                                    class="<?= $setoran_id === (int) $setoran['id'] ? 'setoran-highlight' : ''; ?>"
                                >

                                    <td class="nomor-cell">
                                        <?= $index + 1; ?>
                                    </td>


                                    <td class="kategori-cell">
                                        <?= e($setoran['nama_kategori']); ?>
                                    </td>


                                    <td>
                                        <?= tanggalIndonesia($setoran['tanggal_setor']); ?>
                                    </td>


                                    <td>
                                        <?= number_format(
                                            (float) $setoran['berat_kg'],
                                            2,
                                            ',',
                                            '.'
                                        ); ?> Kg
                                    </td>


                                    <td class="harga-cell">
                                        <?= rupiah($setoran['harga_per_kg']); ?>
                                    </td>


                                    <td class="harga-cell">
                                        <?= rupiah($setoran['total_harga']); ?>
                                    </td>


                                    <td>

                                        <?php if ($setoran['status'] === 'menunggu'): ?>

                                            <span class="status-badge status-menunggu">
                                                ● Menunggu
                                            </span>

                                        <?php elseif ($setoran['status'] === 'diterima'): ?>

                                            <span class="status-badge status-diterima">
                                                ✓ Diterima
                                            </span>

                                        <?php elseif ($setoran['status'] === 'ditolak'): ?>

                                            <span class="status-badge status-ditolak">
                                                ✕ Ditolak
                                            </span>

                                        <?php else: ?>

                                            <span class="status-badge status-menunggu">
                                                <?= e(ucfirst($setoran['status'])); ?>
                                            </span>

                                        <?php endif; ?>

                                    </td>


                                    <td class="catatan-cell">
                                        <?= !empty($setoran['catatan'])
                                            ? e($setoran['catatan'])
                                            : '<span class="alasan-kosong">-</span>'; ?>
                                    </td>


                                    <td>

                                        <?php if (
                                            $setoran['status'] === 'ditolak' &&
                                            !empty($setoran['alasan_penolakan'])
                                        ): ?>

                                            <div class="alasan-penolakan">

                                                <span class="alasan-icon">!</span>

                                                <span>
                                                    <?= e($setoran['alasan_penolakan']); ?>
                                                </span>

                                            </div>

                                        <?php elseif ($setoran['status'] === 'ditolak'): ?>

                                            <span class="alasan-kosong">
                                                Tidak ada alasan
                                            </span>

                                        <?php else: ?>

                                            <span class="alasan-kosong">-</span>

                                        <?php endif; ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>


                        <?php else: ?>

                            <tr>
                                <td colspan="9" class="empty-state">

                                    <div class="empty-icon">
                                        ♻️
                                    </div>

                                    <strong>Belum Ada Riwayat Setoran</strong>

                                    <p>
                                        Kamu belum memiliki pengajuan setoran sampah.
                                        Yuk, mulai setor sampah sekarang!
                                    </p>

                                    <a href="ajukan_setoran.php" class="empty-action">
                                        + Ajukan Setoran
                                    </a>

                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>


        <!-- FOOTER -->

        <footer class="page-footer">
            © <?= date('Y'); ?> Bank Sampah Digital.
            Bersama Jaga Lingkungan.
        </footer>

    </main>

</div>


<!-- ==========================================
     SCROLL OTOMATIS KE SETORAN DARI NOTIFIKASI
========================================== -->

<script>
document.addEventListener('DOMContentLoaded', function () {

    // SCROLL OTOMATIS DARI NOTIFIKASI
    const setoranHighlight = document.querySelector('.setoran-highlight');

    if (setoranHighlight) {
        setTimeout(function () {
            setoranHighlight.scrollIntoView({
                behavior: 'smooth',
                block: 'center',
                inline: 'center'
            });
        }, 300);
    }

    // HAMBURGER MENU WARGA
    const menuButton = document.getElementById('mobileMenuButton');
    const sidebar = document.getElementById('wargaSidebar');
    const overlay = document.getElementById('sidebarOverlay');

    if (!menuButton || !sidebar || !overlay) return;

    function openSidebar() {
        sidebar.classList.add('open');
        overlay.classList.add('show');
        menuButton.innerHTML = '✕';
        menuButton.setAttribute('aria-expanded', 'true');
    }

    function closeSidebar() {
        sidebar.classList.remove('open');
        overlay.classList.remove('show');
        menuButton.innerHTML = '☰';
        menuButton.setAttribute('aria-expanded', 'false');
    }

    menuButton.addEventListener('click', function () {
        if (sidebar.classList.contains('open')) {
            closeSidebar();
        } else {
            openSidebar();
        }
    });

    overlay.addEventListener('click', closeSidebar);

    sidebar.querySelectorAll('.sidebar-link').forEach(function (link) {
        link.addEventListener('click', closeSidebar);
    });

    window.addEventListener('resize', function () {
        if (window.innerWidth > 700) {
            closeSidebar();
        }
    });

});
</script>
</body>
</html>

