<?php
session_start();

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
// PROSES TANDAI NOTIFIKASI
// =============================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !isset($_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        header("Location: notifikasi.php?status=token_gagal");
        exit;
    }

    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'baca_semua') {

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE notifikasi SET dibaca = 1 WHERE user_id = ?"
        );

        mysqli_stmt_bind_param($stmt, "i", $user_id);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

    } elseif ($aksi === 'baca_satu') {

        $notifikasi_id = filter_var(
            $_POST['notifikasi_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($notifikasi_id && $notifikasi_id > 0) {

            $stmt = mysqli_prepare(
                $conn,
                "UPDATE notifikasi SET dibaca = 1 WHERE id = ? AND user_id = ?"
            );

            mysqli_stmt_bind_param($stmt, "ii", $notifikasi_id, $user_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
    }

    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    header("Location: notifikasi.php");
    exit;
}

// =============================
// CSRF TOKEN
// =============================

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$status_notifikasi = $_GET['status'] ?? '';

// =============================
// RINGKASAN NOTIFIKASI
// =============================

$stmt = mysqli_prepare(
    $conn,
    "SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN dibaca = 0 THEN 1 ELSE 0 END) AS belum_dibaca
     FROM notifikasi
     WHERE user_id = ?"
);

mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);

$ringkasan = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

mysqli_stmt_close($stmt);

$total_notifikasi = (int) ($ringkasan['total'] ?? 0);
$belum_dibaca     = (int) ($ringkasan['belum_dibaca'] ?? 0);
$sudah_dibaca     = $total_notifikasi - $belum_dibaca;

// =============================
// DAFTAR NOTIFIKASI
// =============================

$stmt = mysqli_prepare(
    $conn,
    "SELECT id, judul, pesan, tipe, link, dibaca, tanggal_dibuat
     FROM notifikasi
     WHERE user_id = ?
     ORDER BY tanggal_dibuat DESC, id DESC"
);

mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <link rel="icon" type="image/png" href="../assets/images/logo-kopling-berjaya.png">

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Notifikasi Petugas - Bank Sampah Digital</title>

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

        <a href="setoran.php" class="sidebar-link">
            <span class="sidebar-icon">📦</span>
            <span>Data Setoran</span>
        </a>

        <a href="notifikasi.php" class="sidebar-link active">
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
                <h1>Notifikasi Petugas</h1>
                <p>Informasi dan pemberitahuan terkait aktivitas sistem Bank Sampah Digital.</p>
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
                    title="Notifikasi"
                    aria-label="Notifikasi"
                >
                    <span class="petugas-notification-icon">🔔</span>

                    <?php if ($belum_dibaca > 0): ?>
                        <span class="petugas-notification-badge">
                            <?= $belum_dibaca > 99 ? '99+' : $belum_dibaca; ?>
                        </span>
                    <?php endif; ?>
                </a>

            </div>

        </div>


        <?php if ($status_notifikasi === 'token_gagal'): ?>
            <div class="nt-alert">
                Sesi keamanan tidak valid. Silakan muat ulang halaman lalu coba lagi.
            </div>
        <?php endif; ?>


        <!-- RINGKASAN -->
        <div class="petugas-statistics">

            <div class="petugas-stat-card">
                <span class="petugas-stat-label">Total Notifikasi</span>
                <strong class="petugas-stat-number">
                    <?= number_format($total_notifikasi, 0, ',', '.'); ?>
                </strong>
            </div>

            <div class="petugas-stat-card">
                <span class="petugas-stat-label">Belum Dibaca</span>
                <strong class="petugas-stat-number">
                    <?= number_format($belum_dibaca, 0, ',', '.'); ?>
                </strong>
            </div>

            <div class="petugas-stat-card">
                <span class="petugas-stat-label">Sudah Dibaca</span>
                <strong class="petugas-stat-number">
                    <?= number_format($sudah_dibaca, 0, ',', '.'); ?>
                </strong>
            </div>

        </div>


        <!-- DAFTAR NOTIFIKASI -->
        <section class="petugas-setoran-section">

            <div class="petugas-section-heading">

                <div>
                    <h2>Semua Pemberitahuan</h2>
                    <p>Notifikasi terbaru tampil paling atas.</p>
                </div>

                <?php if ($belum_dibaca > 0): ?>

                    <form method="POST" style="margin:0;">

                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']); ?>">
                        <input type="hidden" name="aksi" value="baca_semua">

                        <button class="nt-btn-baca-semua" type="submit">
                            ✓ Tandai Semua Dibaca
                        </button>

                    </form>

                <?php endif; ?>

            </div>


            <?php if (mysqli_num_rows($result) > 0): ?>

                <div class="nt-list">

                    <?php while ($row = mysqli_fetch_assoc($result)): ?>

                        <?php
                        $ikon = '🔔';

                        if ($row['tipe'] === 'sukses') {
                            $ikon = '✓';
                        } elseif ($row['tipe'] === 'peringatan') {
                            $ikon = '!';
                        } elseif ($row['tipe'] === 'informasi') {
                            $ikon = 'ℹ';
                        }
                        ?>

                        <div class="nt-item <?= (int) $row['dibaca'] === 0 ? 'belum-dibaca' : ''; ?>">

                            <div class="nt-icon <?= e($row['tipe']); ?>">
                                <?= $ikon; ?>
                            </div>

                            <div class="nt-detail">

                                <div class="nt-title">
                                    <?= e($row['judul']); ?>
                                </div>

                                <div class="nt-pesan">
                                    <?= nl2br(e($row['pesan'])); ?>
                                </div>

                                <div class="nt-waktu">
                                    <?php
                                    $tanggal_dibuat = $row['tanggal_dibuat'] ?? '';

                                    if ($tanggal_dibuat !== '' && strtotime($tanggal_dibuat) !== false) {
                                        echo date('d M Y, H:i', strtotime($tanggal_dibuat));
                                    } else {
                                        echo '-';
                                    }
                                    ?>
                                </div>

                                <div class="nt-actions">

                                    <?php if (!empty($row['link'])): ?>
                                        <a
                                            class="nt-link"
                                            href="buka_notifikasi.php?id=<?= (int) $row['id']; ?>"
                                        >
                                            Lihat Detail →
                                        </a>
                                    <?php endif; ?>

                                    <?php if ((int) $row['dibaca'] === 0): ?>

                                        <form method="POST">

                                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']); ?>">
                                            <input type="hidden" name="aksi" value="baca_satu">
                                            <input type="hidden" name="notifikasi_id" value="<?= (int) $row['id']; ?>">

                                            <button class="nt-baca" type="submit">
                                                Tandai sudah dibaca
                                            </button>

                                        </form>

                                    <?php endif; ?>

                                </div>

                            </div>

                            <?php if ((int) $row['dibaca'] === 0): ?>
                                <div class="nt-dot" title="Belum dibaca"></div>
                            <?php endif; ?>

                        </div>

                    <?php endwhile; ?>

                </div>

            <?php else: ?>

                <div class="nt-list">
                    <div class="nt-empty">
                        <div class="nt-empty-icon">🔔</div>
                        <strong>Belum Ada Notifikasi</strong>
                        <p>Pemberitahuan baru akan muncul di sini.</p>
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
<?php
mysqli_stmt_close($stmt);