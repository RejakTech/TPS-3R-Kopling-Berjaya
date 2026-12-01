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
    <link rel="stylesheet" href="../assets/css/petugas.css">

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

        <!-- TOMBOL KEMBALI PALING BAWAH -->
        <div class="dt-back-wrapper">
            <a href="setoran.php" class="dt-back">
            Kembali ke Data Setoran
            </a>
        </div>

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