<?php
session_start();

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'warga') {
    header("Location: ../auth/login.php");
    exit;
}

include_once '../config/koneksi.php';
require_once '../config/log_aktivitas.php';

// CSRF Token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$user_id = (int) $_SESSION['user_id'];

$pesan = '';
$tipe_pesan = '';

// ===================================
// PENGATURAN FOTO PROFIL
// ===================================

const FOTO_MAKS_BYTE = 2 * 1024 * 1024; // 2 MB

$folder_foto = dirname(__DIR__) . '/uploads/profil/';

$tipe_foto_diizinkan = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
];

// Hapus file foto lama dari server (aman dari path traversal)
function hapusFileFoto($folder, $nama_file)
{
    $nama_file = basename((string) $nama_file);

    if ($nama_file === '') {
        return;
    }

    $path = $folder . $nama_file;

    if (is_file($path)) {
        @unlink($path);
    }
}

// ===================================
// PROSES FORM
// ===================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $aksi = $_POST['aksi'] ?? 'update_profil';

    // Kiriman melebihi batas post_max_size sehingga $_POST kosong
    if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {

        $pesan = "Ukuran file terlalu besar. Maksimal 2 MB.";
        $tipe_pesan = 'error';

    } elseif (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {

        $pesan = "Token keamanan tidak valid.";
        $tipe_pesan = 'error';

    } elseif ($aksi === 'ganti_foto') {

        // ---------------------------------
        // UPLOAD FOTO PROFIL
        // ---------------------------------

        $file = $_FILES['foto_profil'] ?? null;

        if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {

            $pesan = "Silakan pilih foto terlebih dahulu.";
            $tipe_pesan = 'error';

        } elseif (
            $file['error'] === UPLOAD_ERR_INI_SIZE ||
            $file['error'] === UPLOAD_ERR_FORM_SIZE
        ) {

            $pesan = "Ukuran foto terlalu besar. Maksimal 2 MB.";
            $tipe_pesan = 'error';

        } elseif ($file['error'] !== UPLOAD_ERR_OK) {

            $pesan = "Foto gagal diunggah. Silakan coba lagi.";
            $tipe_pesan = 'error';

        } elseif ($file['size'] > FOTO_MAKS_BYTE) {

            $pesan = "Ukuran foto terlalu besar. Maksimal 2 MB.";
            $tipe_pesan = 'error';

        } elseif (!is_uploaded_file($file['tmp_name'])) {

            $pesan = "File yang dikirim tidak valid.";
            $tipe_pesan = 'error';

        } else {

            // Periksa tipe file dari isi file, bukan dari nama
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file['tmp_name']);

            $info_gambar = @getimagesize($file['tmp_name']);

            if (!isset($tipe_foto_diizinkan[$mime]) || $info_gambar === false) {

                $pesan = "Format foto harus JPG, PNG, atau WEBP.";
                $tipe_pesan = 'error';

            } elseif ($info_gambar[0] > 6000 || $info_gambar[1] > 6000) {

                $pesan = "Dimensi foto terlalu besar. Maksimal 6000 x 6000 piksel.";
                $tipe_pesan = 'error';

            } else {

                if (!is_dir($folder_foto)) {
                    @mkdir($folder_foto, 0755, true);
                }

                $nama_baru = 'profil_' . $user_id . '_' .
                    bin2hex(random_bytes(8)) . '.' .
                    $tipe_foto_diizinkan[$mime];

                if (!move_uploaded_file($file['tmp_name'], $folder_foto . $nama_baru)) {

                    $pesan = "Foto gagal disimpan di server.";
                    $tipe_pesan = 'error';

                } else {

                    // Ambil foto lama
                    $foto_lama = '';

                    $stmt_lama = mysqli_prepare(
                        $conn,
                        "SELECT foto_profil FROM users WHERE id = ? AND role = 'warga' LIMIT 1"
                    );

                    if ($stmt_lama) {
                        mysqli_stmt_bind_param($stmt_lama, "i", $user_id);
                        mysqli_stmt_execute($stmt_lama);
                        $baris_lama = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_lama));
                        $foto_lama = $baris_lama['foto_profil'] ?? '';
                        mysqli_stmt_close($stmt_lama);
                    }

                    // Simpan nama file baru
                    $stmt_foto = mysqli_prepare(
                        $conn,
                        "UPDATE users SET foto_profil = ? WHERE id = ? AND role = 'warga'"
                    );

                    if ($stmt_foto) {

                        mysqli_stmt_bind_param($stmt_foto, "si", $nama_baru, $user_id);

                        if (mysqli_stmt_execute($stmt_foto)) {

                            hapusFileFoto($folder_foto, $foto_lama);

                            $_SESSION['foto_profil'] = $nama_baru;

                            if (!catatAktivitas(
                                $conn,
                                'Foto Profil Diperbarui',
                                'Foto profil akun berhasil diperbarui.'
                            )) {
                                error_log("Gagal mencatat aktivitas foto profil user #" . $user_id);
                            }

                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                            $pesan = "Foto profil berhasil diperbarui.";
                            $tipe_pesan = 'success';

                        } else {

                            hapusFileFoto($folder_foto, $nama_baru);

                            $pesan = "Gagal menyimpan foto profil.";
                            $tipe_pesan = 'error';
                        }

                        mysqli_stmt_close($stmt_foto);

                    } else {

                        hapusFileFoto($folder_foto, $nama_baru);

                        $pesan = "Terjadi kesalahan pada sistem.";
                        $tipe_pesan = 'error';
                    }
                }
            }
        }

    } elseif ($aksi === 'hapus_foto') {

        // ---------------------------------
        // HAPUS FOTO PROFIL
        // ---------------------------------

        $foto_lama = '';

        $stmt_lama = mysqli_prepare(
            $conn,
            "SELECT foto_profil FROM users WHERE id = ? AND role = 'warga' LIMIT 1"
        );

        if ($stmt_lama) {
            mysqli_stmt_bind_param($stmt_lama, "i", $user_id);
            mysqli_stmt_execute($stmt_lama);
            $baris_lama = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_lama));
            $foto_lama = $baris_lama['foto_profil'] ?? '';
            mysqli_stmt_close($stmt_lama);
        }

        $stmt_hapus = mysqli_prepare(
            $conn,
            "UPDATE users SET foto_profil = NULL WHERE id = ? AND role = 'warga'"
        );

        if ($stmt_hapus) {

            mysqli_stmt_bind_param($stmt_hapus, "i", $user_id);

            if (mysqli_stmt_execute($stmt_hapus)) {

                hapusFileFoto($folder_foto, $foto_lama);

                unset($_SESSION['foto_profil']);

                if (!catatAktivitas(
                    $conn,
                    'Foto Profil Dihapus',
                    'Foto profil akun berhasil dihapus.'
                )) {
                    error_log("Gagal mencatat aktivitas hapus foto user #" . $user_id);
                }

                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                $pesan = "Foto profil berhasil dihapus.";
                $tipe_pesan = 'success';

            } else {

                $pesan = "Gagal menghapus foto profil.";
                $tipe_pesan = 'error';
            }

            mysqli_stmt_close($stmt_hapus);

        } else {

            $pesan = "Terjadi kesalahan pada sistem.";
            $tipe_pesan = 'error';
        }

    } else {

        // ---------------------------------
        // UPDATE DATA PROFIL
        // ---------------------------------

        $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $no_hp = trim($_POST['no_hp'] ?? '');
        $alamat = trim($_POST['alamat'] ?? '');

        if ($nama_lengkap === '' || mb_strlen($nama_lengkap) > 100) {
            $pesan = "Nama lengkap wajib diisi dan maksimal 100 karakter.";
            $tipe_pesan = 'error';

        } elseif ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $pesan = "Format email tidak valid.";
            $tipe_pesan = 'error';

        } elseif (mb_strlen($no_hp) > 20) {
            $pesan = "Nomor HP maksimal 20 karakter.";
            $tipe_pesan = 'error';

        } elseif (mb_strlen($alamat) > 500) {
            $pesan = "Alamat maksimal 500 karakter.";
            $tipe_pesan = 'error';

        } else {

            // Cek email digunakan user lain
            $stmt = mysqli_prepare(
                $conn,
                "SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1"
            );

            if (!$stmt) {
                $pesan = "Terjadi kesalahan pada sistem.";
                $tipe_pesan = 'error';

            } else {

                mysqli_stmt_bind_param($stmt, "si", $email, $user_id);
                mysqli_stmt_execute($stmt);

                $result_cek = mysqli_stmt_get_result($stmt);
                $email_dipakai = mysqli_num_rows($result_cek) > 0;

                mysqli_stmt_close($stmt);

                if ($email_dipakai) {

                    $pesan = "Email tersebut sudah digunakan oleh akun lain.";
                    $tipe_pesan = 'error';

                } else {

                    $stmt_update = mysqli_prepare(
                        $conn,
                        "UPDATE users
                         SET nama_lengkap = ?, email = ?, no_hp = ?, alamat = ?
                         WHERE id = ? AND role = 'warga'"
                    );

                    if (!$stmt_update) {

                        $pesan = "Gagal menyiapkan proses update.";
                        $tipe_pesan = 'error';

                    } else {

                        mysqli_stmt_bind_param(
                            $stmt_update,
                            "ssssi",
                            $nama_lengkap,
                            $email,
                            $no_hp,
                            $alamat,
                            $user_id
                        );

                        if (mysqli_stmt_execute($stmt_update)) {

                            $_SESSION['nama'] = $nama_lengkap;

                            if (!catatAktivitas(
                                $conn,
                                'Profil Diperbarui',
                                'Data profil akun berhasil diperbarui.'
                            )) {
                                error_log(
                                    "Gagal mencatat aktivitas perubahan profil untuk user #" . $user_id
                                );
                            }

                            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                            $pesan = "Profil berhasil diperbarui.";
                            $tipe_pesan = 'success';

                        } else {

                            $pesan = "Gagal memperbarui profil.";
                            $tipe_pesan = 'error';
                        }

                        mysqli_stmt_close($stmt_update);
                    }
                }
            }
        }
    }
}

// ===================================
// AMBIL DATA PROFIL
// ===================================

$stmt = mysqli_prepare(
    $conn,
    "SELECT id, nama_lengkap, username, email, no_hp, alamat, status, foto_profil
     FROM users
     WHERE id = ? AND role = 'warga'
     LIMIT 1"
);

if (!$stmt) {
    die("Gagal mengambil data profil.");
}

mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$user = mysqli_fetch_assoc($result);

mysqli_stmt_close($stmt);

if (!$user) {
    session_destroy();
    header("Location: ../auth/login.php");
    exit;
}

// Data tampilan
$nama_lengkap = $user['nama_lengkap'] ?? '';
$username = $user['username'] ?? '';
$email = $user['email'] ?? '';
$no_hp = $user['no_hp'] ?? '';
$alamat = $user['alamat'] ?? '';
$status = $user['status'] ?? 'aktif';

$inisial = strtoupper(mb_substr($nama_lengkap, 0, 1));

// Foto profil
$nama_foto = basename((string) ($user['foto_profil'] ?? ''));
$ada_foto = $nama_foto !== '' && is_file($folder_foto . $nama_foto);
$url_foto = '../uploads/profil/' . rawurlencode($nama_foto);

$_SESSION['foto_profil'] = $ada_foto ? $nama_foto : '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <link rel="icon" type="image/png" href="../assets/images/logo-kopling-berjaya.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Profil Saya - Bank Sampah Digital</title>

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

            <a href="profil.php" class="sidebar-link active">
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

    <!-- OVERLAY -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- KONTEN UTAMA -->
    <main class="main-area">

        <!-- HEADER -->
        <div class="page-header-row">

            <div class="warga-heading">

                <div class="warga-title-line">
                    <h1>Profil Saya</h1>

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

                <p>Kelola informasi pribadi akun Bank Sampah Digital.</p>

            </div>

            <a href="dashboard.php" class="btn-kembali">
                <span>←</span>
                Kembali ke Dashboard
            </a>

        </div>

        <!-- ALERT -->
        <?php if ($pesan !== ''): ?>

            <div class="profil-alert <?= $tipe_pesan === 'success' ? 'success' : 'error' ?>">
                <i class="fa-solid <?= $tipe_pesan === 'success' ? 'fa-circle-check' : 'fa-triangle-exclamation' ?>"></i>
                <?= htmlspecialchars($pesan, ENT_QUOTES, 'UTF-8') ?>
            </div>

        <?php endif; ?>

        <!-- GRID PROFIL -->
        <div class="profil-grid">

            <!-- RINGKASAN PROFIL -->
            <div class="profil-card">

                <div class="profil-summary">

                    <!-- FOTO PROFIL -->
                    <form
                        method="POST"
                        action="profil.php"
                        enctype="multipart/form-data"
                        id="formFoto"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                        >

                        <input type="hidden" name="aksi" value="ganti_foto">

                        <div class="profil-avatar-wrap">

                            <div class="profil-avatar" id="avatarBox">

                                <?php if ($ada_foto): ?>
                                    <img
                                        src="<?= htmlspecialchars($url_foto, ENT_QUOTES, 'UTF-8') ?>"
                                        alt="Foto profil"
                                        id="avatarImg"
                                    >
                                <?php else: ?>
                                    <span id="avatarInisial">
                                        <?= htmlspecialchars($inisial, ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                <?php endif; ?>

                            </div>

                            <label
                                for="foto_profil"
                                class="profil-avatar-edit"
                                title="Pilih foto"
                            >
                                <i class="fa-solid fa-camera"></i>
                            </label>

                            <input
                                type="file"
                                name="foto_profil"
                                id="foto_profil"
                                accept="image/jpeg,image/png,image/webp"
                                hidden
                            >

                        </div>

                        <p class="profil-foto-hint">
                            JPG, PNG, atau WEBP. Maksimal 2 MB.
                        </p>

                        <p class="profil-foto-error" id="fotoError" hidden></p>

                        <div class="profil-foto-actions" id="fotoActions" hidden>

                            <button type="submit" class="btn-foto-simpan">
                                <i class="fa-solid fa-floppy-disk"></i>
                                Simpan Foto
                            </button>

                            <button type="button" class="btn-foto-batal" id="fotoBatal">
                                Batal
                            </button>

                        </div>

                    </form>

                    <?php if ($ada_foto): ?>

                        <form
                            method="POST"
                            action="profil.php"
                            class="profil-foto-hapus"
                            onsubmit="return confirm('Hapus foto profil?');"
                        >

                            <input
                                type="hidden"
                                name="csrf_token"
                                value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                            >

                            <input type="hidden" name="aksi" value="hapus_foto">

                            <button type="submit" class="btn-foto-hapus">
                                <i class="fa-solid fa-trash-can"></i>
                                Hapus foto
                            </button>

                        </form>

                    <?php endif; ?>

                    <h2>
                        <?= htmlspecialchars($nama_lengkap, ENT_QUOTES, 'UTF-8') ?>
                    </h2>

                    <p class="username">
                        @<?= htmlspecialchars($username, ENT_QUOTES, 'UTF-8') ?>
                    </p>

                    <span class="status-akun">
                        <span class="status-dot"></span>
                        <?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?>
                    </span>

                    <div class="profil-info">

                        <div class="profil-info-item">
                            <span class="profil-info-label">Email</span>

                            <div class="profil-info-value">
                                <?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>
                            </div>
                        </div>

                        <div class="profil-info-item">
                            <span class="profil-info-label">Nomor HP</span>

                            <div class="profil-info-value">
                                <?= htmlspecialchars($no_hp ?: '-', ENT_QUOTES, 'UTF-8') ?>
                            </div>
                        </div>

                        <div class="profil-info-item">
                            <span class="profil-info-label">Alamat</span>

                            <div class="profil-info-value">
                                <?= nl2br(htmlspecialchars($alamat ?: '-', ENT_QUOTES, 'UTF-8')) ?>
                            </div>
                        </div>

                    </div>

                    <div class="profil-shortcuts">

                        <a href="ubah_password.php" class="btn-ubah-password">
                            <i class="fa-solid fa-lock"></i>
                            Ubah Password
                        </a>

                        <a href="aktivitas.php" class="btn-aktivitas">
                            <i class="fa-solid fa-clock-rotate-left"></i>
                            Aktivitas Saya
                        </a>

                    </div>

                </div>

            </div>

            <!-- FORM EDIT PROFIL -->
            <div class="profil-card profil-form-card">

                <div class="profil-form-heading">

                    <h2>Informasi Pribadi</h2>

                    <p>Perbarui informasi yang digunakan pada akun Anda.</p>

                </div>

                <form method="POST" action="profil.php">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                    >

                    <input type="hidden" name="aksi" value="update_profil">

                    <div class="profil-form-grid">

                        <div class="profil-form-group">

                            <label for="nama_lengkap">Nama Lengkap</label>

                            <input
                                type="text"
                                id="nama_lengkap"
                                name="nama_lengkap"
                                value="<?= htmlspecialchars($nama_lengkap, ENT_QUOTES, 'UTF-8') ?>"
                                maxlength="100"
                                required
                            >

                        </div>

                        <div class="profil-form-group">

                            <label for="username">Username</label>

                            <input
                                type="text"
                                id="username"
                                value="<?= htmlspecialchars($username, ENT_QUOTES, 'UTF-8') ?>"
                                readonly
                            >

                            <span class="profil-form-help">
                                Username tidak dapat diubah.
                            </span>

                        </div>

                        <div class="profil-form-group">

                            <label for="email">Email</label>

                            <input
                                type="email"
                                id="email"
                                name="email"
                                value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                                maxlength="150"
                                required
                            >

                        </div>

                        <div class="profil-form-group">

                            <label for="no_hp">Nomor HP</label>

                            <input
                                type="text"
                                id="no_hp"
                                name="no_hp"
                                value="<?= htmlspecialchars($no_hp, ENT_QUOTES, 'UTF-8') ?>"
                                maxlength="20"
                                placeholder="Contoh: 081234567890"
                            >

                        </div>

                        <div class="profil-form-group full">

                            <label for="alamat">Alamat</label>

                            <textarea
                                id="alamat"
                                name="alamat"
                                maxlength="500"
                                placeholder="Masukkan alamat lengkap Anda..."
                            ><?= htmlspecialchars($alamat, ENT_QUOTES, 'UTF-8') ?></textarea>

                            <span class="profil-form-help">
                                Maksimal 500 karakter.
                            </span>

                        </div>

                    </div>

                    <div class="profil-form-actions">

                        <button type="submit" class="btn-simpan-profil">
                            <i class="fa-solid fa-floppy-disk"></i>
                            Simpan Perubahan
                        </button>

                    </div>

                </form>

            </div>

        </div>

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

    /* ===== PRATINJAU FOTO PROFIL ===== */
    const inputFoto   = document.getElementById('foto_profil');
    const avatarBox   = document.getElementById('avatarBox');
    const fotoActions = document.getElementById('fotoActions');
    const fotoBatal   = document.getElementById('fotoBatal');
    const fotoError   = document.getElementById('fotoError');

    if (!inputFoto || !avatarBox) return;

    const isiAwal = avatarBox.innerHTML;
    const tipeBoleh = ['image/jpeg', 'image/png', 'image/webp'];
    const maksByte = 2 * 1024 * 1024;

    function tampilError(teks) {
        fotoError.textContent = teks;
        fotoError.hidden = false;
    }

    function resetPilihan() {
        inputFoto.value = '';
        avatarBox.innerHTML = isiAwal;
        fotoActions.hidden = true;
        fotoError.hidden = true;
    }

    inputFoto.addEventListener('change', function () {

        fotoError.hidden = true;

        const file = inputFoto.files[0];

        if (!file) {
            resetPilihan();
            return;
        }

        if (tipeBoleh.indexOf(file.type) === -1) {
            resetPilihan();
            tampilError('Format foto harus JPG, PNG, atau WEBP.');
            return;
        }

        if (file.size > maksByte) {
            resetPilihan();
            tampilError('Ukuran foto terlalu besar. Maksimal 2 MB.');
            return;
        }

        const pembaca = new FileReader();

        pembaca.onload = function (e) {
            avatarBox.innerHTML = '';

            const img = document.createElement('img');
            img.src = e.target.result;
            img.alt = 'Pratinjau foto profil';

            avatarBox.appendChild(img);
            fotoActions.hidden = false;
        };

        pembaca.readAsDataURL(file);
    });

    fotoBatal.addEventListener('click', resetPilihan);
});
</script>

</body>
</html>