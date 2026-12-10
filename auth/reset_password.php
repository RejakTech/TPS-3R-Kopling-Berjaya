<?php
require_once '../config/koneksi.php';

$pesan = "";
$tokenValid = false;

if (isset($_GET['token'])) {
    $token = $_GET['token'];
    $now = date("Y-m-d H:i:s");

    // Cek validitas token dan masa berlaku
    $stmt = mysqli_prepare($conn, "SELECT 1 FROM users WHERE reset_token = ? AND reset_expires > ?");
    mysqli_stmt_bind_param($stmt, "ss", $token, $now);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_store_result($stmt);
    
    if (mysqli_stmt_num_rows($stmt) > 0) {
        $tokenValid = true;
    } else {
        $pesan = "<div style='color: #ff6b6b;'>Tautan tidak valid atau sudah kedaluwarsa.</div>";
    }
    mysqli_stmt_close($stmt);
}

if (isset($_POST['reset']) && $tokenValid) {
    $passwordBaru = $_POST['password'];
    $konfirmasi   = $_POST['konfirmasi_password'];

    if ($passwordBaru === $konfirmasi) {
        // Enkripsi password (sesuaikan dengan metode hashing yang dipakai di login.php, misal password_hash atau md5)
        $hashedPassword = password_hash($passwordBaru, PASSWORD_DEFAULT);

        $stmt = mysqli_prepare($conn, "UPDATE users SET password = ?, reset_token = NULL, reset_expires = NULL WHERE reset_token = ?");
        mysqli_stmt_bind_param($stmt, "ss", $hashedPassword, $token);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        
        $pesan = "<div style='color: #00d2d3;'>Kata sandi berhasil diperbarui! Silakan <a href='login.php'>Login</a>.</div>";
        $tokenValid = false; // Sembunyikan form setelah berhasil
    } else {
        $pesan = "<div style='color: #ff6b6b; margin-bottom: 10px;'>Konfirmasi kata sandi tidak cocok!</div>";
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Buat Kata Sandi Baru</title>
    <style>
        body { background: #0a192f; color: white; font-family: sans-serif; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; }
        .card { background: #112240; padding: 30px; border-radius: 15px; width: 350px; box-shadow: 0 0 20px rgba(0, 210, 211, 0.3); text-align: center; }
        input { width: 100%; padding: 10px; margin: 10px 0; border-radius: 5px; border: 1px solid #233554; background: #0a192f; color: white; box-sizing: border-box; }
        button { width: 100%; padding: 10px; margin-top: 10px; background: linear-gradient(90deg, #00a896, #02c39a); border: none; border-radius: 5px; color: white; font-weight: bold; cursor: pointer; }
        a { color: #00d2d3; text-decoration: none; }
    </style>
</head>
<body>
    <div class="card">
        <h2>Kata Sandi Baru</h2>
        <?= $pesan; ?>
        <?php if ($tokenValid): ?>
        <form method="POST">
            <label for="password">Kata sandi baru</label>
            <input type="password" id="password" name="password" placeholder="Kata sandi baru" required>
            <label for="konfirmasi_password">Ulangi kata sandi baru</label>
            <input type="password" id="konfirmasi_password" name="konfirmasi_password" placeholder="Ulangi kata sandi baru" required>
            <button type="submit" name="reset">Simpan Kata Sandi</button>
        </form>
        <?php endif; ?>
    </div>
</body>
</html>