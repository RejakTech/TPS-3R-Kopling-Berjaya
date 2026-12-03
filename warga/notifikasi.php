<?php
session_start();

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'warga') {
    header("Location: ../auth/login.php");
    exit;
}

include '../config/koneksi.php';

$user_id = (int) $_SESSION['user_id'];

function e($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// ===================================
// PROSES TANDAI NOTIFIKASI DIBACA
// ===================================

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
            "UPDATE notifikasi
             SET dibaca = 1
             WHERE user_id = ?"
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
                "UPDATE notifikasi
                 SET dibaca = 1
                 WHERE id = ? AND user_id = ?"
            );

            mysqli_stmt_bind_param(
                $stmt,
                "ii",
                $notifikasi_id,
                $user_id
            );

            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
    }

    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    header("Location: notifikasi.php");
    exit;
}

// ===================================
// CSRF TOKEN
// ===================================

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ===================================
// RINGKASAN NOTIFIKASI
// ===================================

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

$ringkasan = mysqli_fetch_assoc(
    mysqli_stmt_get_result($stmt)
);

mysqli_stmt_close($stmt);

$total_notifikasi = (int) ($ringkasan['total'] ?? 0);
$belum_dibaca = (int) ($ringkasan['belum_dibaca'] ?? 0);

// ===================================
// AMBIL DATA NOTIFIKASI
// ===================================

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

    <title>Notifikasi - Bank Sampah Digital</title>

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

            <a href="riwayat_penarikan.php" class="sidebar-link">
                <span class="sidebar-icon">📋</span>
                <span>Riwayat Penarikan</span>
            </a>

            <a href="notifikasi.php" class="sidebar-link active">
                <span class="sidebar-icon">🔔</span>
                <span>Notifikasi</span>

                <?php if ($belum_dibaca > 0): ?>
                    <span class="sidebar-badge">
                        <?= $belum_dibaca > 99 ? '99+' : $belum_dibaca; ?>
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

    <!-- OVERLAY SIDEBAR -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- KONTEN UTAMA -->
    <main class="main-area">

        <!-- HEADER -->
        <div class="page-header-row">

            <div class="warga-heading">

                <div class="warga-title-line">
                    <h1>Notifikasi</h1>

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

                <p>Informasi terbaru mengenai aktivitas dan transaksi tabungan kamu.</p>

            </div>

            <a href="dashboard.php" class="btn-kembali">
                <span>←</span>
                Kembali ke Dashboard
            </a>

        </div>

        <!-- ALERT TOKEN -->
        <?php if (isset($_GET['status']) && $_GET['status'] === 'token_gagal'): ?>

            <div class="form-alert-error">
                <i class="fa-solid fa-triangle-exclamation"></i>
                Permintaan tidak dapat diproses. Silakan muat ulang halaman dan coba kembali.
            </div>

        <?php endif; ?>

        <!-- RINGKASAN NOTIFIKASI -->
        <div class="notif-summary">

            <div class="notif-summary-card">

                <div class="notif-summary-icon">
                    <i class="fa-solid fa-bell gradient-icon"></i>
                </div>

                <div class="notif-summary-info">
                    <h3>Total Notifikasi</h3>
                    <p><?= number_format($total_notifikasi, 0, ',', '.') ?></p>
                </div>

            </div>

            <div class="notif-summary-card">

                <div class="notif-summary-icon blue">
                    <i class="fa-solid fa-envelope gradient-icon blue"></i>
                </div>

                <div class="notif-summary-info">
                    <h3>Belum Dibaca</h3>
                    <p><?= number_format($belum_dibaca, 0, ',', '.') ?></p>
                </div>

            </div>

        </div>

        <!-- DAFTAR NOTIFIKASI -->
        <section class="notifikasi-section">

            <div class="notifikasi-heading">

                <div>
                    <h2>
                        <i class="fa-solid fa-bell gradient-icon"></i>
                        Semua Pemberitahuan
                    </h2>

                    <p>Daftar informasi dan aktivitas terbaru akun kamu.</p>
                </div>

                <?php if ($belum_dibaca > 0): ?>

                    <form method="POST">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e($_SESSION['csrf_token']) ?>"
                        >

                        <input type="hidden" name="aksi" value="baca_semua">

                        <button class="notifikasi-baca-semua" type="submit">
                            <i class="fa-solid fa-check-double"></i>
                            Tandai Semua Dibaca
                        </button>

                    </form>

                <?php endif; ?>

            </div>

            <div class="notifikasi-list">

                <?php if (mysqli_num_rows($result) > 0): ?>

                    <?php while ($row = mysqli_fetch_assoc($result)): ?>

                        <?php
                        $ikon = 'fa-bell';

                        if ($row['tipe'] === 'sukses') {
                            $ikon = 'fa-circle-check';
                        } elseif ($row['tipe'] === 'peringatan') {
                            $ikon = 'fa-triangle-exclamation';
                        } elseif ($row['tipe'] === 'informasi') {
                            $ikon = 'fa-circle-info';
                        }

                        $tipe_ikon = in_array(
                            $row['tipe'],
                            ['sukses', 'peringatan', 'informasi'],
                            true
                        ) ? $row['tipe'] : '';
                        ?>

                        <div class="notifikasi-item <?= (int)$row['dibaca'] === 0 ? 'belum-dibaca' : '' ?>">

                            <!-- IKON -->
                            <div class="notifikasi-icon <?= e($tipe_ikon) ?>">
                                <i class="fa-solid <?= $ikon ?>"></i>
                            </div>

                            <!-- DETAIL -->
                            <div class="notifikasi-detail">

                                <div class="notifikasi-title">
                                    <?= e($row['judul']) ?>
                                </div>

                                <div class="notifikasi-pesan">
                                    <?= nl2br(e($row['pesan'])) ?>
                                </div>

                                <div class="notifikasi-waktu">
                                    <?php
                                    echo !empty($row['tanggal_dibuat'])
                                        ? date('d M Y, H:i', strtotime($row['tanggal_dibuat']))
                                        : '-';
                                    ?>
                                </div>

                                <div class="notifikasi-actions">

                                    <?php if (!empty($row['link'])): ?>

                                        <a
                                            class="notifikasi-link"
                                            href="buka_notifikasi.php?id=<?= (int)$row['id'] ?>&link=<?= urlencode($row['link']) ?>"
                                        >
                                            Lihat Detail <i class="fa-solid fa-arrow-right"></i>
                                        </a>

                                    <?php endif; ?>

                                    <?php if ((int)$row['dibaca'] === 0): ?>

                                        <form method="POST">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e($_SESSION['csrf_token']) ?>"
                                            >

                                            <input type="hidden" name="aksi" value="baca_satu">

                                            <input
                                                type="hidden"
                                                name="notifikasi_id"
                                                value="<?= (int)$row['id'] ?>"
                                            >

                                            <button class="notifikasi-baca" type="submit">
                                                Tandai sudah dibaca
                                            </button>

                                        </form>

                                    <?php endif; ?>

                                </div>

                            </div>

                            <!-- PENANDA BELUM DIBACA -->
                            <?php if ((int)$row['dibaca'] === 0): ?>

                                <div class="notifikasi-dot"></div>

                            <?php endif; ?>

                        </div>

                    <?php endwhile; ?>

                <?php else: ?>

                    <div class="notifikasi-empty">

                        <div class="empty-icon">
                            <i class="fa-solid fa-bell gradient-icon"></i>
                        </div>

                        <strong>Belum Ada Notifikasi</strong>

                        <p>Pemberitahuan baru akan muncul di sini.</p>

                    </div>

                <?php endif; ?>

            </div>

        </section>

        <footer class="page-footer">
            © <?= date('Y'); ?> Bank Sampah Digital. Bersama Jaga Lingkungan.
        </footer>

    </main>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    /* ===== HAMBURGER MENU ===== */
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

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') setSidebar(false);
    });

    window.addEventListener('resize', function () {
        if (window.innerWidth > 700) setSidebar(false);
    });
});
</script>

</body>
</html>
<?php
mysqli_stmt_close($stmt);
?>