
<?php
require 'reset_config.php';

$token = (string)($_POST['token'] ?? $_GET['token'] ?? '');
$hash = hash('sha256', $token);

$id = ambil(
    'SELECT user_id FROM password_resets WHERE token_hash = ? AND kedaluwarsa > NOW()',
    's',
    $hash
);

$error = '';
$sukses = false;

if ($id !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    cek_csrf();

    $baru = (string)($_POST['password'] ?? '');

    if (strlen($baru) < 8) {
        $error = 'Password minimal 8 karakter.';
    } elseif ($baru !== ($_POST['konfirmasi'] ?? '')) {
        $error = 'Konfirmasi password tidak sama.';
    } else {
        mysqli_begin_transaction($conn);

        $d = query(
            'DELETE FROM password_resets WHERE token_hash = ?',
            's',
            $hash
        );

        if (mysqli_stmt_affected_rows($d) === 1) {
            // Token hanya bisa dipakai sekali
            query(
                'UPDATE users SET password = ? WHERE id = ?',
                'si',
                password_hash($baru, PASSWORD_DEFAULT),
                $id
            );

            $sukses = true;
        }

        mysqli_commit($conn);
    }
}

tampil_atas('Password Baru', 'Buat password baru untuk akun kamu.');

if ($sukses) {
    echo '
    <div class="reset-state">
        <div class="reset-icon reset-success-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M20 6 9 17l-5-5"/>
            </svg>
        </div>

        <h3 class="reset-state-title">Password Berhasil Diubah!</h3>

        <p class="pesan" role="status">
            Password akun kamu berhasil diperbarui.
            Silakan login kembali menggunakan password baru.
        </p>

        <a class="btn-reset-again" href="login.php">
            Kembali ke Login
        </a>
    </div>';

} elseif ($id === null) {
    echo '
    <div class="reset-state">
        <div class="reset-icon reset-error-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10"/>
                <path d="M12 8v4"/>
                <path d="M12 16h.01"/>
            </svg>
        </div>

        <h3 class="reset-state-title">Tautan Tidak Berlaku</h3>

        <p class="pesan" role="alert">
            Link reset password tidak valid atau sudah kedaluwarsa.
            Silakan minta tautan baru untuk melanjutkan.
        </p>

        <a class="btn-reset-again" href="lupa_password.php">
            Minta Link Baru
        </a>
    </div>';

} else {
    if ($error) {
        echo '<p class="pesan" role="alert">' . e($error) . '</p>';
    }
?>

<form method="post" action="reset_password.php">

    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
    <input type="hidden" name="token" value="<?= e($token) ?>">

    <div class="form-group">
        <label for="password">Password baru</label>

        <div class="password-wrapper">
            <input
                type="password"
                id="password"
                name="password"
                minlength="8"
                required
            >

            <button
                type="button"
                class="toggle-password"
                aria-label="Tampilkan password"
            >
                <svg width="20" height="20" viewBox="0 0 24 24"
                     fill="none" stroke="currentColor" stroke-width="1.8">
                    <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/>
                    <circle cx="12" cy="12" r="3"/>
                    <path class="coret" d="M3 3l18 18" style="display:none"/>
                </svg>
            </button>
        </div>
    </div>

    <div class="form-group">
        <label for="konfirmasi">Ulangi password baru</label>

        <div class="password-wrapper">
            <input
                type="password"
                id="konfirmasi"
                name="konfirmasi"
                minlength="8"
                required
            >

            <button
                type="button"
                class="toggle-password"
                aria-label="Tampilkan password"
            >
                <svg width="20" height="20" viewBox="0 0 24 24"
                     fill="none" stroke="currentColor" stroke-width="1.8">
                    <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/>
                    <circle cx="12" cy="12" r="3"/>
                    <path class="coret" d="M3 3l18 18" style="display:none"/>
                </svg>
            </button>
        </div>
    </div>

    <button class="btn-login-submit">
        Simpan Password
    </button>

</form>

<?php
}
?>

<style>
/* Tampilan status reset password */
.reset-state {
    width: 100%;
    box-sizing: border-box;
    text-align: center;
    padding: 4px 0 8px;
}

.reset-icon {
    width: 54px;
    height: 54px;
    border-radius: 50%;
    margin: 12px auto 16px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.reset-icon svg {
    width: 27px;
    height: 27px;
}

.reset-success-icon {
    color: #39e6c0;
    background: rgba(57, 230, 192, 0.10);
    border: 1px solid rgba(57, 230, 192, 0.4);
}

.reset-error-icon {
    color: #48d9e5;
    background: rgba(20, 184, 200, 0.10);
    border: 1px solid rgba(20, 184, 200, 0.4);
}

.reset-state-title {
    color: #eafcff;
    font-size: 19px;
    font-weight: 700;
    margin: 0 0 12px;
    text-align: center;
}

.reset-state .pesan {
    color: #dffbff;
    background: rgba(20, 184, 200, 0.08);
    border: 1px solid rgba(20, 184, 200, 0.45);
    border-radius: 10px;
    padding: 13px 16px;
    margin: 0 0 22px;
    font-size: 13px;
    line-height: 1.7;
    text-align: center;
    box-sizing: border-box;
    width: 100%;
}

.btn-reset-again {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100%;
    max-width: 290px;
    box-sizing: border-box;
    margin: 0 auto 10px;
    padding: 14px 22px;
    border: 1px solid rgba(20, 184, 200, 0.5);
    border-radius: 12px;
    background: linear-gradient(110deg, #087f96, #12b8c5);
    color: #ffffff;
    font-size: 14px;
    font-weight: 600;
    text-decoration: none;
    text-align: center;
    transition: all 0.25s ease;
}

.btn-reset-again:hover {
    background: linear-gradient(110deg, #0b98ad, #20cbd2);
    box-shadow: 0 5px 18px rgba(20, 184, 200, 0.25);
    transform: translateY(-2px);
}

@media (max-width: 480px) {
    .reset-state-title {
        font-size: 17px;
    }

    .reset-state .pesan {
        font-size: 12px;
        padding: 12px;
    }

    .btn-reset-again {
        max-width: 100%;
    }
}
</style>

<script>
document.querySelectorAll('.toggle-password').forEach(function (tombol) {
    tombol.addEventListener('click', function () {
        const input = tombol.previousElementSibling;
        const tampil = input.type === 'password';

        input.type = tampil ? 'text' : 'password';

        tombol.querySelector('.coret').style.display =
            tampil ? '' : 'none';

        tombol.setAttribute(
            'aria-label',
            tampil ? 'Sembunyikan password' : 'Tampilkan password'
        );
    });
});
</script>

<?php
tampil_bawah(!$sukses);
?>
