<?php
session_start();

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'warga') {
    header("Location: ../auth/login.php");
    exit;
}

include '../config/koneksi.php';

$user_id = (int) $_SESSION['user_id'];

// Ambil rekening tabungan warga
$stmt = mysqli_prepare(
    $conn,
    "SELECT id, saldo
     FROM tabungan_warga
     WHERE user_id = ?
     LIMIT 1"
);

mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);

$result_tabungan = mysqli_stmt_get_result($stmt);
$tabungan = mysqli_fetch_assoc($result_tabungan);

mysqli_stmt_close($stmt);

$saldo = 0;
$total_masuk = 0;
$total_keluar = 0;
$data_mutasi = [];

if ($tabungan) {

    $tabungan_id = (int) $tabungan['id'];
    $saldo = (float) $tabungan['saldo'];

    // Hitung total transaksi masuk dan keluar
    $stmt = mysqli_prepare(
        $conn,
        "SELECT
            COALESCE(SUM(CASE
                WHEN jenis_transaksi = 'masuk' THEN jumlah
                ELSE 0
            END), 0) AS total_masuk,

            COALESCE(SUM(CASE
                WHEN jenis_transaksi = 'keluar' THEN jumlah
                ELSE 0
            END), 0) AS total_keluar

         FROM mutasi_tabungan
         WHERE tabungan_id = ?"
    );

    mysqli_stmt_bind_param($stmt, "i", $tabungan_id);
    mysqli_stmt_execute($stmt);

    $result_ringkasan = mysqli_stmt_get_result($stmt);
    $ringkasan = mysqli_fetch_assoc($result_ringkasan);

    $total_masuk = (float) $ringkasan['total_masuk'];
    $total_keluar = (float) $ringkasan['total_keluar'];

    mysqli_stmt_close($stmt);

    // Ambil riwayat transaksi
    $stmt = mysqli_prepare(
        $conn,
        "SELECT
            id,
            setoran_id,
            jenis_transaksi,
            jumlah,
            keterangan,
            tanggal_transaksi
         FROM mutasi_tabungan
         WHERE tabungan_id = ?
         ORDER BY id DESC"
    );

    mysqli_stmt_bind_param($stmt, "i", $tabungan_id);
    mysqli_stmt_execute($stmt);

    $result_mutasi = mysqli_stmt_get_result($stmt);

    while ($row = mysqli_fetch_assoc($result_mutasi)) {
        $data_mutasi[] = $row;
    }

    mysqli_stmt_close($stmt);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <link rel="icon" type="image/png" href="../assets/images/logo-kopling-berjaya.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Riwayat Tabungan - Bank Sampah Digital</title>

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

            <a href="riwayat_tabungan.php" class="sidebar-link active">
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

            <div class="sidebar-section-title">Akun</div>

            <a href="profil.php" class="sidebar-link">
                <span class="sidebar-icon">⚙️</span>
                <span>Profil Saya</span>
            </a>

            <a href="aktivitas.php" class="sidebar-link">
                <span class="sidebar-icon">🕘</span>
                <span>Aktivitas Saya</span>
            </a>

            <a href="../auth/logout.php"
               class="sidebar-link sidebar-logout"
               onclick="return confirm('Yakin ingin keluar dari akun?')">
                <span class="sidebar-icon">🚪</span>
                <span>Logout</span>
            </a>

        </nav>

    </aside>

    <!-- OVERLAY SIDEBAR MOBILE -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- KONTEN -->
    <main class="main-area">

        <!-- JUDUL DAN TOMBOL KEMBALI -->
        <div class="page-header-row">

            <div class="warga-heading">

                <div class="warga-title-line">
                    <h1>Riwayat Tabungan</h1>

                    <button
                        type="button"
                        class="mobile-menu-button"
                        id="mobileMenuButton"
                        aria-label="Buka menu"
                        aria-expanded="false">
                        ☰
                    </button>
                </div>

                <p>Pantau saldo dan seluruh aktivitas transaksi tabunganmu.</p>

            </div>

            <a href="dashboard.php" class="btn-kembali">
                <span>←</span>
                Kembali ke Dashboard
            </a>

        </div>

        <!-- SALDO SAAT INI -->
        <section class="tabungan-saldo-card">

            <span class="saldo-label">Saldo Tabungan Saat Ini</span>

            <h2>
                Rp <?php echo number_format($saldo, 0, ',', '.'); ?>
            </h2>

            <p>Saldo rekening Bank Sampah Digital</p>

        </section>

        <!-- RINGKASAN TRANSAKSI -->
        <div class="warga-cards">

            <div class="warga-card">

                <div class="mutasi-card-icon icon-masuk">
                    <i class="fa-solid fa-arrow-trend-up gradient-icon green"></i>
                </div>

                <div class="mutasi-card-info">
                    <h3>Total Uang Masuk</h3>

                    <p>
                        Rp <?php echo number_format($total_masuk, 0, ',', '.'); ?>
                    </p>
                </div>

            </div>

            <div class="warga-card">

                <div class="mutasi-card-icon icon-keluar">
                    <i class="fa-solid fa-arrow-trend-down gradient-icon red"></i>
                </div>

                <div class="mutasi-card-info">
                    <h3>Total Uang Keluar</h3>

                    <p>
                        Rp <?php echo number_format($total_keluar, 0, ',', '.'); ?>
                    </p>
                </div>

            </div>

        </div>

        <!-- DAFTAR TRANSAKSI -->
        <section class="riwayat-tabungan-section">

            <div class="riwayat-tabungan-heading">
                <div>
                    <h2>
                        <i class="fa-solid fa-coins gradient-icon"></i>
                        Riwayat Transaksi
                    </h2>

                    <p>
                        Daftar seluruh aktivitas uang masuk dan keluar dari tabunganmu.
                    </p>
                </div>
            </div>

            <div class="warga-table-container">

                <table class="warga-table">

                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Tanggal Transaksi</th>
                            <th>Jenis Transaksi</th>
                            <th>Keterangan</th>
                            <th>Jumlah</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (count($data_mutasi) > 0) : ?>

                            <?php foreach ($data_mutasi as $index => $mutasi) : ?>

                                <tr>

                                    <td><?php echo $index + 1; ?></td>

                                    <td>
                                        <?php
                                        echo date(
                                            'd/m/Y H:i',
                                            strtotime($mutasi['tanggal_transaksi'])
                                        );
                                        ?>
                                    </td>

                                    <td>
                                        <?php if ($mutasi['jenis_transaksi'] === 'masuk') : ?>

                                            <span class="mutasi-masuk">
                                                <i class="fa-solid fa-arrow-up"></i> Uang Masuk
                                            </span>

                                        <?php else : ?>

                                            <span class="mutasi-keluar">
                                                <i class="fa-solid fa-arrow-down"></i> Uang Keluar
                                            </span>

                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <?php
                                        echo htmlspecialchars(
                                            $mutasi['keterangan'] ?: '-'
                                        );
                                        ?>
                                    </td>

                                    <td>
                                        <strong class="<?php
                                            echo $mutasi['jenis_transaksi'] === 'masuk'
                                                ? 'nominal-masuk'
                                                : 'nominal-keluar';
                                        ?>">
                                            <?php
                                            echo $mutasi['jenis_transaksi'] === 'masuk'
                                                ? '+ Rp '
                                                : '- Rp ';

                                            echo number_format(
                                                (float) $mutasi['jumlah'],
                                                0,
                                                ',',
                                                '.'
                                            );
                                            ?>
                                        </strong>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else : ?>

                            <tr>
                                <td colspan="5" class="empty-table">
                                    <div class="empty-icon">
                                        <i class="fa-solid fa-credit-card gradient-icon"></i>
                                    </div>
                                    Belum ada transaksi tabungan.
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

    const menuButton = document.getElementById('mobileMenuButton');
    const sidebar    = document.getElementById('wargaSidebar');
    const overlay    = document.getElementById('sidebarOverlay');

    if (!menuButton || !sidebar || !overlay) return;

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

    window.addEventListener('resize', function () {
        if (window.innerWidth > 700) setSidebar(false);
    });
});
</script>
</body>
</html>