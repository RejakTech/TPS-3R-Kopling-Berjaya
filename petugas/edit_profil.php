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
$errors = [];
$success = '';

function e($value) {
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/* =========================
   NOTIFIKASI
========================= */

$stmt_notifikasi = mysqli_prepare(
    $conn,
    "SELECT COUNT(*) AS total
     FROM notifikasi
     WHERE user_id = ? AND dibaca = 0"
);

mysqli_stmt_bind_param($stmt_notifikasi, "i", $user_id);
mysqli_stmt_execute($stmt_notifikasi);

$data_notifikasi = mysqli_fetch_assoc(
    mysqli_stmt_get_result($stmt_notifikasi)
);

$jumlah_notifikasi = (int) ($data_notifikasi['total'] ?? 0);
mysqli_stmt_close($stmt_notifikasi);


/* =========================
   AMBIL DATA PROFIL
========================= */

$stmt = mysqli_prepare(
    $conn,
    "SELECT id, nama_lengkap, username, email, no_hp, alamat, status, foto_profil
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
    session_unset();
    session_destroy();

    header("Location: ../auth/login.php");
    exit;
}


/* =========================
   FOTO PROFIL SAAT INI
========================= */

$foto_profil = $user['foto_profil'] ?? '';
$url_foto_profil = '';

if (!empty($foto_profil)) {
    $url_foto_profil = '../uploads/profil/' . rawurlencode(basename($foto_profil));
}


/* =========================
   PROSES FORM
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrf_token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $csrf_token)) {
        $errors[] = "Token keamanan tidak valid. Silakan coba lagi.";
    }

    $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $no_hp = trim($_POST['no_hp'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');

    /* VALIDASI NAMA */

    if ($nama_lengkap === '') {
        $errors[] = "Nama lengkap wajib diisi.";
    } elseif (mb_strlen($nama_lengkap) > 100) {
        $errors[] = "Nama lengkap maksimal 100 karakter.";
    }

    /* VALIDASI USERNAME */

    if ($username === '') {
        $errors[] = "Username wajib diisi.";
    } elseif (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
        $errors[] = "Username hanya boleh berisi huruf, angka, titik, underscore, dan tanda minus.";
    }

    /* VALIDASI EMAIL */

    if ($email === '') {
        $errors[] = "Email wajib diisi.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Format email tidak valid.";
    } elseif (mb_strlen($email) > 150) {
        $errors[] = "Email maksimal 150 karakter.";
    }

    /* VALIDASI NOMOR HP */

    if ($no_hp !== '' && !preg_match('/^[0-9+\-\s()]{8,20}$/', $no_hp)) {
        $errors[] = "Format nomor HP tidak valid.";
    }

    /* VALIDASI ALAMAT */

    if (mb_strlen($alamat) > 500) {
        $errors[] = "Alamat maksimal 500 karakter.";
    }


    /* =========================
       CEK DUPLIKAT DATA
    ========================= */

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

            mysqli_stmt_bind_param(
                $stmt,
                "ssi",
                $username,
                $email,
                $user_id
            );

            mysqli_stmt_execute($stmt);

            $duplicate_result = mysqli_stmt_get_result($stmt);

            if (mysqli_num_rows($duplicate_result) > 0) {
                $errors[] = "Username atau email sudah digunakan oleh pengguna lain.";
            }

            mysqli_stmt_close($stmt);
        }
    }


    /* =========================
       VALIDASI UPLOAD FOTO
    ========================= */

    $foto_baru = null;
    $folder_upload = dirname(__DIR__) . '/uploads/profil/';

    if (
        empty($errors) &&
        isset($_FILES['foto_profil']) &&
        $_FILES['foto_profil']['error'] !== UPLOAD_ERR_NO_FILE
    ) {

        $file = $_FILES['foto_profil'];

        if ($file['error'] !== UPLOAD_ERR_OK) {

            $errors[] = "Terjadi kesalahan saat mengunggah foto.";

        } elseif ($file['size'] > 2 * 1024 * 1024) {

            $errors[] = "Ukuran foto maksimal 2 MB.";

        } elseif (!is_uploaded_file($file['tmp_name'])) {

            $errors[] = "File upload tidak valid.";

        } else {

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file['tmp_name']);

            $format_diizinkan = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            if (!isset($format_diizinkan[$mime])) {

                $errors[] = "Format foto harus JPG, PNG, atau WEBP.";

            } elseif (@getimagesize($file['tmp_name']) === false) {

                $errors[] = "File yang dipilih bukan gambar yang valid.";

            } else {

                if (!is_dir($folder_upload)) {
                    if (!mkdir($folder_upload, 0755, true) && !is_dir($folder_upload)) {
                        $errors[] = "Folder penyimpanan foto gagal dibuat.";
                    }
                }

                if (empty($errors) && !is_writable($folder_upload)) {
                    $errors[] = "Folder uploads/profil tidak dapat ditulisi.";
                }

                if (empty($errors)) {

                    $ekstensi = $format_diizinkan[$mime];

                    $foto_baru = 'petugas_' . $user_id . '_' .
                        bin2hex(random_bytes(8)) . '.' . $ekstensi;
                }
            }
        }
    }


    /* =========================
       UPDATE DATABASE
    ========================= */

    if (empty($errors)) {

        $foto_lama = $user['foto_profil'] ?? '';

        if ($foto_baru !== null) {

            $stmt = mysqli_prepare(
                $conn,
                "UPDATE users
                 SET nama_lengkap = ?,
                     username = ?,
                     email = ?,
                     no_hp = ?,
                     alamat = ?,
                     foto_profil = ?
                 WHERE id = ? AND role = 'petugas'"
            );

            if ($stmt) {
                mysqli_stmt_bind_param(
                    $stmt,
                    "ssssssi",
                    $nama_lengkap,
                    $username,
                    $email,
                    $no_hp,
                    $alamat,
                    $foto_baru,
                    $user_id
                );
            } else {
                $errors[] = "Gagal menyiapkan proses update profil.";
            }

        } else {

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

            if ($stmt) {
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
            } else {
                $errors[] = "Gagal menyiapkan proses update profil.";
            }
        }


        if (empty($errors)) {

            $upload_berhasil = true;

            /* SIMPAN FILE FOTO */

            if ($foto_baru !== null) {

                if (!move_uploaded_file(
                    $_FILES['foto_profil']['tmp_name'],
                    $folder_upload . $foto_baru
                )) {
                    $errors[] = "Foto gagal disimpan ke folder uploads/profil.";
                    $upload_berhasil = false;
                }
            }


            /* EKSEKUSI UPDATE */

            if ($upload_berhasil) {

                if (mysqli_stmt_execute($stmt)) {

                    $_SESSION['nama'] = $nama_lengkap;

                    $user['nama_lengkap'] = $nama_lengkap;
                    $user['username'] = $username;
                    $user['email'] = $email;
                    $user['no_hp'] = $no_hp;
                    $user['alamat'] = $alamat;

                    if ($foto_baru !== null) {

                        $user['foto_profil'] = $foto_baru;
                        $foto_profil = $foto_baru;

                        $url_foto_profil = '../uploads/profil/' .
                            rawurlencode($foto_baru);

                        /* HAPUS FOTO LAMA */

                        if (
                            !empty($foto_lama) &&
                            basename($foto_lama) !== $foto_baru
                        ) {
                            $path_foto_lama = $folder_upload . basename($foto_lama);

                            if (is_file($path_foto_lama)) {
                                unlink($path_foto_lama);
                            }
                        }
                    }

                    catatAktivitas(
                        $conn,
                        'Edit Profil',
                        'Petugas memperbarui data profilnya.'
                    );

                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    $success = "Profil berhasil diperbarui.";

                } else {

                    $errors[] = "Profil gagal diperbarui. Silakan coba lagi.";

                    /* HAPUS FILE BARU JIKA UPDATE GAGAL */

                    if ($foto_baru !== null) {
                        $path_foto_baru = $folder_upload . $foto_baru;

                        if (is_file($path_foto_baru)) {
                            unlink($path_foto_baru);
                        }
                    }
                }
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
    <!-- CSS halaman edit profil (langsung di sini, tidak perlu file terpisah) -->
    <style>
/* =========================================================
   Edit Profil Petugas – tema biru gradasi
========================================================= */

.petugas-setoran-section {
    --ep-navy: #0b3b57;
    --ep-blue: #12788f;
    --ep-cyan: #17b0c3;
    --ep-gradient: linear-gradient(120deg, #0e4a63 0%, #12788f 55%, #17b0c3 100%);
    --ep-gradient-btn: linear-gradient(90deg, #0b3b5a 0%, #1699ab 100%);
    --ep-ink: #14303b;
    --ep-muted: #5b747d;
    --ep-line: #d8e8ec;
    --ep-soft: #f1f8f9;
    --ep-radius: 16px;
}

/* ---------- Alert ---------- */

.ep-alert {
    margin-bottom: 20px;
    padding: 14px 18px;
    border-radius: 12px;
    border: 1px solid transparent;
    border-left-width: 5px;
    font-size: 0.95rem;
    line-height: 1.5;
}

.ep-alert.sukses {
    background: #e6f6ee;
    border-color: #b9e3cd;
    border-left-color: #1f9d68;
    color: #14513b;
}

.ep-alert.gagal {
    background: #fdeceb;
    border-color: #f2c4c0;
    border-left-color: #b3382c;
    color: #7d241b;
}

.ep-alert ul {
    margin: 0;
    padding-left: 18px;
}

.ep-alert li + li {
    margin-top: 4px;
}

/* ---------- Kartu foto profil ---------- */

.ep-photo-card {
    margin-bottom: 28px;
    background: #fff;
    border: 1px solid var(--ep-line);
    border-radius: var(--ep-radius);
    overflow: hidden;
    box-shadow: 0 6px 20px rgba(11, 59, 87, 0.07);
}

.ep-photo-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    padding: 20px 26px;
    background: var(--ep-gradient);
    color: #fff;
}

.ep-photo-heading h3 {
    margin: 0 0 3px;
    font-size: 1.1rem;
    color: #fff;
}

.ep-photo-heading p {
    margin: 0;
    font-size: 0.88rem;
    color: rgba(255, 255, 255, 0.85);
}

.ep-photo-tag {
    flex-shrink: 0;
    padding: 6px 14px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.18);
    border: 1px solid rgba(255, 255, 255, 0.4);
    color: #fff;
    font-size: 0.72rem;
    font-weight: 600;
    letter-spacing: 0.03em;
}

.ep-photo-body {
    display: flex;
    align-items: center;
    gap: 28px;
    padding: 28px 26px;
}

.ep-photo-preview {
    flex-shrink: 0;
    width: 112px;
    height: 112px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 50%;
    background: var(--ep-gradient);
    color: #fff;
    font-size: 2.6rem;
    font-weight: 700;
    box-shadow: 0 0 0 4px #fff, 0 0 0 7px #cfe6ec, 0 8px 18px rgba(18, 120, 143, 0.25);
}

.ep-photo-preview img {
    width: 100%;
    height: 100%;
    border-radius: 50%;
    object-fit: cover;
    display: block;
}

.ep-photo-info h4 {
    margin: 0 0 2px;
    font-size: 1.2rem;
    color: var(--ep-navy);
}

.ep-photo-description {
    margin: 0 0 14px;
    font-size: 0.9rem;
    color: var(--ep-muted);
}

.ep-file-input {
    position: absolute;
    width: 1px;
    height: 1px;
    opacity: 0;
    pointer-events: none;
}

.ep-upload-button {
    display: inline-flex;
    align-items: center;
    padding: 6px 14px;
    border: 1.5px solid var(--ep-blue);
    border-radius: 8px;
    background: #fff;
    color: var(--ep-blue);
    font-size: 0.82rem;
    font-weight: 600;
    cursor: pointer;
    transition: background 0.15s, color 0.15s;
}

.ep-upload-button:hover {
    background: var(--ep-gradient);
    border-color: transparent;
    color: #fff;
}

.ep-photo-info:focus-within .ep-upload-button {
    outline: 3px solid rgba(18, 120, 143, 0.35);
    outline-offset: 2px;
}

.ep-photo-help {
    margin: 10px 0 0;
    font-size: 0.8rem;
    color: var(--ep-muted);
}

/* ---------- Form ---------- */

.ep-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px 24px;
    margin-bottom: 24px;
}

.ep-group {
    display: flex;
    flex-direction: column;
    gap: 7px;
}

.ep-group.full {
    grid-column: 1 / -1;
}

.ep-group label {
    font-size: 0.88rem;
    font-weight: 600;
    color: var(--ep-navy);
}

.ep-group input,
.ep-group textarea {
    width: 100%;
    padding: 12px 14px;
    border: 1.5px solid var(--ep-line);
    border-radius: 10px;
    background: #fff;
    color: var(--ep-ink);
    font: inherit;
    font-size: 0.95rem;
    box-sizing: border-box;
    transition: border-color 0.15s, box-shadow 0.15s;
}

.ep-group input:hover,
.ep-group textarea:hover {
    border-color: #a8cbd3;
}

.ep-group input:focus,
.ep-group textarea:focus {
    outline: none;
    border-color: var(--ep-blue);
    box-shadow: 0 0 0 4px rgba(18, 120, 143, 0.15);
}

.ep-group textarea {
    min-height: 110px;
    resize: vertical;
    line-height: 1.5;
}

.ep-help {
    font-size: 0.8rem;
    color: var(--ep-muted);
    line-height: 1.4;
}

/* ---------- Info status ---------- */

.ep-status-info {
    margin-bottom: 26px;
    padding: 14px 18px;
    border-radius: 12px;
    background: var(--ep-soft);
    border: 1px dashed #a8cbd3;
    color: var(--ep-muted);
    font-size: 0.9rem;
    line-height: 1.7;
}

.ep-status-info strong {
    color: var(--ep-navy);
}

/* ---------- Tombol ---------- */

.ep-actions {
    display: flex;
    flex-wrap: wrap;
    justify-content: flex-end;
    align-items: center;
    gap: 12px;
    padding-top: 22px;
    border-top: 1px solid var(--ep-line);
}

.ep-actions .pw-btn,
.ep-actions .ep-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 11px 24px;
    border-radius: 10px;
    border: 1.5px solid transparent;
    font: inherit;
    font-size: 0.92rem;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
    transition: background 0.15s, border-color 0.15s, box-shadow 0.15s, filter 0.15s;
}

.ep-actions .pw-btn-kembali {
    margin-right: auto;
    padding-left: 0;
    background: none;
    color: var(--ep-muted);
}

.ep-actions .pw-btn-kembali:hover {
    color: var(--ep-navy);
    text-decoration: underline;
}

.ep-actions .ep-btn-batal {
    background: #fff;
    border-color: var(--ep-line);
    color: var(--ep-navy);
}

.ep-actions .ep-btn-batal:hover {
    background: var(--ep-soft);
    border-color: #a8cbd3;
}

.ep-actions .ep-btn-simpan {
    background: var(--ep-gradient-btn);
    color: #fff;
    box-shadow: 0 6px 16px rgba(18, 120, 143, 0.32);
}

.ep-actions .ep-btn-simpan:hover {
    filter: brightness(1.08);
}

.ep-actions .ep-btn-simpan:active {
    transform: translateY(1px);
}

.ep-actions .pw-btn:focus-visible,
.ep-actions .ep-btn:focus-visible {
    outline: 3px solid rgba(18, 120, 143, 0.4);
    outline-offset: 2px;
}

/* ---------- Mobile ---------- */

@media (max-width: 640px) {
    .ep-grid {
        grid-template-columns: 1fr;
    }

    .ep-photo-heading {
        flex-direction: column;
        align-items: flex-start;
    }

    .ep-photo-body {
        flex-direction: column;
        text-align: center;
        gap: 18px;
    }

    .ep-actions {
        flex-direction: column-reverse;
        align-items: stretch;
    }

    .ep-actions .pw-btn-kembali {
        margin-right: 0;
        padding-left: 24px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .petugas-setoran-section * {
        transition: none !important;
    }
}

    </style>

</head>

<body>

<div class="sidebar-overlay" id="sidebarOverlay"></div>

<!-- SIDEBAR -->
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


            <form method="POST" action="" enctype="multipart/form-data">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_token']); ?>"
                >


                <!-- FOTO PROFIL -->
                <div class="ep-photo-card">

                    <div class="ep-photo-heading">

                        <div>
                            <h3>Foto Profil</h3>
                            <p>Gunakan foto terbaik agar akun petugas lebih mudah dikenali.</p>
                        </div>

                        <span class="ep-photo-tag">PROFIL PETUGAS</span>

                    </div>


                    <div class="ep-photo-body">

                        <div class="ep-photo-preview" id="photoPreview">

                            <?php if (!empty($url_foto_profil)): ?>

                                <img
                                    src="<?= e($url_foto_profil); ?>"
                                    alt="Foto Profil Petugas"
                                >

                            <?php else: ?>

                                <?= e(strtoupper(mb_substr($user['nama_lengkap'] ?? 'P', 0, 1, 'UTF-8'))); ?>

                            <?php endif; ?>


                        </div>


                        <div class="ep-photo-info">

                            <h4><?= e($user['nama_lengkap'] ?? 'Petugas'); ?></h4>
                            <label for="foto_profil" class="ep-upload-button">
                                Pilih Foto
                            </label>

                            <input
                                type="file"
                                id="foto_profil"
                                name="foto_profil"
                                accept="image/jpeg,image/png,image/webp"
                                class="ep-file-input"
                            >

                            <p class="ep-photo-help">
                                JPG, PNG, atau WEBP · Maksimal 2 MB
                            </p>

                        </div>

                    </div>

                </div>


                <!-- DATA PRIBADI -->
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
                    <a href="profil.php" class="ep-btn ep-btn-batal">
                        Batal
                    </a>

                    <button type="submit" class="ep-btn ep-btn-simpan">
                        Simpan Perubahan
                    </button>

                </div>

            </form>

        </section>

    </div>

</main>


<!-- JAVASCRIPT -->
<script>
document.addEventListener('DOMContentLoaded', function () {

    /* PREVIEW FOTO */

    const inputFoto = document.getElementById('foto_profil');
    const preview = document.getElementById('photoPreview');

    if (inputFoto && preview) {

        inputFoto.addEventListener('change', function () {

            const file = this.files[0];

            if (!file) {
                return;
            }

            const formatDiizinkan = [
                'image/jpeg',
                'image/png',
                'image/webp'
            ];

            if (!formatDiizinkan.includes(file.type)) {
                alert('Pilih foto dengan format JPG, PNG, atau WEBP.');
                this.value = '';
                return;
            }

            if (file.size > 2 * 1024 * 1024) {
                alert('Ukuran foto maksimal 2 MB.');
                this.value = '';
                return;
            }

            const reader = new FileReader();

            reader.onload = function (event) {

                preview.innerHTML = '';

                const img = document.createElement('img');
                img.src = event.target.result;
                img.alt = 'Preview Foto Profil';

                preview.appendChild(img);
            };

            reader.readAsDataURL(file);

        });
    }


    /* SIDEBAR */

    const menuButton = document.getElementById('mobileMenuButton');
    const sidebar = document.getElementById('adminSidebar');
    const overlay = document.getElementById('sidebarOverlay');

    if (!menuButton || !sidebar || !overlay) {
        return;
    }

    function openSidebar() {
        sidebar.classList.add('open');
        overlay.classList.add('show');
        menuButton.setAttribute('aria-expanded', 'true');
    }

    function closeSidebar() {
        sidebar.classList.remove('open');
        overlay.classList.remove('show');
        menuButton.setAttribute('aria-expanded', 'false');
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