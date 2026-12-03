<?php
session_start();

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'warga') {
    header("Location: ../auth/login.php");
    exit;
}

include '../config/koneksi.php';

$user_id = (int) $_SESSION['user_id'];
$penarikan_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

// ===================================
// AMBIL DATA PENARIKAN
// ===================================

$stmt = mysqli_prepare(
    $conn,
    "SELECT * FROM penarikan_tabungan
     WHERE user_id = ?
     ORDER BY id DESC"
);

mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);

$data_penarikan = [];

$total_pengajuan = 0;
$total_menunggu = 0;
$total_disetujui = 0;
$total_ditolak = 0;
$total_nominal_disetujui = 0;

while ($row = mysqli_fetch_assoc($result)) {

    $data_penarikan[] = $row;
    $total_pengajuan++;

    if ($row['status'] === 'menunggu') {
        $total_menunggu++;
    } elseif ($row['status'] === 'disetujui') {
        $total_disetujui++;
        $total_nominal_disetujui += (float) $row['jumlah'];
    } elseif ($row['status'] === 'ditolak') {
        $total_ditolak++;
    }
}

mysqli_stmt_close($stmt);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <link rel="icon" type="image/png" href="../assets/images/logo-kopling-berjaya.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Riwayat Penarikan - Bank Sampah Digital</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/warga.css">
</head>

<body>
<div class="dashboard-layout">

    <!-- SIDEBAR -->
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

            <a href="dashboard.php" class="sidebar-link">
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

            <a href="riwayat_penarikan.php" class="sidebar-link active">
                <span class="sidebar-icon">📋</span>
                <span>Riwayat Penarikan</span>
            </a>

            <a href="notifikasi.php" class="sidebar-link">
                <span class="sidebar-icon">🔔</span>
                <span>Notifikasi</span>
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

    <!-- OVERLAY SIDEBAR -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- KONTEN UTAMA -->
    <main class="main-area">

        <!-- HEADER -->
        <div class="page-header-row">

            <div class="warga-heading">

                <div class="warga-title-line">
                    <h1>Riwayat Penarikan</h1>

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

                <p>Lihat riwayat pengajuan penarikan saldo tabungan kamu.</p>

            </div>

            <a href="dashboard.php" class="btn-kembali">
                <span>←</span>
                Kembali ke Dashboard
            </a>

        </div>

        <!-- NOTIFIKASI BERHASIL -->
        <?php if (isset($_GET['status']) && $_GET['status'] === 'berhasil') : ?>

            <div class="form-alert-success">
                <i class="fa-solid fa-circle-check"></i>
                Pengajuan penarikan berhasil dikirim.
                Silakan tunggu persetujuan admin.
            </div>

        <?php endif; ?>

        <!-- RINGKASAN -->
        <div class="penarikan-cards">

            <div class="penarikan-card">
                <div class="penarikan-card-icon">
                    <i class="fa-solid fa-clipboard-list gradient-icon"></i>
                </div>
                <div class="penarikan-card-info">
                    <h3>Total Pengajuan</h3>
                    <p><?php echo $total_pengajuan; ?></p>
                </div>
            </div>

            <div class="penarikan-card">
                <div class="penarikan-card-icon amber">
                    <i class="fa-solid fa-hourglass-half gradient-icon amber"></i>
                </div>
                <div class="penarikan-card-info">
                    <h3>Menunggu</h3>
                    <p><?php echo $total_menunggu; ?></p>
                </div>
            </div>

            <div class="penarikan-card">
                <div class="penarikan-card-icon green">
                    <i class="fa-solid fa-circle-check gradient-icon green"></i>
                </div>
                <div class="penarikan-card-info">
                    <h3>Disetujui</h3>
                    <p><?php echo $total_disetujui; ?></p>
                </div>
            </div>

            <div class="penarikan-card">
                <div class="penarikan-card-icon red">
                    <i class="fa-solid fa-circle-xmark gradient-icon red"></i>
                </div>
                <div class="penarikan-card-info">
                    <h3>Ditolak</h3>
                    <p><?php echo $total_ditolak; ?></p>
                </div>
            </div>

        </div>

        <!-- TOTAL PENARIKAN -->
        <div class="tabungan-saldo-card">

            <span class="saldo-label">
                <i class="fa-solid fa-money-bill-transfer"></i>
                Total Penarikan Disetujui
            </span>

            <h2>
                Rp <?php echo number_format($total_nominal_disetujui, 0, ',', '.'); ?>
            </h2>

            <p>Total nominal dari seluruh pengajuan yang telah disetujui.</p>

        </div>

        <!-- TABEL RIWAYAT -->
        <section class="riwayat-penarikan-section">

            <div class="riwayat-penarikan-heading">

                <h2>
                    <i class="fa-solid fa-clipboard-list gradient-icon"></i>
                    Daftar Pengajuan Penarikan
                </h2>

                <a href="ajukan_penarikan.php" class="btn-ajukan">
                    <i class="fa-solid fa-plus"></i>
                    Ajukan Penarikan
                </a>

            </div>

            <div class="penarikan-table-container">

                <table class="penarikan-table">

                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Tanggal Pengajuan</th>
                            <th>Jumlah</th>
                            <th>Metode</th>
                            <th>Informasi Rekening</th>
                            <th>Status</th>
                            <th>Catatan</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (count($data_penarikan) > 0) : ?>

                            <?php foreach ($data_penarikan as $index => $penarikan) : ?>

                                <tr class="<?php echo $penarikan_id === (int) $penarikan['id'] ? 'penarikan-highlight' : ''; ?>">

                                    <td><?php echo $index + 1; ?></td>

                                    <td>
                                        <?php
                                        echo !empty($penarikan['tanggal_pengajuan'])
                                            ? date('d/m/Y H:i', strtotime($penarikan['tanggal_pengajuan']))
                                            : '-';
                                        ?>
                                    </td>

                                    <td>
                                        <strong>
                                            Rp <?php echo number_format((float) $penarikan['jumlah'], 0, ',', '.'); ?>
                                        </strong>
                                    </td>

                                    <td>
                                        <?php echo $penarikan['metode_penarikan'] === 'tunai' ? 'Tunai' : 'Transfer'; ?>
                                    </td>

                                    <td>
                                        <?php if ($penarikan['metode_penarikan'] === 'transfer') : ?>

                                            <?php echo htmlspecialchars($penarikan['nama_pemilik_rekening'] ?? '-'); ?>
                                            <br>
                                            <small>
                                                <?php echo htmlspecialchars($penarikan['nomor_rekening'] ?? '-'); ?>
                                            </small>

                                        <?php else : ?>

                                            -

                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?php if ($penarikan['status'] === 'menunggu') : ?>

                                            <span class="status-penarikan status-pending">
                                                <i class="fa-solid fa-hourglass-half"></i> Menunggu
                                            </span>

                                        <?php elseif ($penarikan['status'] === 'disetujui') : ?>

                                            <span class="status-penarikan status-approved">
                                                <i class="fa-solid fa-circle-check"></i> Disetujui
                                            </span>

                                        <?php elseif ($penarikan['status'] === 'ditolak') : ?>

                                            <span class="status-penarikan status-rejected">
                                                <i class="fa-solid fa-circle-xmark"></i> Ditolak
                                            </span>

                                        <?php else : ?>

                                            <span class="status-penarikan">
                                                <?php echo htmlspecialchars($penarikan['status']); ?>
                                            </span>

                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($penarikan['catatan'] ?: '-'); ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else : ?>

                            <tr>
                                <td colspan="7" class="penarikan-empty">

                                    <div class="empty-icon">
                                        <i class="fa-solid fa-clipboard-list gradient-icon"></i>
                                    </div>

                                    <strong>Belum Ada Pengajuan</strong>

                                    <small>
                                        Riwayat pengajuan penarikan kamu akan muncul di sini.
                                    </small>

                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <footer class="page-footer">
            © <?php echo date('Y'); ?> Bank Sampah Digital. Bersama Jaga Lingkungan.
        </footer>

    </main>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    /* ===== HAMBURGER MENU ===== */
    const menuButton = document.getElementById('mobileMenuButton');
    const sidebar    = document.getElementById('wargaSidebar');
    const overlay    = document.getElementById('sidebarOverlay');

    if (menuButton && sidebar && overlay) {

        function setSidebar(open) {
            sidebar.classList.toggle('open', open);
            overlay.classList.toggle('show', open);
            menuButton.innerHTML = open ? '✕' : '☰';
            menuButton.setAttribute('aria-expanded', open ? 'true' : 'false');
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

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') setSidebar(false);
        });

        window.addEventListener('resize', function () {
            if (window.innerWidth > 700) setSidebar(false);
        });
    }

    /* ===== SCROLL KE PENGAJUAN DARI NOTIFIKASI ===== */
    const penarikanHighlight = document.querySelector('.penarikan-highlight');

    if (penarikanHighlight) {
        setTimeout(function () {
            penarikanHighlight.scrollIntoView({
                behavior: 'smooth',
                block: 'center'
            });
        }, 300);
    }
});
</script>

</body>
</html>