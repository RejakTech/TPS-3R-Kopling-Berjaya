<?php
session_start();

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'warga') {
    header("Location: ../auth/login.php");
    exit;
}

include '../config/koneksi.php';

$user_id = (int) $_SESSION['user_id'];

/* ===============================
   FILTER
================================ */
$keyword = trim($_GET['keyword'] ?? '');
$aktivitas_filter = trim($_GET['aktivitas'] ?? '');
$tanggal_dari = trim($_GET['tanggal_dari'] ?? '');
$tanggal_sampai = trim($_GET['tanggal_sampai'] ?? '');

/* ===============================
   VALIDASI TANGGAL
================================ */
if (
    $tanggal_dari !== '' &&
    !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_dari)
) {
    $tanggal_dari = '';
}

if (
    $tanggal_sampai !== '' &&
    !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_sampai)
) {
    $tanggal_sampai = '';
}

if (
    $tanggal_dari !== '' &&
    $tanggal_sampai !== '' &&
    $tanggal_dari > $tanggal_sampai
) {
    $tanggal_dari = '';
    $tanggal_sampai = '';
}

/* ===============================
   QUERY AKTIVITAS
================================ */
$sql = "
    SELECT id, aktivitas, keterangan, tanggal_aktivitas
    FROM log_aktivitas
    WHERE user_id = ?
";

$types = "i";
$params = [$user_id];

if ($keyword !== '') {
    $sql .= " AND (aktivitas LIKE ? OR keterangan LIKE ?)";
    $keyword_param = '%' . $keyword . '%';

    $types .= "ss";
    $params[] = $keyword_param;
    $params[] = $keyword_param;
}

if ($aktivitas_filter !== '') {
    $sql .= " AND aktivitas = ?";
    $types .= "s";
    $params[] = $aktivitas_filter;
}

if ($tanggal_dari !== '') {
    $sql .= " AND DATE(tanggal_aktivitas) >= ?";
    $types .= "s";
    $params[] = $tanggal_dari;
}

if ($tanggal_sampai !== '') {
    $sql .= " AND DATE(tanggal_aktivitas) <= ?";
    $types .= "s";
    $params[] = $tanggal_sampai;
}

$sql .= " ORDER BY tanggal_aktivitas DESC, id DESC LIMIT 100";

$stmt = mysqli_prepare($conn, $sql);
$aktivitas_data = [];

if ($stmt) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);

    if (mysqli_stmt_execute($stmt)) {
        $result = mysqli_stmt_get_result($stmt);

        while ($row = mysqli_fetch_assoc($result)) {
            $aktivitas_data[] = $row;
        }
    }

    mysqli_stmt_close($stmt);
}

/* ===============================
   DAFTAR JENIS AKTIVITAS
================================ */
$jenis_aktivitas = [];

$stmt_jenis = mysqli_prepare(
    $conn,
    "SELECT DISTINCT aktivitas
     FROM log_aktivitas
     WHERE user_id = ?
     AND aktivitas IS NOT NULL
     AND aktivitas <> ''
     ORDER BY aktivitas ASC"
);

if ($stmt_jenis) {
    mysqli_stmt_bind_param($stmt_jenis, "i", $user_id);
    mysqli_stmt_execute($stmt_jenis);

    $result_jenis = mysqli_stmt_get_result($stmt_jenis);

    while ($row = mysqli_fetch_assoc($result_jenis)) {
        $jenis_aktivitas[] = $row['aktivitas'];
    }

    mysqli_stmt_close($stmt_jenis);
}

/* ===============================
   HELPER TAMPILAN
================================ */

// Mengembalikan nama kelas ikon Font Awesome
function getIconAktivitas($aktivitas)
{
    $aktivitas_lower = strtolower($aktivitas);

    if (strpos($aktivitas_lower, 'setor') !== false) {
        return 'fa-recycle';
    }

    if (
        strpos($aktivitas_lower, 'tarik') !== false ||
        strpos($aktivitas_lower, 'penarikan') !== false
    ) {
        return 'fa-money-bill-transfer';
    }

    if (
        strpos($aktivitas_lower, 'password') !== false ||
        strpos($aktivitas_lower, 'akun') !== false
    ) {
        return 'fa-key';
    }

    if (strpos($aktivitas_lower, 'login') !== false) {
        return 'fa-right-to-bracket';
    }

    if (strpos($aktivitas_lower, 'profil') !== false) {
        return 'fa-user';
    }

    return 'fa-circle';
}

function getClassAktivitas($aktivitas)
{
    $aktivitas_lower = strtolower($aktivitas);

    if (strpos($aktivitas_lower, 'setor') !== false) {
        return 'activity-green';
    }

    if (
        strpos($aktivitas_lower, 'tarik') !== false ||
        strpos($aktivitas_lower, 'penarikan') !== false
    ) {
        return 'activity-gold';
    }

    if (
        strpos($aktivitas_lower, 'password') !== false ||
        strpos($aktivitas_lower, 'akun') !== false
    ) {
        return 'activity-blue';
    }

    return 'activity-default';
}

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <link rel="icon" type="image/png" href="../assets/images/logo-kopling-berjaya.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Aktivitas Saya - Bank Sampah TPS 3R</title>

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

            <a href="notifikasi.php" class="sidebar-link">
                <span class="sidebar-icon">🔔</span>
                <span>Notifikasi</span>
            </a>

            <div class="sidebar-section-title">Akun</div>

            <a href="profil.php" class="sidebar-link">
                <span class="sidebar-icon">⚙️</span>
                <span>Profil Saya</span>
            </a>

            <a href="aktivitas.php" class="sidebar-link active">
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
                    <h1>Aktivitas Saya</h1>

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

                <p>Lihat riwayat aktivitas yang berkaitan dengan akun Anda.</p>

            </div>

            <a href="profil.php" class="btn-kembali">
                <span>←</span>
                Kembali ke Profil
            </a>

        </div>

        <!-- FILTER -->
        <section class="filter-card">

            <div class="filter-title">
                <i class="fa-solid fa-filter gradient-icon"></i>
                Filter Aktivitas
            </div>

            <form method="GET" class="filter-form">

                <div class="filter-group">
                    <label for="keyword">Cari aktivitas</label>
                    <input
                        type="text"
                        id="keyword"
                        name="keyword"
                        value="<?= e($keyword) ?>"
                        placeholder="Cari aktivitas..."
                    >
                </div>

                <div class="filter-group">
                    <label for="aktivitas">Jenis aktivitas</label>

                    <select id="aktivitas" name="aktivitas">
                        <option value="">Semua aktivitas</option>

                        <?php foreach ($jenis_aktivitas as $jenis): ?>
                            <option
                                value="<?= e($jenis) ?>"
                                <?= $aktivitas_filter === $jenis ? 'selected' : '' ?>
                            >
                                <?= e($jenis) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-group">
                    <label for="tanggal_dari">Dari tanggal</label>
                    <input
                        type="date"
                        id="tanggal_dari"
                        name="tanggal_dari"
                        value="<?= e($tanggal_dari) ?>"
                    >
                </div>

                <div class="filter-group">
                    <label for="tanggal_sampai">Sampai tanggal</label>
                    <input
                        type="date"
                        id="tanggal_sampai"
                        name="tanggal_sampai"
                        value="<?= e($tanggal_sampai) ?>"
                    >
                </div>

                <div class="filter-actions">
                    <button type="submit" class="btn-filter">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        Filter
                    </button>

                    <a href="aktivitas.php" class="btn-reset">
                        <i class="fa-solid fa-rotate-left"></i>
                        Reset
                    </a>
                </div>

            </form>

        </section>

        <!-- DAFTAR AKTIVITAS -->
        <section class="activity-section">

            <div class="activity-section-header">
                <h3>
                    <i class="fa-solid fa-clock-rotate-left gradient-icon"></i>
                    Riwayat Aktivitas
                </h3>

                <span class="activity-count">
                    <?= count($aktivitas_data) ?> aktivitas
                </span>
            </div>

            <?php if (empty($aktivitas_data)): ?>

                <div class="aktivitas-empty">

                    <div class="empty-icon">
                        <i class="fa-solid fa-clock-rotate-left gradient-icon"></i>
                    </div>

                    <h4>Belum ada aktivitas</h4>

                    <p>Aktivitas akun Anda akan muncul di halaman ini.</p>

                </div>

            <?php else: ?>

                <div class="timeline">

                    <?php foreach ($aktivitas_data as $item): ?>

                        <div class="activity-item">

                            <div class="activity-icon <?= e(getClassAktivitas($item['aktivitas'])) ?>">
                                <i class="fa-solid <?= e(getIconAktivitas($item['aktivitas'])) ?>"></i>
                            </div>

                            <div class="activity-content">

                                <div class="activity-title">
                                    <?= e($item['aktivitas']) ?>
                                </div>

                                <?php if (!empty($item['keterangan'])): ?>
                                    <div class="activity-description">
                                        <?= e($item['keterangan']) ?>
                                    </div>
                                <?php endif; ?>

                                <div class="activity-date">
                                    <?= !empty($item['tanggal_aktivitas'])
                                        ? date('d M Y, H:i', strtotime($item['tanggal_aktivitas']))
                                        : '-'
                                    ?>
                                </div>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </section>

        <footer class="page-footer">
            © <?= date('Y'); ?> Bank Sampah Digital. Bersama Jaga Lingkungan.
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