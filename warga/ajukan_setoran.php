
<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'warga') {
    header("Location: ../auth/login.php");
    exit;
}

include '../config/koneksi.php';
require_once '../config/notifikasi.php';
require_once '../config/log_aktivitas.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$error = "";

// Token keamanan
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Nilai awal formulir
$kategori_id = "";
$berat_kg = "";
$tanggal_input = date('d/m/Y');
$tanggal_setor = "";
$catatan = "";

// Proses pengajuan setoran
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $kategori_id = (int) ($_POST['kategori_id'] ?? 0);
    $berat_kg = trim($_POST['berat_kg'] ?? '');
    $tanggal_input = trim($_POST['tanggal_setor'] ?? '');
    $catatan = trim($_POST['catatan'] ?? '');

    // Validasi token keamanan
   if (
    !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
    !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {

        $error = "Permintaan tidak valid. Silakan muat ulang halaman.";

    } elseif ($kategori_id <= 0) {

        $error = "Silakan pilih kategori sampah.";

    } elseif (
        !is_numeric($berat_kg) ||
        !is_finite((float) $berat_kg) ||
        (float) $berat_kg <= 0 ||
        (float) $berat_kg > 99999999.99
    ) {

        $error = "Berat sampah harus berupa angka lebih dari 0.";

    } else {

        // Konversi tanggal DD/MM/YYYY ke YYYY-MM-DD
        $tanggal_obj = DateTime::createFromFormat(
            '!d/m/Y',
            $tanggal_input
        );

        // Pastikan tanggal benar dan tidak mengalami perubahan otomatis
        if (
            !$tanggal_obj ||
            $tanggal_obj->format('d/m/Y') !== $tanggal_input
        ) {

            $error = "Format tanggal tidak valid. Gunakan DD/MM/YYYY.";

        } else {

            $tanggal_setor = $tanggal_obj->format('Y-m-d');

            // Tanggal tidak boleh melebihi hari ini
            if ($tanggal_setor > date('Y-m-d')) {

                $error = "Tanggal setoran tidak boleh melebihi hari ini.";

            } elseif (strlen($catatan) > 5000) {

                $error = "Catatan maksimal 5000 karakter.";

            } else {

                try {

                    // Ambil kategori aktif dan harga dari database
                    $cek_kategori = mysqli_prepare(
                        $conn,
                        "SELECT nama_kategori, harga_per_kg
                         FROM kategori_sampah
                         WHERE id = ? AND status = 'aktif'
                         LIMIT 1"
                    );

                    mysqli_stmt_bind_param(
                        $cek_kategori,
                        "i",
                        $kategori_id
                    );

                    mysqli_stmt_execute($cek_kategori);

                    $result_kategori = mysqli_stmt_get_result(
                        $cek_kategori
                    );

                    $kategori = mysqli_fetch_assoc(
                        $result_kategori
                    );

                    mysqli_stmt_close($cek_kategori);

                    if (!$kategori) {

                        $error = "Kategori tidak ditemukan atau sedang nonaktif.";

                    } else {

                        // Ambil berat dan harga dari database
                        $berat = (float) $berat_kg;
                        $harga = (float) $kategori['harga_per_kg'];

                        // Hitung total harga di server
                        $total_harga = round(
                            $berat * $harga,
                            2
                        );

                        if (
                            !is_finite($total_harga) ||
                            $total_harga > 9999999999.99
                        ) {

                            $error = "Total harga melebihi batas yang diperbolehkan.";

                        } else {

                            $user_id = (int) $_SESSION['user_id'];
                            $status = "menunggu";

                            $catatan_db = $catatan !== ""
                                ? $catatan
                                : null;

                            // Simpan pengajuan ke database
                            $insert = mysqli_prepare(
                                $conn,
                                "INSERT INTO setoran_sampah
                                (
                                    user_id,
                                    kategori_id,
                                    tanggal_setor,
                                    berat_kg,
                                    harga_per_kg,
                                    total_harga,
                                    status,
                                    catatan
                                )
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
                            );

                            mysqli_stmt_bind_param(
                                $insert,
                                "iisdddss",
                                $user_id,
                                $kategori_id,
                                $tanggal_setor,
                                $berat,
                                $harga,
                                $total_harga,
                                $status,
                                $catatan_db
                            );

                            
mysqli_stmt_execute($insert);

// Ambil ID setoran yang baru dibuat
$setoran_id = mysqli_insert_id($conn);

mysqli_stmt_close($insert);

// ===================================
// CATAT AKTIVITAS WARGA
// ===================================

catatAktivitas(
    $conn,
    'Pengajuan Setoran',
    'Mengajukan setoran #' . $setoran_id .
    ' dengan kategori ' . $kategori['nama_kategori'] .
    ' sebanyak ' . number_format($berat, 2, ',', '.') . ' Kg.'
);


// ===================================
// KIRIM NOTIFIKASI KE ADMIN & PETUGAS
// ===================================

try {

    // Ambil seluruh akun admin dan petugas
    $query_penerima = mysqli_query(
        $conn,
        "SELECT id
         FROM users
         WHERE role IN ('admin', 'petugas')"
    );

    $nama_warga = $_SESSION['nama'] ?? 'Warga';

    $judul_notifikasi = 'Setoran Sampah Baru';

    $pesan_notifikasi =
        $nama_warga .
        ' mengajukan setoran sampah baru dengan nomor #' .
        $setoran_id .
        '. Kategori: ' . $kategori['nama_kategori'] .
        ', berat: ' . number_format($berat, 2, ',', '.') .
        ' Kg. Silakan periksa dan lakukan verifikasi.';

    while ($penerima = mysqli_fetch_assoc($query_penerima)) {

       $berhasil_notifikasi = kirimNotifikasi(
        $conn,
        (int) $penerima['id'],
        $judul_notifikasi,
        $pesan_notifikasi,
        'informasi',
        'detail_setoran.php?id=' . $setoran_id
    );

        if (!$berhasil_notifikasi) {
            error_log(
                "Notifikasi setoran #$setoran_id gagal dikirim ke user ID " .
                $penerima['id']
            );
        }
    }

} catch (Throwable $e) {

    // Kegagalan notifikasi tidak membatalkan pengajuan setoran
    error_log(
        "Pengiriman notifikasi setoran #$setoran_id gagal: " .
        $e->getMessage()
    );
}


// Perbarui token keamanan

                            $_SESSION['csrf_token'] = bin2hex(
                                random_bytes(32)
                            );

                            // Kembali ke halaman dengan notifikasi berhasil
                            header(
                                "Location: ajukan_setoran.php?status=berhasil"
                            );

                            exit;
                        }
                    }

                } catch (mysqli_sql_exception $e) {

                    error_log(
                        "Pengajuan setoran gagal: " . $e->getMessage()
                    );

                    $error = "Pengajuan setoran gagal disimpan. Silakan coba kembali.";
                }
            }
        }
    }
}

// Ambil kategori sampah yang aktif beserta fotonya
$kategori_query = mysqli_query(
    $conn,
    "SELECT id, nama_kategori, harga_per_kg, foto
     FROM kategori_sampah
     WHERE status = 'aktif'
     ORDER BY nama_kategori ASC"
);
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <link rel="icon" type="image/png" href="../assets/images/logo-kopling-berjaya.png">

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Ajukan Setoran - Bank Sampah Digital</title>

    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/warga.css">
</head>
<body>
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

        <a href="ajukan_setoran.php" class="sidebar-link active">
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

<div class="sidebar-overlay" id="sidebarOverlay"></div>

<main class="warga-main">

<!-- HEADER HALAMAN -->


<div class="page-header-row">

    <div class="warga-heading">

        <div class="warga-title-line">
            <h1>Ajukan Setoran Sampah</h1>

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

        <p>
            Masukkan informasi sampah yang ingin kamu setorkan.
        </p>

    </div>

</div>
    <!-- NOTIFIKASI BERHASIL -->

    <?php if (isset($_GET['status']) && $_GET['status'] == 'berhasil') : ?>

        <div class="form-alert-success">
            ✓ Pengajuan setoran berhasil dikirim.
            Silakan tunggu verifikasi admin.
        </div>

    <?php endif; ?>


    <!-- NOTIFIKASI ERROR -->

    <?php if ($error != "") : ?>

        <div class="form-alert-error">
            <?php echo htmlspecialchars($error); ?>
        </div>

    <?php endif; ?>


    <!-- FORMULIR SETORAN -->

    <div class="petugas-form-container">

        <div class="petugas-form-heading">
            <h2>Formulir Setoran</h2>
            <p>Lengkapi informasi berikut dengan benar.</p>
        </div>

        <?php if (mysqli_num_rows($kategori_query) > 0) : ?>

            <form method="POST" action="">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>"
                >

                <div class="petugas-form-grid">

                    <!-- KATEGORI SAMPAH -->
<div class="petugas-form-group full-width">

    <label>
        Pilih Kategori Sampah <span>*</span>
    </label>

    <!-- Menyimpan ID kategori yang dipilih -->
    <input
        type="hidden"
        name="kategori_id"
        id="kategori_id"
        value="<?php echo htmlspecialchars((string)$kategori_id); ?>"
    >

    <div class="kategori-container">

        <?php
        $kategori_query = mysqli_query(
            $conn,
            "SELECT id, nama_kategori, harga_per_kg, foto
             FROM kategori_sampah
             WHERE status = 'aktif'
             ORDER BY nama_kategori ASC"
        );
        ?>

        <?php while ($kategori = mysqli_fetch_assoc($kategori_query)) : ?>

            <div
                class="kategori-card"
                data-id="<?php echo (int)$kategori['id']; ?>"
                data-harga="<?php echo (float)$kategori['harga_per_kg']; ?>"
            >

                <?php
                $nama_foto = basename((string)($kategori['foto'] ?? ''));
                $path_foto = dirname(__DIR__) . '/uploads/kategori/' . $nama_foto;
                $url_foto = '../uploads/kategori/' . rawurlencode($nama_foto);
                ?>

                <?php if ($nama_foto !== '' && file_exists($path_foto)) : ?>

                    <img
                        src="<?php echo htmlspecialchars($url_foto); ?>"
                        alt="<?php echo htmlspecialchars($kategori['nama_kategori']); ?>"
                    >

                <?php else : ?>

                    <div class="kategori-tanpa-foto">
                        Tidak ada foto
                    </div>

                <?php endif; ?>

                <strong>
                    <?php echo htmlspecialchars($kategori['nama_kategori']); ?>
                </strong>

                <span>
                    Rp<?php echo number_format((float)$kategori['harga_per_kg'], 0, ',', '.'); ?>/Kg
                </span>

            </div>

        <?php endwhile; ?>

    </div>
</div>


                    <!-- BERAT -->

                    <div class="petugas-form-group">

                        <label>
                            Berat Sampah (Kg) <span>*</span>
                        </label>

                        <input
                            type="number"
                            name="berat_kg"
                            id="berat_kg"
                            placeholder="Contoh: 5"
                            min="0.01"
                            max="99999999.99"
                            step="0.01"
                            value="<?php echo htmlspecialchars($berat_kg); ?>"
                            required
                        >

                    </div>


                    <!-- TANGGAL -->

                    <div class="petugas-form-group">

                        <label>
                            Tanggal Setoran <span>*</span>
                        </label>

                        <input
                            type="text"
                            name="tanggal_setor"
                            id="tanggal_setor"
                            placeholder="DD/MM/YYYY"
                            value="<?php echo htmlspecialchars($tanggal_input); ?>"
                            pattern="\d{2}/\d{2}/\d{4}"
                            title="Gunakan format tanggal DD/MM/YYYY"
                            maxlength="10"
                            inputmode="numeric"
                            required
                        >

                        <small>
                            Format tanggal: Hari/Bulan/Tahun
                        </small>

                    </div>


                    <!-- CATATAN -->

                    <div class="petugas-form-group full-width">

                        <label>Catatan Tambahan</label>

                        <textarea
                            name="catatan"
                            rows="4"
                            maxlength="5000"
                            placeholder="Contoh: Sampah sudah dipilah dan dibersihkan."
                        ><?php echo htmlspecialchars($catatan); ?></textarea>

                    </div>

                </div>


                <!-- ESTIMASI HARGA -->

                <div class="estimasi-setoran">

                    <span>Harga per Kg</span>

                    <strong id="harga_tampil">Rp0</strong>

                    <span>Estimasi Total Setoran</span>

                    <strong id="total_tampil">Rp0</strong>

                </div>


                <!-- TOMBOL FORM -->

                <div class="petugas-form-actions">
                        <a href="dashboard.php" class="btn-kembali">
        Kembali ke Dashboard
    </a>

                    <a href="dashboard.php" class="btn-batal-petugas">
                        Batal
                    </a>

                    <button type="submit" class="btn-simpan-petugas">
                        ✓ Kirim Pengajuan
                    </button>

                </div>

            </form>

        <?php else : ?>

            <div class="form-alert-error" style="margin:20px;">
                Belum tersedia kategori sampah aktif.
                Silakan hubungi admin.
            </div>

        <?php endif; ?>

    </div>


<!-- JAVASCRIPT ESTIMASI HARGA DAN MENU WARGA -->
<script>
document.addEventListener('DOMContentLoaded', function () {

    /* ===== PILIH KATEGORI + ESTIMASI HARGA ===== */
    const kategoriInput = document.getElementById('kategori_id');
    const beratInput    = document.getElementById('berat_kg');
    const hargaTampil   = document.getElementById('harga_tampil');
    const totalTampil   = document.getElementById('total_tampil');
    const cards         = document.querySelectorAll('.kategori-card');

    function rupiah(angka) {
        return 'Rp' + Math.round(angka).toLocaleString('id-ID');
    }

    function hitungEstimasi() {
        if (!hargaTampil || !totalTampil) return;

        const terpilih = document.querySelector('.kategori-card.selected');
        const harga = terpilih ? parseFloat(terpilih.dataset.harga) : 0;
        const berat = beratInput ? (parseFloat(beratInput.value) || 0) : 0;

        hargaTampil.textContent = rupiah(harga);
        totalTampil.textContent = rupiah(harga * berat);
    }

    cards.forEach(function (card) {
        card.addEventListener('click', function () {
            kategoriInput.value = this.dataset.id;
            cards.forEach(function (c) { c.classList.remove('selected'); });
            this.classList.add('selected');
            hitungEstimasi();
        });

        // pertahankan pilihan setelah error validasi
        if (kategoriInput && card.dataset.id === kategoriInput.value) {
            card.classList.add('selected');
        }
    });

    if (beratInput) beratInput.addEventListener('input', hitungEstimasi);
    hitungEstimasi();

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

    window.addEventListener('resize', function () {
        if (window.innerWidth > 700) setSidebar(false);
    });
});
</script>
</main>
</body>
</html>
