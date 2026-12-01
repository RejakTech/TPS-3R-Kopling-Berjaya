<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'petugas') {
    header("Location: ../auth/login.php");
    exit;
}

require_once '../config/koneksi.php';

$user_id = (int) $_SESSION['user_id'];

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
// PESAN STATUS (setelah verifikasi)
// =============================

$status_notifikasi = $_GET['status'] ?? '';

// =============================
// FILTER DAN PENCARIAN
// =============================

$cari           = trim($_GET['cari'] ?? '');
$status_filter  = $_GET['filter_status'] ?? '';
$tanggal_filter = $_GET['tanggal'] ?? '';

$status_valid = ['menunggu', 'diterima', 'ditolak'];

if (!in_array($status_filter, $status_valid, true)) {
    $status_filter = '';
}

if ($tanggal_filter !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_filter)) {
    $tanggal_filter = '';
}

// =============================
// STATISTIK
// =============================

$query_statistik = mysqli_query(
    $conn,
    "SELECT
        COUNT(*) AS total_setoran,
        SUM(CASE WHEN status = 'menunggu' THEN 1 ELSE 0 END) AS total_menunggu,
        SUM(CASE WHEN status = 'diterima' THEN 1 ELSE 0 END) AS total_diterima,
        SUM(CASE WHEN status = 'ditolak' THEN 1 ELSE 0 END) AS total_ditolak
     FROM setoran_sampah"
);

if (!$query_statistik) {
    die("Gagal mengambil statistik setoran.");
}

$statistik = mysqli_fetch_assoc($query_statistik);

// =============================
// PAGINATION + KONDISI FILTER
// =============================

$batas   = 10;
$halaman = isset($_GET['halaman']) ? (int) $_GET['halaman'] : 1;
if ($halaman < 1) {
    $halaman = 1;
}

$from_where = " FROM setoran_sampah s
                LEFT JOIN users u ON s.user_id = u.id
                LEFT JOIN kategori_sampah k ON s.kategori_id = k.id
                WHERE 1=1";

$types  = '';
$params = [];

if ($cari !== '') {
    $from_where .= " AND u.nama_lengkap LIKE ?";
    $types      .= 's';
    $params[]    = '%' . $cari . '%';
}

if ($status_filter !== '') {
    $from_where .= " AND s.status = ?";
    $types      .= 's';
    $params[]    = $status_filter;
}

if ($tanggal_filter !== '') {
    $from_where .= " AND DATE(s.tanggal_setor) = ?";
    $types      .= 's';
    $params[]    = $tanggal_filter;
}

// Hitung total data sesuai filter
$stmt_count = mysqli_prepare($conn, "SELECT COUNT(*) AS total " . $from_where);

if (!$stmt_count) {
    die("Gagal menghitung data setoran.");
}

if ($types !== '') {
    mysqli_stmt_bind_param($stmt_count, $types, ...$params);
}

mysqli_stmt_execute($stmt_count);
$data_count = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_count));
$total_data = (int) $data_count['total'];
mysqli_stmt_close($stmt_count);

$total_halaman = (int) ceil($total_data / $batas);

if ($total_halaman > 0 && $halaman > $total_halaman) {
    $halaman = $total_halaman;
}

$offset = ($halaman - 1) * $batas;

// Ambil data sesuai halaman
$sql = "SELECT
            s.id,
            s.tanggal_setor,
            s.berat_kg,
            s.harga_per_kg,
            s.total_harga,
            s.status,
            u.nama_lengkap,
            k.nama_kategori"
        . $from_where .
        " ORDER BY s.id DESC LIMIT ? OFFSET ?";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    die("Gagal menyiapkan query setoran.");
}

$types_data  = $types . 'ii';
$params_data = array_merge($params, [$batas, $offset]);

mysqli_stmt_bind_param($stmt, $types_data, ...$params_data);
mysqli_stmt_execute($stmt);

$query_setoran = mysqli_stmt_get_result($stmt);

if (!$query_setoran) {
    die("Gagal mengambil data setoran.");
}

$ada_filter = ($cari !== '' || $status_filter !== '' || $tanggal_filter !== '');

$parameter_filter = [
    'cari'          => $cari,
    'filter_status' => $status_filter,
    'tanggal'       => $tanggal_filter
];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <link rel="icon" type="image/png" href="../assets/images/logo-kopling-berjaya.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Data Setoran - Bank Sampah Digital</title>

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
                <h1>Data Setoran Sampah</h1>
                <p>Kelola dan verifikasi pengajuan setoran sampah dari warga.</p>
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


        <!-- PESAN STATUS -->
        <?php if ($status_notifikasi === 'diterima'): ?>

            <div class="st-alert sukses">
                Setoran berhasil diterima dan saldo tabungan warga telah diperbarui.
            </div>

        <?php elseif ($status_notifikasi === 'ditolak'): ?>

            <div class="st-alert sukses">
                Pengajuan setoran berhasil ditolak.
            </div>

        <?php elseif ($status_notifikasi === 'token_gagal'): ?>

            <div class="st-alert gagal">
                Sesi keamanan tidak valid. Silakan muat ulang halaman.
            </div>

        <?php elseif ($status_notifikasi === 'verifikasi_gagal'): ?>

            <div class="st-alert gagal">
                Verifikasi gagal. Setoran mungkin sudah diproses atau terjadi kesalahan.
            </div>

        <?php elseif ($status_notifikasi === 'alasan_gagal'): ?>

            <div class="st-alert gagal">
                Alasan penolakan wajib diisi dan maksimal 1.000 karakter.
            </div>

        <?php endif; ?>


        <!-- STATISTIK -->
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


        <!-- FILTER -->
        <section class="petugas-setoran-section">

            <div class="petugas-section-heading">
                <div>
                    <h2>Filter Data Setoran</h2>
                    <p>Cari dan temukan pengajuan setoran dengan mudah.</p>
                </div>
            </div>

            <form method="GET" action="setoran.php" class="st-filter-form">

                <div class="st-filter-group">
                    <label for="cari">Nama Warga</label>
                    <input
                        type="text"
                        name="cari"
                        id="cari"
                        placeholder="Cari nama warga..."
                        value="<?= htmlspecialchars($cari, ENT_QUOTES, 'UTF-8'); ?>"
                    >
                </div>

                <div class="st-filter-group">
                    <label for="filter_status">Status Setoran</label>
                    <select name="filter_status" id="filter_status">
                        <option value="">Semua Status</option>
                        <option value="menunggu" <?= $status_filter === 'menunggu' ? 'selected' : ''; ?>>Menunggu</option>
                        <option value="diterima" <?= $status_filter === 'diterima' ? 'selected' : ''; ?>>Diterima</option>
                        <option value="ditolak" <?= $status_filter === 'ditolak' ? 'selected' : ''; ?>>Ditolak</option>
                    </select>
                </div>

                <div class="st-filter-group">
                    <label for="tanggal">Tanggal Setoran</label>
                    <input
                        type="date"
                        name="tanggal"
                        id="tanggal"
                        value="<?= htmlspecialchars($tanggal_filter, ENT_QUOTES, 'UTF-8'); ?>"
                    >
                </div>

                <div class="st-filter-actions">
                    <button type="submit" class="st-btn-filter">Terapkan Filter</button>
                    <a href="setoran.php" class="st-btn-reset">Reset</a>
                </div>

            </form>

        </section>


        <!-- TABEL SETORAN -->
        <section class="petugas-setoran-section">

            <div class="petugas-section-heading">
                <div>
                    <h2>Seluruh Pengajuan Setoran</h2>
                    <p>Periksa data setoran dan lakukan verifikasi.</p>
                </div>
            </div>

            <div class="st-result">
                Menampilkan <strong><?= $total_data; ?></strong>
                <?= $ada_filter ? 'data sesuai filter yang dipilih.' : 'data dari seluruh pengajuan.'; ?>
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
                            <th>Harga/Kg</th>
                            <th>Total Harga</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (mysqli_num_rows($query_setoran) > 0): ?>

                            <?php $no = $offset + 1; ?>

                            <?php while ($setoran = mysqli_fetch_assoc($query_setoran)): ?>

                                <tr>

                                    <td><?= $no++; ?></td>

                                    <td><?= htmlspecialchars($setoran['nama_lengkap'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></td>

                                    <td><?= htmlspecialchars($setoran['nama_kategori'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></td>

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

                                    <td><?= number_format((float) $setoran['berat_kg'], 2, ',', '.'); ?> Kg</td>

                                    <td>Rp <?= number_format((float) $setoran['harga_per_kg'], 0, ',', '.'); ?></td>

                                    <td>Rp <?= number_format((float) $setoran['total_harga'], 0, ',', '.'); ?></td>

                                    <td>
                                        <?php if ($setoran['status'] === 'menunggu'): ?>
                                            <span class="petugas-status menunggu">Menunggu</span>
                                        <?php elseif ($setoran['status'] === 'diterima'): ?>
                                            <span class="petugas-status diterima">Diterima</span>
                                        <?php elseif ($setoran['status'] === 'ditolak'): ?>
                                            <span class="petugas-status ditolak">Ditolak</span>
                                        <?php else: ?>
                                            <span class="petugas-status">
                                                <?= htmlspecialchars($setoran['status'] ?? '-', ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <a
                                            href="detail_setoran.php?id=<?= (int) $setoran['id']; ?>"
                                            class="st-btn-detail"
                                        >
                                            Detail
                                        </a>
                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="9" class="petugas-empty">
                                    <?= $ada_filter
                                        ? 'Tidak ada setoran yang cocok dengan filter. Coba ubah atau reset filter.'
                                        : 'Belum ada data setoran sampah.'; ?>
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>


            <!-- PAGINATION -->
            <?php if ($total_halaman > 1): ?>

                <div class="st-pagination">

                    <div class="st-pagination-info">
                        Halaman <?= $halaman; ?> dari <?= $total_halaman; ?>
                    </div>

                    <div class="st-pagination-buttons">

                        <?php if ($halaman > 1): ?>
                            <a
                                href="?<?= htmlspecialchars(http_build_query(array_merge($parameter_filter, ['halaman' => $halaman - 1])), ENT_QUOTES, 'UTF-8'); ?>"
                                class="st-page-link"
                            >
                                &laquo; Sebelumnya
                            </a>
                        <?php endif; ?>

                        <?php
                        $awal  = max(1, $halaman - 2);
                        $akhir = min($total_halaman, $halaman + 2);
                        ?>

                        <?php for ($i = $awal; $i <= $akhir; $i++): ?>
                            <a
                                href="?<?= htmlspecialchars(http_build_query(array_merge($parameter_filter, ['halaman' => $i])), ENT_QUOTES, 'UTF-8'); ?>"
                                class="st-page-link <?= $i === $halaman ? 'active' : ''; ?>"
                            >
                                <?= $i; ?>
                            </a>
                        <?php endfor; ?>

                        <?php if ($halaman < $total_halaman): ?>
                            <a
                                href="?<?= htmlspecialchars(http_build_query(array_merge($parameter_filter, ['halaman' => $halaman + 1])), ENT_QUOTES, 'UTF-8'); ?>"
                                class="st-page-link"
                            >
                                Berikutnya &raquo;
                            </a>
                        <?php endif; ?>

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