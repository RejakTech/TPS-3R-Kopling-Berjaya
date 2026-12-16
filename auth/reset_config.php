<?php
// ===== Sesuaikan bagian ini =====
$lokal = in_array($_SERVER['REMOTE_ADDR'], ['127.0.0.1', '::1']);
define('BASE_URL', $lokal
    ? 'http://localhost/TPS-3R-Kopling-Berjaya/auth'
    : 'https://tps3rkoplingberjaya.com/auth');
define('MODE_LOKAL', $lokal);
const LOGO = '../assets/images/logo-tps3r.png';
// ================================

session_start();
header('Referrer-Policy: no-referrer');

include '../config/koneksi.php'; // menyediakan $conn
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function query($sql, $tipe, ...$nilai) {
    global $conn;
    $st = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($st, $tipe, ...$nilai);
    mysqli_stmt_execute($st);
    return $st;
}
function ambil($sql, $tipe, ...$nilai) {
    $baris = mysqli_fetch_row(mysqli_stmt_get_result(query($sql, $tipe, ...$nilai)));
    return $baris ? $baris[0] : null;
}

if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));

function e($s) { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

function cek_csrf() {
    if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Sesi berakhir. Muat ulang halaman lalu coba lagi.');
    }
}

function catat_lokal($teks) {
    // Hanya di localhost, disimpan di folder temp
    if (MODE_LOKAL) file_put_contents(sys_get_temp_dir() . '/link_reset.txt', $teks . "\n\n", FILE_APPEND);
}


function kirim_link($email, $link) {
    // Versi teks biasa sebagai alternatif jika email tidak mendukung HTML
    $isi = "Halo!\n\n"
         . "Kami menerima permintaan untuk mengatur ulang password akun Bank Sampah Digital.\n\n"
         . "Silakan buka tautan berikut:\n$link\n\n"
         . "Tautan berlaku selama 30 menit dan hanya dapat digunakan sesuai ketentuan sistem.\n\n"
         . "Jika kamu tidak merasa meminta pengaturan ulang password, abaikan email ini.\n\n"
         . "Salam,\nTim TPS 3R Kopling Berjaya";

    if (!is_file(__DIR__ . '/email_config.php')) {
        catat_lokal("$email\n$isi");
        if (!MODE_LOKAL) {
            error_log('Reset password: email_config.php tidak ada');
        }
        return;
    }

    $cfg = require __DIR__ . '/email_config.php';

    require_once __DIR__ . '/../PHPMailer/src/Exception.php';
    require_once __DIR__ . '/../PHPMailer/src/PHPMailer.php';
    require_once __DIR__ . '/../PHPMailer/src/SMTP.php';

    $m = new PHPMailer\PHPMailer\PHPMailer(true);

    try {
        $m->isSMTP();
        $m->Host = 'smtp.gmail.com';
        $m->Port = 587;
        $m->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $m->SMTPAuth = true;
        $m->Username = $cfg['email'];
        $m->Password = str_replace(' ', '', $cfg['app_password']);
        $m->CharSet = 'UTF-8';

        $m->setFrom($cfg['email'], 'TPS 3R Kopling Berjaya');
        $m->addAddress($email);
        $m->isHTML(true);
        $m->Subject = 'Permintaan Reset Password - TPS 3R Kopling Berjaya';

        $linkAman = htmlspecialchars($link, ENT_QUOTES, 'UTF-8');

        $m->Body = '
        <div style="margin:0;padding:30px 12px;background:#f1f5f9;font-family:Arial,sans-serif;color:#263445;">
          <div style="max-width:560px;margin:auto;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e2e8f0;">

            <div style="background:#123b52;padding:28px 24px;text-align:center;">
              <div style="font-size:13px;letter-spacing:2px;color:#b9dce8;font-weight:bold;">
                TPS 3R KOPLING BERJAYA
              </div>
              <h1 style="margin:12px 0 0;color:#ffffff;font-size:24px;">
                Reset Password
              </h1>
            </div>

            <div style="padding:30px 28px;">
              <p style="font-size:16px;line-height:1.6;margin-top:0;">
                Halo!
              </p>

              <p style="font-size:15px;line-height:1.8;color:#475569;">
                Kami menerima permintaan untuk mengatur ulang password akun
                <strong>Bank Sampah Digital</strong> kamu.
                Klik tombol di bawah ini untuk membuat password baru.
              </p>

              <div style="text-align:center;margin:30px 0;">
                <a href="' . $linkAman . '"
                   style="display:inline-block;background:#0f766e;color:#ffffff;text-decoration:none;padding:15px 30px;border-radius:9px;font-size:15px;font-weight:bold;">
                  Reset Password
                </a>
              </div>

              <div style="background:#f0fdfa;border-left:4px solid #0f766e;padding:14px 16px;border-radius:6px;margin:24px 0;">
                <p style="margin:0;font-size:14px;line-height:1.7;color:#115e59;">
                  <strong>Perhatian:</strong> Tautan ini hanya berlaku selama
                  <strong>30 menit</strong>. Setelah itu, kamu perlu meminta
                  tautan reset password yang baru.
                </p>
              </div>

              <p style="font-size:13px;line-height:1.7;color:#64748b;">
                Jika tombol tidak bisa dibuka, salin dan tempel tautan berikut
                ke browser:
              </p>

              <p style="font-size:12px;line-height:1.6;word-break:break-all;">
                <a href="' . $linkAman . '" style="color:#0f766e;">'
                  . $linkAman .
                '</a>
              </p>

              <p style="font-size:13px;line-height:1.7;color:#64748b;margin-top:24px;">
                Jika kamu tidak merasa meminta pengaturan ulang password,
                abaikan email ini. Password akunmu tidak akan berubah
                selama tautan tersebut tidak digunakan.
              </p>

              <p style="font-size:14px;line-height:1.7;margin-bottom:0;">
                Salam hangat,<br>
                <strong>Tim TPS 3R Kopling Berjaya</strong>
              </p>
            </div>

            <div style="background:#f8fafc;border-top:1px solid #e2e8f0;padding:18px;text-align:center;">
              <p style="font-size:11px;color:#94a3b8;margin:0;line-height:1.6;">
                Email otomatis dari sistem Bank Sampah Digital.<br>
                Mohon tidak membalas email ini.
              </p>
            </div>

          </div>
        </div>';

        $m->AltBody = $isi;
        $m->send();

        catat_lokal("Email terkirim ke $email");

    } catch (Throwable $ex) {
        error_log('Reset password gagal kirim: ' . $m->ErrorInfo);
        catat_lokal('GAGAL kirim: ' . $m->ErrorInfo);
    }
}

function tampil_atas($judul, $sub) { ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($judul) ?> - Bank Sampah Digital</title>
<link rel="stylesheet" href="../assets/css/style.css">
<link rel="stylesheet" href="../assets/css/login-neon.css">
<style>
.pesan {
    color: #dffbff;
    background: rgba(20, 184, 200, 0.08);
    border: 1px solid rgba(20, 184, 200, 0.55);
    border-radius: 10px;
    padding: 11px 16px;
    margin: 0 0 20px;
    font-size: 13px;
    line-height: 1.6;
    text-align: center;
    box-sizing: border-box;
    width: 100%;
}

.pesan-sukses {
    color: #b9ffe8;
    background: rgba(16, 185, 129, 0.10);
    border: 1px solid rgba(16, 185, 129, 0.55);
}

.pesan-error {
    color: #ffd4d4;
    background: rgba(239, 68, 68, 0.09);
    border: 1px solid rgba(239, 68, 68, 0.55);
}

.pesan-peringatan {
    color: #ffedbd;
    background: rgba(245, 158, 11, 0.09);
    border: 1px solid rgba(245, 158, 11, 0.5);
}

.pesan-sukses,
.pesan-error,
.pesan-peringatan {
    margin-bottom: 20px;
}

</style>
</head>
<body>
<div class="login-container">
<span class="orbit-light" aria-hidden="true"></span>
<div class="login-box">
<div class="login-logo"><img src="<?= e(LOGO) ?>" alt="Logo TPS 3R"></div>
<h2><?= e($judul) ?></h2>
<p class="login-description"><?= e($sub) ?></p>
<?php }

function tampil_bawah($tampilkanLogin = true) { ?>
<?php if ($tampilkanLogin) { ?>
<p class="register-link"><a href="login.php">Kembali ke Login</a></p>
<?php } ?>
</div></div></body></html>
<?php }