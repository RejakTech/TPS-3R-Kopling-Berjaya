<?php
session_start();

require_once '../config/koneksi.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'petugas') {
    header("Location: ../auth/login.php");
    exit;
}

$user_id = (int) $_SESSION['user_id'];

function e($value) {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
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
// DATA PROFIL PETUGAS
// =============================

$stmt = mysqli_prepare(
    $conn,
    "SELECT id, nama_lengkap, username, email, no_hp, alamat, role, status, foto_profil
    FROM users
    WHERE id = ? AND role = 'petugas'
    LIMIT 1"
);

if (!$stmt) {
    die("Terjadi kesalahan saat mengambil data profil.");
}

mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);

$petugas = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

mysqli_stmt_close($stmt);

if (!$petugas) {
    session_unset();
    session_destroy();

    header("Location: ../auth/login.php");
    exit;
}

$nama_lengkap = $petugas['nama_lengkap'] ?? '-';
$username     = $petugas['username'] ?? '-';
$email        = $petugas['email'] ?? '-';
$no_hp        = $petugas['no_hp'] ?? '-';
$alamat       = $petugas['alamat'] ?? '-';
$status       = $petugas['status'] ?? '-';
$foto_profil = $petugas['foto_profil'] ?? '';

$url_foto_profil = '';

if (!empty($foto_profil)) {
    $url_foto_profil = '../uploads/profil/' . rawurlencode(basename($foto_profil));
}

$status_label = ucfirst(strtolower($status));
$status_class = ($status === 'aktif') ? 'status-aktif' : 'status-nonaktif';
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <link rel="icon" type="image/png" href="../assets/images/logo-kopling-berjaya.png">

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Profil Petugas - Bank Sampah Digital</title>

    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/petugas.css">

    <!-- PERBAIKAN FOTO PROFIL: foto selalu memenuhi lingkaran, tidak peduli rasio gambar -->
    <style>
        .pf-avatar {
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            padding: 0;
            overflow: hidden;
            border-radius: 50%;
        }

        .pf-avatar img {
            display: block;
            width: 100%;
            height: 100%;
            max-width: none;
            border-radius: 50%;
            object-fit: cover;
            object-position: center;
        }
    </style>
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

        <a href="notifikasi.php" class="sidebar-link">
            <span class="sidebar-icon">🔔</span>
            <span>Notifikasi</span>
        </a>

        <div class="sidebar-section-title">Akun</div>

        <a href="profil.php" class="sidebar-link active">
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
                <h1>Profil Petugas</h1>
                <p>Informasi akun petugas yang sedang digunakan.</p>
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


        <!-- KARTU PROFIL -->
        <div class="pf-card">

            <div class="pf-top">

                <div class="pf-avatar">
                    <?php if (!empty($url_foto_profil)): ?>
                        <img
                            src="<?= e($url_foto_profil); ?>"
                            alt="Foto Profil Petugas"
                        >
                    <?php else: ?>
                        <?= e(strtoupper(mb_substr($nama_lengkap, 0, 1, 'UTF-8'))); ?>
                    <?php endif; ?>
                </div>

                <div class="pf-top-info">
                    <h3><?= e($nama_lengkap); ?></h3>
                    <p>Petugas · @<?= e($username); ?></p>
                </div>

            </div>


            <div class="pf-content">

                <h3 class="pf-section-title">Informasi Akun</h3>

                <div class="pf-grid">

                    <div class="pf-item">
                        <span class="pf-label">Nama Lengkap</span>
                        <div class="pf-value"><?= e($nama_lengkap); ?></div>
                    </div>

                    <div class="pf-item">
                        <span class="pf-label">Username</span>
                        <div class="pf-value"><?= e($username); ?></div>
                    </div>

                    <div class="pf-item">
                        <span class="pf-label">Email</span>
                        <div class="pf-value"><?= e($email); ?></div>
                    </div>

                    <div class="pf-item">
                        <span class="pf-label">Nomor HP</span>
                        <div class="pf-value"><?= e($no_hp); ?></div>
                    </div>

                    <div class="pf-item full">
                        <span class="pf-label">Alamat</span>
                        <div class="pf-value"><?= e($alamat); ?></div>
                    </div>

                    <div class="pf-item">
                        <span class="pf-label">Role</span>
                        <div class="pf-value">Petugas</div>
                    </div>

                    <div class="pf-item">
                        <span class="pf-label">Status Akun</span>
                        <div class="pf-value">
                            <span class="status-badge <?= $status_class; ?>">
                                <?= e($status_label); ?>
                            </span>
                        </div>
                    </div>

                </div>


                <div class="pf-actions">

                    <a href="dashboard.php" class="pf-btn pf-btn-kembali">
                        ← Kembali ke Dashboard
                    </a>

                    <a href="edit_profil.php" class="pf-btn pf-btn-edit">
                        ✎ Edit Profil
                    </a>

                    <a href="ubah_password.php" class="pf-btn pf-btn-password">
                        🔐 Ubah Password
                    </a>

                </div>

            </div>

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