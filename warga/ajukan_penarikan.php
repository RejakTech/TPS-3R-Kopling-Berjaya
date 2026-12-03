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

// Token keamanan CSRF
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$user_id = (int) $_SESSION['user_id'];

// Ambil saldo tabungan warga
$stmt = mysqli_prepare(
    $conn,
    "SELECT id, saldo
     FROM tabungan_warga
     WHERE user_id = ?
     LIMIT 1"
);

mysqli_stmt_bind_param($stmt, "i", $user_id);
mysqli_stmt_execute($stmt);

$result = mysqli_stmt_get_result($stmt);
$tabungan = mysqli_fetch_assoc($result);

mysqli_stmt_close($stmt);

$saldo = $tabungan ? (float) $tabungan['saldo'] : 0;

$jumlah = "";
$metode = "tunai";
$nomor_rekening = "";
$nama_pemilik = "";
$catatan = "";

// Proses pengajuan penarikan
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $jumlah = trim($_POST['jumlah'] ?? '');
    $metode = $_POST['metode_penarikan'] ?? '';
    $nomor_rekening = trim($_POST['nomor_rekening'] ?? '');
    $nama_pemilik = trim($_POST['nama_pemilik_rekening'] ?? '');
    $catatan = trim($_POST['catatan'] ?? '');

    if (
        !isset($_POST['csrf_token'], $_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {

        $error = "Permintaan tidak valid. Silakan muat ulang halaman.";

    } elseif (
        !is_numeric($jumlah) ||
        !is_finite((float) $jumlah) ||
        (float) $jumlah <= 0 ||
        (float) $jumlah > 9999999999.99
    ) {

        $error = "Nominal penarikan tidak valid.";

    } elseif (!in_array($metode, ['tunai', 'transfer'], true)) {

        $error = "Silakan pilih metode penarikan yang valid.";

    } elseif ($metode === 'transfer' && $nomor_rekening === '') {

        $error = "Nomor rekening wajib diisi.";

    } elseif ($metode === 'transfer' && $nama_pemilik === '') {

        $error = "Nama pemilik rekening wajib diisi.";

    } elseif (strlen($nomor_rekening) > 50 || strlen($nama_pemilik) > 100) {

        $error = "Informasi rekening terlalu panjang.";

    } elseif (strlen($catatan) > 5000) {

        $error = "Catatan maksimal 5000 karakter.";

    } else {

        try {

            $nominal = (float) $jumlah;

            // Periksa saldo terbaru dari database
            $stmt = mysqli_prepare(
                $conn,
                "SELECT id, saldo
                 FROM tabungan_warga
                 WHERE user_id = ?
                 LIMIT 1"
            );

            mysqli_stmt_bind_param($stmt, "i", $user_id);
            mysqli_stmt_execute($stmt);

            $result = mysqli_stmt_get_result($stmt);
            $rekening = mysqli_fetch_assoc($result);

            mysqli_stmt_close($stmt);

            if (!$rekening) {

                $error = "Rekening tabungan belum tersedia.";

            } elseif ($nominal > (float) $rekening['saldo']) {

                $error = "Saldo tabungan tidak mencukupi untuk penarikan.";

            } else {

                $nomor_db = $metode === 'transfer' ? $nomor_rekening : null;
                $nama_db  = $metode === 'transfer' ? $nama_pemilik : null;
                $catatan_db = $catatan !== "" ? $catatan : null;
                $status = "menunggu";

                // Simpan pengajuan penarikan
                $insert = mysqli_prepare(
                    $conn,
                    "INSERT INTO penarikan_tabungan
                    (
                        user_id,
                        jumlah,
                        metode_penarikan,
                        nomor_rekening,
                        nama_pemilik_rekening,
                        status,
                        catatan
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?)"
                );

                mysqli_stmt_bind_param(
                    $insert,
                    "idsssss",
                    $user_id,
                    $nominal,
                    $metode,
                    $nomor_db,
                    $nama_db,
                    $status,
                    $catatan_db
                );

                mysqli_stmt_execute($insert);

                $penarikan_id = mysqli_insert_id($conn);

                mysqli_stmt_close($insert);

                // Catat aktivitas warga
                catatAktivitas(
                    $conn,
                    'Pengajuan Penarikan',
                    'Mengajukan penarikan tabungan sebesar Rp ' .
                    number_format($nominal, 0, ',', '.') .
                    ' melalui metode ' .
                    ($metode === 'transfer' ? 'Transfer Bank' : 'Tunai') .
                    ' dengan nomor pengajuan #' . $penarikan_id . '.'
                );

                // Kirim notifikasi kepada admin
                try {

                    $query_admin = mysqli_query(
                        $conn,
                        "SELECT id FROM users WHERE role = 'admin'"
                    );

                    $judul_notifikasi = "Pengajuan Penarikan Baru";

                    $pesan_notifikasi =
                        ($_SESSION['nama'] ?? 'Warga') .
                        " mengajukan penarikan tabungan sebesar Rp " .
                        number_format($nominal, 0, ',', '.') .
                        ". Silakan periksa dan proses pengajuan tersebut.";

                    while ($admin = mysqli_fetch_assoc($query_admin)) {

                        $berhasil_notifikasi = kirimNotifikasi(
                            $conn,
                            (int) $admin['id'],
                            $judul_notifikasi,
                            $pesan_notifikasi,
                            "informasi",
                            "penarikan.php?id=" . $penarikan_id
                        );

                        if (!$berhasil_notifikasi) {
                            error_log(
                                "Notifikasi penarikan #$penarikan_id gagal dikirim ke admin ID " .
                                $admin['id']
                            );
                        }
                    }

                } catch (Throwable $e) {

                    error_log(
                        "Pengiriman notifikasi penarikan #$penarikan_id gagal: " .
                        $e->getMessage()
                    );
                }

                // Buat token baru
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                header("Location: riwayat_penarikan.php?status=berhasil");
                exit;
            }

        } catch (mysqli_sql_exception $e) {

            error_log("Pengajuan penarikan gagal: " . $e->getMessage());

            $error = "Pengajuan penarikan gagal disimpan. Silakan coba kembali.";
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

    <title>Ajukan Penarikan - Bank Sampah Digital</title>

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

            <a href="ajukan_penarikan.php" class="sidebar-link active">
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

    <!-- OVERLAY SIDEBAR -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- KONTEN UTAMA -->
    <main class="main-area">

        <!-- HEADER -->
        <div class="page-header-row">

            <div class="warga-heading">

                <div class="warga-title-line">
                    <h1>Penarikan Tabungan</h1>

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

                <p>Ajukan penarikan saldo tabungan Bank Sampah Digital.</p>

            </div>

            <a href="dashboard.php" class="btn-kembali">
                <span>←</span>
                Kembali ke Dashboard
            </a>

        </div>

        <!-- PESAN ERROR -->
        <?php if ($error !== "") : ?>

            <div class="form-alert-error">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <?php echo htmlspecialchars($error); ?>
            </div>

        <?php endif; ?>

        <!-- INFORMASI SALDO -->
        <div class="tabungan-saldo-card">

            <span class="saldo-label">
                <i class="fa-solid fa-wallet"></i> Saldo Tersedia
            </span>

            <h2>
                Rp <?php echo number_format($saldo, 0, ',', '.'); ?>
            </h2>

            <p>Saldo rekening tabungan kamu saat ini.</p>

        </div>

        <!-- FORM PENARIKAN -->
        <div class="petugas-form-container">

            <div class="petugas-form-heading">

                <h2>Formulir Penarikan</h2>

                <p>Lengkapi informasi penarikan tabungan dengan benar.</p>

            </div>

            <?php if ($tabungan && $saldo > 0) : ?>

                <form method="POST" action="">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>"
                    >

                    <div class="petugas-form-grid">

                        <!-- NOMINAL -->
                        <div class="petugas-form-group full-width">

                            <label>
                                Nominal Penarikan <span>*</span>
                            </label>

                            <input
                                type="number"
                                name="jumlah"
                                min="0.01"
                                max="<?php echo htmlspecialchars((string) $saldo); ?>"
                                step="0.01"
                                placeholder="Masukkan nominal penarikan"
                                value="<?php echo htmlspecialchars($jumlah); ?>"
                                required
                            >

                        </div>

                        <!-- METODE -->
                        <div class="petugas-form-group full-width">

                            <label>
                                Metode Penarikan <span>*</span>
                            </label>

                            <select name="metode_penarikan" id="metode_penarikan" required>

                                <option value="tunai"
                                    <?php echo $metode === 'tunai' ? 'selected' : ''; ?>>
                                    Tunai
                                </option>

                                <option value="transfer"
                                    <?php echo $metode === 'transfer' ? 'selected' : ''; ?>>
                                    Transfer Bank
                                </option>

                            </select>

                        </div>

                        <!-- INFORMASI REKENING -->
                        <div id="informasi_rekening" class="full-width">

                            <div class="rekening-form-group">

                                <label>
                                    Nomor Rekening <span>*</span>
                                </label>

                                <input
                                    type="text"
                                    name="nomor_rekening"
                                    id="nomor_rekening"
                                    maxlength="50"
                                    placeholder="Masukkan nomor rekening"
                                    value="<?php echo htmlspecialchars($nomor_rekening); ?>"
                                >

                            </div>

                            <div class="rekening-form-group">

                                <label>
                                    Nama Pemilik Rekening <span>*</span>
                                </label>

                                <input
                                    type="text"
                                    name="nama_pemilik_rekening"
                                    id="nama_pemilik_rekening"
                                    maxlength="100"
                                    placeholder="Masukkan nama pemilik rekening"
                                    value="<?php echo htmlspecialchars($nama_pemilik); ?>"
                                >

                            </div>

                        </div>

                        <!-- CATATAN -->
                        <div class="petugas-form-group full-width">

                            <label>Catatan Tambahan</label>

                            <textarea
                                name="catatan"
                                rows="4"
                                maxlength="5000"
                                placeholder="Tambahkan keterangan jika diperlukan (opsional)"
                            ><?php echo htmlspecialchars($catatan); ?></textarea>

                        </div>

                    </div>

                    <!-- INFORMASI -->
                    <div class="penarikan-info">

                        <div class="info-icon">
                            <i class="fa-solid fa-info"></i>
                        </div>

                        <div>
                            <strong>Informasi Penarikan</strong>

                            <p>
                                Pengajuan penarikan akan diperiksa oleh admin.
                                Saldo tabungan baru akan berkurang setelah
                                penarikan disetujui oleh admin.
                            </p>
                        </div>

                    </div>

                    <!-- TOMBOL -->
                    <div class="petugas-form-actions">

                        <a href="dashboard.php" class="btn-batal-petugas">
                            Batal
                        </a>

                        <button type="submit" class="btn-simpan-petugas">
                            Ajukan Penarikan
                        </button>

                    </div>

                </form>

            <?php else : ?>

                <div class="form-alert-error" style="margin:20px;">
                    Saldo tabungan kamu masih kosong atau rekening belum tersedia.
                </div>

            <?php endif; ?>

        </div>

        <footer class="page-footer">
            © <?php echo date('Y'); ?> Bank Sampah Digital. Bersama Jaga Lingkungan.
        </footer>

    </main>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    /* ===== HAMBURGER SIDEBAR ===== */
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

        window.addEventListener('resize', function () {
            if (window.innerWidth > 700) setSidebar(false);
        });
    }

    /* ===== METODE PENARIKAN ===== */
    const metodeSelect      = document.getElementById('metode_penarikan');
    const informasiRekening = document.getElementById('informasi_rekening');
    const nomorRekening     = document.getElementById('nomor_rekening');
    const namaPemilik       = document.getElementById('nama_pemilik_rekening');

    if (metodeSelect && informasiRekening) {

        function tampilkanRekening() {
            const gunakanTransfer = metodeSelect.value === 'transfer';

            informasiRekening.style.display = gunakanTransfer ? 'grid' : 'none';

            nomorRekening.required = gunakanTransfer;
            namaPemilik.required   = gunakanTransfer;
        }

        metodeSelect.addEventListener('change', tampilkanRekening);
        tampilkanRekening();
    }
});
</script>

</body>
</html>