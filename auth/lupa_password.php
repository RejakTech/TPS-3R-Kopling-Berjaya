
<?php
require 'reset_config.php';

$pesan = '';
$jenis_pesan = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();

    $email = trim($_POST['email'] ?? '');

    // Memeriksa apakah email terdaftar dan akun aktif
    $id = ambil(
        "SELECT id FROM users WHERE email = ? AND status = 'aktif'",
        's',
        $email
    );

    if ($id !== null) {

        // Jeda 2 menit supaya email tidak dibanjiri
        $baru = ambil(
            'SELECT 1 FROM password_resets
             WHERE user_id = ?
             AND dibuat > NOW() - INTERVAL 2 MINUTE',
            'i',
            $id
        );

        if ($baru) {
            $pesan = 'Kamu baru saja meminta tautan reset password. Silakan periksa email atau coba kembali setelah 2 menit.';
            $jenis_pesan = 'peringatan';

        } else {
            $token = bin2hex(random_bytes(32));

            query(
                'REPLACE INTO password_resets
                 VALUES (?, ?, NOW() + INTERVAL 30 MINUTE, NOW())',
                'is',
                $id,
                hash('sha256', $token)
            );

            kirim_link(
                $email,
                BASE_URL . '/reset_password.php?token=' . $token
            );

            $pesan = 'Tautan reset password telah dikirim ke email kamu. Silakan periksa kotak masuk atau folder spam. Link berlaku selama 30 menit.';
            $jenis_pesan = 'sukses';
        }

    } else {
        $pesan = 'Email yang kamu masukkan belum terdaftar pada akun warga. Silakan periksa kembali alamat email kamu.';
        $jenis_pesan = 'error';
    }
}

tampil_atas(
    'Lupa Password',
    'Masukkan email akun kamu untuk menerima link reset.'
);

if ($pesan) {
    echo '<div class="pesan pesan-' . e($jenis_pesan) . '" role="status">'
       . e($pesan)
       . '</div>';
}
?>

<form method="post">
    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">

    <div class="form-group">
        <label for="email">Email</label>
        <input
            type="email"
            id="email"
            name="email"
            placeholder="Masukkan email"
            value="<?= e($_POST['email'] ?? '') ?>"
            required
        >
    </div>

    <button class="btn-login-submit" type="submit">
        Kirim Link Reset
    </button>
</form>

<?php tampil_bawah(); ?>
