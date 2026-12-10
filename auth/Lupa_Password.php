<?php
// Sesuaikan path koneksi database Anda
require_once '../config/koneksi.php';

// Panggil library PHPMailer sesuai struktur folder vendor Anda
require_once '../vendor/PHPMailer-master/PHPMailer-master/src/Exception.php';
require_once '../vendor/PHPMailer-master/PHPMailer-master/src/PHPMailer.php';
require_once '../vendor/PHPMailer-master/PHPMailer-master/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$pesan = "";

if (isset($_POST['submit'])) {
    $email = $_POST['email'];

    // Cek apakah email terdaftar (sesuaikan nama tabel 'users' jika berbeda)
    $query = mysqli_prepare($conn, "SELECT 1 FROM users WHERE email = ? LIMIT 1");
    mysqli_stmt_bind_param($query, "s", $email);
    mysqli_stmt_execute($query);
    mysqli_stmt_store_result($query);
    $emailTerdaftar = mysqli_stmt_num_rows($query) > 0;
    mysqli_stmt_close($query);
    
    if ($emailTerdaftar) {
        $token = bin2hex(random_bytes(32));
        // Token berlaku selama 1 jam
        $expires = date("Y-m-d H:i:s", strtotime('+1 hour'));

        $updateQuery = mysqli_prepare($conn, "UPDATE users SET reset_token = ?, reset_expires = ? WHERE email = ?");
        mysqli_stmt_bind_param($updateQuery, "sss", $token, $expires, $email);
        mysqli_stmt_execute($updateQuery);
        mysqli_stmt_close($updateQuery);

        // Konfigurasi PHPMailer
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = 'smtp.gmail.com';
            $mail->SMTPAuth   = true;
            $mail->Username   = 'email_anda@gmail.com'; // Ganti dengan Gmail Anda
            $mail->Password   = 'xxxx xxxx xxxx xxxx';  // Ganti dengan App Password Gmail (16 digit)
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = 587;

            $mail->setFrom('email_anda@gmail.com', 'Bank Sampah Digital - TPS 3R');
            $mail->addAddress($email);

            $resetLink = "http://localhost/TPS-3R-Kopling-Berjaya/auth/reset_password.php?token=" . $token;

            $mail->isHTML(true);
            $mail->Subject = 'Reset Kata Sandi - Bank Sampah Digital';
            $mail->Body    = "
                <h3>Permintaan Reset Kata Sandi</h3>
                <p>Kami menerima permintaan untuk mereset kata sandi akun Anda. Silakan klik tautan di bawah ini untuk membuat kata sandi baru:</p>
                <p><a href='$resetLink' style='padding: 10px 15px; background: #00a896; color: white; text-decoration: none; border-radius: 5px;'>Reset Kata Sandi</a></p>
                <p>Tautan ini hanya berlaku selama 1 jam. Abaikan email ini jika Anda tidak merasa meminta reset kata sandi.</p>
            ";

            $mail->send();
            $pesan = "<div style='color: #00d2d3; margin-bottom: 15px;'>Tautan reset kata sandi telah dikirim ke email Anda. Silakan cek kotak masuk atau folder spam.</div>";
        } catch (Exception $e) {
            $pesan = "<div style='color: #ff6b6b; margin-bottom: 15px;'>Gagal mengirim email. Error: {$mail->ErrorInfo}</div>";
        }
    } else {
        $pesan = "<div style='color: #ff6b6b; margin-bottom: 15px;'>Email tidak ditemukan dalam sistem.</div>";
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Lupa Kata Sandi - Bank Sampah Digital</title>
    <!-- Gunakan CSS yang sama dengan login.php agar tampilan seragam -->
    <style>
        body { background: #0a192f; color: white; font-family: sans-serif; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; }
        .card { background: #112240; padding: 30px; border-radius: 15px; width: 350px; box-shadow: 0 0 20px rgba(0, 210, 211, 0.3); text-align: center; }
        input { width: 100%; padding: 10px; margin: 15px 0; border-radius: 5px; border: 1px solid #233554; background: #0a192f; color: white; box-sizing: border-box; }
        button { width: 100%; padding: 10px; background: linear-gradient(90deg, #00a896, #02c39a); border: none; border-radius: 5px; color: white; font-weight: bold; cursor: pointer; }
        a { color: #00d2d3; text-decoration: none; font-size: 0.9rem; display: inline-block; margin-top: 15px; }
    </style>
</head>
<body>
    <div class="card">
        <h2>Lupa Kata Sandi</h2>
        <p style="font-size: 0.9rem; color: #8892b0;">Masukkan email yang terdaftar untuk menerima tautan pemulihan.</p>
        <?= $pesan; ?>
        <form method="POST">
            <label for="email">Alamat email</label>
            <input type="email" id="email" name="email" placeholder="Masukkan alamat email" required>
            <button type="submit" name="submit">Kirim Tautan Reset</button>
        </form>
        <a href="login.php">Kembali ke Login</a>
    </div>
</body>
</html>