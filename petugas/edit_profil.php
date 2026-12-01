<?php
session_start();

require_once '../config/koneksi.php';
require_once '../config/log_aktivitas.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'petugas') {
    header("Location: ../auth/login.php");
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$user_id = (int) $_SESSION['user_id'];
$errors  = [];
$success = '';

function e($value) {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/* =========================
   NOTIFIKASI BELUM DIBACA
========================= */
$stmt_notifikasi = mysqli_prepare(
    $conn,
    "SELECT COUNT(*) AS total FROM notifikasi WHERE user_id = ? AND dibaca = 0"
);
mysqli_stmt_bind_param($stmt_notifikasi, "i", $user_id);
mysqli_stmt_execute($stmt_notifikasi);
$data_notifikasi = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_notifikasi));
$jumlah_notifikasi = (int) ($data_notifikasi['total'] ?? 0);
mysqli_stmt_close($stmt_notifikasi);

/* =========================
   AMBIL DATA PROFIL
========================= */
$stmt = mysqli_prepare(
    $conn,
    "SELECT id, nama_lengkap, username, email, no_hp, alamat, status
     FROM users
     WHERE id = ? AND role = 'petugas'
     LIMIT 1"
);

if (!$stmt) {
    die("Gagal menyiapkan query profil.");
}

mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);

$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

mysqli_stmt_close($stmt);

if (!$user) {
    session_destroy();
    header("Location: ../auth/login.php");
    exit;
}

/* =========================
   PROSES UPDATE
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrf_token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $csrf_token)) {
        $errors[] = "Token keamanan tidak valid. Silakan coba lagi.";
    }

    $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
    $username     = trim($_POST['username'] ?? '');
    $email        = trim($_POST['email'] ?? '');
    $no_hp        = trim($_POST['no_hp'] ?? '');
    $alamat       = trim($_POST['alamat'] ?? '');

    /* VALIDASI */

    if ($nama_lengkap === '') {
        $errors[] = "Nama lengkap wajib diisi.";
    } elseif (mb_strlen($nama_lengkap) > 100) {
        $errors[] = "Nama lengkap maksimal 100 karakter.";
    }

    if ($username === '') {
        $errors[] = "Username wajib diisi.";
    } elseif (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
        $errors[] = "Username hanya boleh berisi huruf, angka, titik, underscore, dan tanda minus.";
    }

    if ($email === '') {
        $errors[] = "Email wajib diisi.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Format email tidak valid.";
    } elseif (mb_strlen($email) > 150) {
        $errors[] = "Email maksimal 150 karakter.";
    }

    if ($no_hp !== '' && !preg_match('/^[0-9+\-\s()]{8,20}$/', $no_hp)) {
        $errors[] = "Format nomor HP tidak valid.";
    }

    if (mb_strlen($alamat) > 500) {
        $errors[] = "Alamat maksimal 500 karakter.";
    }

    /* CEK DUPLIKAT USERNAME / EMAIL */

    if (empty($errors)) {

        $stmt = mysqli_prepare(
            $conn,
            "SELECT id
             FROM users
             WHERE (username = ? OR email = ?)
             AND id != ?
             LIMIT 1"
        );

        if (!$stmt) {
            $errors[] = "Gagal menyiapkan pemeriksaan data.";
        } else {

            mysqli_stmt_bind_param($stmt, "ssi", $username, $email, $user_id);
            mysqli_stmt_execute($stmt);

            $duplicate_result = mysqli_stmt_get_result($stmt);

            if (mysqli_num_rows($duplicate_result) > 0) {
                $errors[] = "Username atau email sudah digunakan oleh pengguna lain.";
            }

            mysqli_stmt_close($stmt);
        }
    }

    /* UPDATE DATA */

    if (empty($errors)) {

        $stmt = mysqli_prepare(
            $conn,
            "UPDATE users
             SET nama_lengkap = ?,
                 username = ?,
                 email = ?,
                 no_hp = ?,
                 alamat = ?
             WHERE id = ? AND role = 'petugas'"
        );

        if (!$stmt) {
            $errors[] = "Gagal menyiapkan proses update profil.";
        } else {

            mysqli_stmt_bind_param(
                $stmt,
                "sssssi",
                $nama_lengkap,
                $username,
                $email,
                $no_hp,
                $alamat,
                $user_id
            );

            if (mysqli_stmt_execute($stmt)) {

                $_SESSION['nama'] = $nama_lengkap;

                catatAktivitas(
                    $conn,
                    'Edit Profil',
                    'Petugas memperbarui data profilnya.'
                );

                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                $success = "Profil berhasil diperbarui.";

                /* Update data yang tampil di form */
                $user['nama_lengkap'] = $nama_lengkap;
                $user['username']     = $username;
                $user['email']        = $email;
                $user['no_hp']        = $no_hp;
                $user['alamat']       = $alamat;

            } else {
                $errors[] = "Profil gagal diperbarui. Silakan coba lagi.";
            }

            mysqli_stmt_close($stmt);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>

    <link rel="icon" type="image/png" href="../assets/images/logo-kopling-berjaya.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Profil - Bank Sampah Digital</title>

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
                <h1>Edit Profil</h1>
                <p>Perbarui informasi pribadi akun petugas Anda.</p>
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
        <?php if ($success !== ''): ?>
            <div class="ep-alert sukses">
                <?= e($success); ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="ep-alert gagal">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>


        <!-- FORM EDIT PROFIL -->
        <section class="petugas-setoran-section">

            <div class="petugas-section-heading">
                <h2>Data Pribadi</h2>
                <p>Pastikan data yang Anda masukkan sudah benar sebelum disimpan.</p>
            </div>

            <form method="POST" action="">

                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']); ?>">

                <div class="ep-grid">

                    <div class="ep-group full">
                        <label for="nama_lengkap">Nama Lengkap</label>
                        <input
                            type="text"
                            id="nama_lengkap"
                            name="nama_lengkap"
                            maxlength="100"
                            required
                            value="<?= e($user['nama_lengkap'] ?? ''); ?>"
                        >
                    </div>

                    <div class="ep-group">
                        <label for="username">Username</label>
                        <input
                            type="text"
                            id="username"
                            name="username"
                            maxlength="50"
                            required
                            value="<?= e($user['username'] ?? ''); ?>"
                        >
                        <div class="ep-help">
                            3–50 karakter. Gunakan huruf, angka, titik, underscore, atau tanda minus.
                        </div>
                    </div>

                    <div class="ep-group">
                        <label for="email">Email</label>
                        <input
                            type="email"
                            id="email"
                            name="email"
                            maxlength="150"
                            required
                            value="<?= e($user['email'] ?? ''); ?>"
                        >
                    </div>

                    <div class="ep-group full">
                        <label for="no_hp">Nomor HP</label>
                        <input
                            type="text"
                            id="no_hp"
                            name="no_hp"
                            maxlength="20"
                            value="<?= e($user['no_hp'] ?? ''); ?>"
                        >
                    </div>

                    <div class="ep-group full">
                        <label for="alamat">Alamat</label>
                        <textarea
                            id="alamat"
                            name="alamat"
                            maxlength="500"
                        ><?= e($user['alamat'] ?? ''); ?></textarea>
                    </div>

                </div>


                <div class="ep-status-info">

                    Status akun:
                    <strong><?= e(ucfirst($user['status'] ?? '-')); ?></strong>

                    <br>

                    Perubahan password dilakukan melalui menu
                    <strong>Ubah Password</strong>.

                </div>
                <div class="ep-actions">
                        <a href="profil.php" class="pw-btn pw-btn-kembali">
                         Kembali ke Profil
                        </a>

                    <a href="profil.php" class="ep-btn ep-btn-batal">Batal</a>

                    <button type="submit" class="ep-btn ep-btn-simpan">
                        Simpan Perubahan
                    </button>

                </div>

            </form>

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