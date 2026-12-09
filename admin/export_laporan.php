<?php
session_start();

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit;
}

require '../config/koneksi.php';
require '../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;

date_default_timezone_set('Asia/Jakarta');

// ========================================
// WARNA DAN FORMAT (TEMA NAVY - TEAL)
// ========================================

define('WARNA_NAVY', '0B354D');
define('WARNA_TEAL', '159BAE');
define('WARNA_CYAN', '17B8C8');
define('WARNA_SOFT', 'EAF3F6');
define('WARNA_STRIPE', 'F7FBFC');
define('WARNA_BORDER', 'DCE8EC');
define('WARNA_TEKS', '0B4650');
define('WARNA_PUTIH', 'FFFFFF');
define('WARNA_ABU', '718995');

$fmtInt = '#,##0';
$fmtRp = '"Rp" #,##0';
$fmtKg = '#,##0.00" Kg"';
$fmtPct = '0.0%';
$fmtTgl = 'dd/mm/yyyy';
$fmtTglJam = 'dd/mm/yyyy hh:mm';

// ========================================
// VALIDASI FILTER TANGGAL
// ========================================

$tanggal_awal = $_GET['tanggal_awal'] ?? '';
$tanggal_akhir = $_GET['tanggal_akhir'] ?? '';

function tanggalValid($tanggal)
{
    if ($tanggal === '') {
        return true;
    }

    $date = DateTime::createFromFormat('Y-m-d', $tanggal);

    return $date && $date->format('Y-m-d') === $tanggal;
}

if (!tanggalValid($tanggal_awal)) {
    $tanggal_awal = '';
}

if (!tanggalValid($tanggal_akhir)) {
    $tanggal_akhir = '';
}

if (
    $tanggal_awal !== '' &&
    $tanggal_akhir !== '' &&
    $tanggal_awal > $tanggal_akhir
) {
    die("Rentang tanggal tidak valid.");
}

// ========================================
// FUNGSI DATABASE
// ========================================

function bangunKondisi($kolom, $awal, $akhir)
{
    $where = " WHERE 1=1";
    $params = [];

    if ($awal !== '') {
        $where .= " AND DATE($kolom) >= ?";
        $params[] = $awal;
    }

    if ($akhir !== '') {
        $where .= " AND DATE($kolom) <= ?";
        $params[] = $akhir;
    }

    return [$where, $params];
}

function ambilSemua($conn, $sql, $params = [])
{
    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        die("Gagal menyiapkan query export.");
    }

    if (!empty($params)) {
        $types = str_repeat('s', count($params));
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }

    if (!mysqli_stmt_execute($stmt)) {
        mysqli_stmt_close($stmt);
        die("Gagal menjalankan query export.");
    }

    $result = mysqli_stmt_get_result($stmt);

    if (!$result) {
        mysqli_stmt_close($stmt);
        die("Gagal mengambil data export.");
    }

    mysqli_stmt_close($stmt);

    $baris = [];

    while ($row = mysqli_fetch_assoc($result)) {
        $baris[] = $row;
    }

    return $baris;
}

// ========================================
// FUNGSI BANTU EXCEL
// ========================================

function kolomHuruf($indeks)
{
    return Coordinate::stringFromColumnIndex($indeks);
}

function isiSel($sheet, $koordinat, $nilai)
{
    if ($nilai === null || $nilai === '') {
        return;
    }

    if (is_int($nilai) || is_float($nilai)) {
        $sheet->setCellValue($koordinat, $nilai);
    } else {
        $sheet->setCellValueExplicit(
            $koordinat,
            (string) $nilai,
            DataType::TYPE_STRING
        );
    }
}

function keSerial($teks)
{
    if (empty($teks)) {
        return '-';
    }

    try {
        return Date::PHPToExcel(new DateTime($teks));
    } catch (Exception $e) {
        return '-';
    }
}

function isiLatar($sheet, $rentang, $warna)
{
    $sheet->getStyle($rentang)->getFill()
        ->setFillType(Fill::FILL_SOLID)
        ->getStartColor()->setRGB($warna);
}

function gayaHeader($sheet, $rentang)
{
    $sheet->getStyle($rentang)->applyFromArray([
        'font' => [
            'bold' => true,
            'color' => ['rgb' => WARNA_PUTIH],
        ],
        'fill' => [
            'fillType' => Fill::FILL_SOLID,
            'startColor' => ['rgb' => WARNA_NAVY],
        ],
        'alignment' => [
            'horizontal' => Alignment::HORIZONTAL_CENTER,
            'vertical' => Alignment::VERTICAL_CENTER,
            'wrapText' => true,
        ],
        'borders' => [
            'allBorders' => [
                'borderStyle' => Border::BORDER_THIN,
                'color' => ['rgb' => WARNA_NAVY],
            ],
        ],
    ]);
}

function gayaStatus($sheet, $koordinat, $teks)
{
    $s = strtolower((string) $teks);

    if (in_array($s, ['diterima', 'disetujui', 'masuk'], true)) {
        $warnaTeks = '166534';
        $warnaLatar = 'DCFCE7';
    } elseif ($s === 'menunggu') {
        $warnaTeks = '92400E';
        $warnaLatar = 'FEF3C7';
    } elseif (in_array($s, ['ditolak', 'keluar'], true)) {
        $warnaTeks = '991B1B';
        $warnaLatar = 'FEE2E2';
    } else {
        return;
    }

    $sheet->getStyle($koordinat)->applyFromArray([
        'font' => [
            'bold' => true,
            'color' => ['rgb' => $warnaTeks],
        ],
        'fill' => [
            'fillType' => Fill::FILL_SOLID,
            'startColor' => ['rgb' => $warnaLatar],
        ],
        'alignment' => [
            'horizontal' => Alignment::HORIZONTAL_CENTER,
        ],
    ]);
}

function buatKepala($sheet, $judul, $jumlahKolom, $periode, $dicetak, $warnaTab)
{
    $akhir = kolomHuruf($jumlahKolom);

    $sheet->setCellValue('A1', $judul);
    $sheet->mergeCells("A1:{$akhir}1");

    $sheet->getStyle("A1:{$akhir}1")->applyFromArray([
        'font' => [
            'bold' => true,
            'size' => 16,
            'color' => ['rgb' => WARNA_PUTIH],
        ],
        'fill' => [
            'fillType' => Fill::FILL_SOLID,
            'startColor' => ['rgb' => WARNA_NAVY],
        ],
        'alignment' => [
            'horizontal' => Alignment::HORIZONTAL_CENTER,
            'vertical' => Alignment::VERTICAL_CENTER,
        ],
    ]);

    $sheet->getRowDimension(1)->setRowHeight(38);

    $sheet->setCellValue('A2', 'Periode Laporan');
    isiSel($sheet, 'B2', $periode);
    $sheet->mergeCells("B2:{$akhir}2");

    $sheet->setCellValue('A3', 'Dicetak Pada');
    isiSel($sheet, 'B3', $dicetak);
    $sheet->mergeCells("B3:{$akhir}3");

    $sheet->getStyle("A2:{$akhir}3")->applyFromArray([
        'font' => ['color' => ['rgb' => WARNA_TEKS]],
        'alignment' => [
            'horizontal' => Alignment::HORIZONTAL_LEFT,
            'vertical' => Alignment::VERTICAL_CENTER,
        ],
    ]);

    isiLatar($sheet, "A2:{$akhir}3", WARNA_SOFT);
    $sheet->getStyle('A2:A3')->getFont()->setBold(true);
    $sheet->getRowDimension(2)->setRowHeight(22);
    $sheet->getRowDimension(3)->setRowHeight(22);

    $sheet->getTabColor()->setRGB($warnaTab);
    $sheet->setShowGridlines(false);
}

function tulisTabel(
    $sheet,
    $barisHeader,
    $headers,
    $rows,
    $format = [],
    $tengah = [],
    $kolomStatus = null
) {
    $jumlah = count($headers);
    $akhir = kolomHuruf($jumlah);

    foreach ($headers as $i => $judul) {
        $sheet->setCellValueExplicit(
            kolomHuruf($i + 1) . $barisHeader,
            $judul,
            DataType::TYPE_STRING
        );
    }

    gayaHeader($sheet, "A{$barisHeader}:{$akhir}{$barisHeader}");
    $sheet->getRowDimension($barisHeader)->setRowHeight(32);

    $b = $barisHeader + 1;

    if (empty($rows)) {

        $sheet->setCellValue("A{$b}", 'Tidak ada data pada periode ini.');
        $sheet->mergeCells("A{$b}:{$akhir}{$b}");

        $sheet->getStyle("A{$b}:{$akhir}{$b}")->applyFromArray([
            'font' => [
                'italic' => true,
                'color' => ['rgb' => WARNA_ABU],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => WARNA_BORDER],
                ],
            ],
        ]);

        $sheet->getRowDimension($b)->setRowHeight(30);

        return ['awal' => $b, 'akhir' => $b, 'kosong' => true];
    }

    foreach ($rows as $row) {

        foreach ($row as $i => $nilai) {
            isiSel($sheet, kolomHuruf($i + 1) . $b, $nilai);
        }

        if (($b - $barisHeader) % 2 === 0) {
            isiLatar($sheet, "A{$b}:{$akhir}{$b}", WARNA_STRIPE);
        }

        $b++;
    }

    $awal = $barisHeader + 1;
    $akhirData = $b - 1;

    $sheet->getStyle("A{$awal}:{$akhir}{$akhirData}")->applyFromArray([
        'font' => ['color' => ['rgb' => '344D59']],
        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
    ]);

    $sheet->getStyle("A{$barisHeader}:{$akhir}{$akhirData}")->applyFromArray([
        'borders' => [
            'allBorders' => [
                'borderStyle' => Border::BORDER_THIN,
                'color' => ['rgb' => WARNA_BORDER],
            ],
        ],
    ]);

    foreach ($format as $i => $kode) {
        $huruf = kolomHuruf($i + 1);
        $sheet->getStyle("{$huruf}{$awal}:{$huruf}{$akhirData}")
            ->getNumberFormat()->setFormatCode($kode);
    }

    foreach ($tengah as $i) {
        $huruf = kolomHuruf($i + 1);
        $sheet->getStyle("{$huruf}{$awal}:{$huruf}{$akhirData}")
            ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    }

    if ($kolomStatus !== null) {
        $huruf = kolomHuruf($kolomStatus + 1);

        for ($r = $awal; $r <= $akhirData; $r++) {
            gayaStatus(
                $sheet,
                $huruf . $r,
                $sheet->getCell($huruf . $r)->getValue()
            );
        }
    }

    return ['awal' => $awal, 'akhir' => $akhirData, 'kosong' => false];
}

function tulisTotal($sheet, $baris, $jumlahKolom, $isi, $format = [])
{
    $akhir = kolomHuruf($jumlahKolom);

    foreach ($isi as $i => $nilai) {
        isiSel($sheet, kolomHuruf($i + 1) . $baris, $nilai);
    }

    $sheet->getStyle("A{$baris}:{$akhir}{$baris}")->applyFromArray([
        'font' => [
            'bold' => true,
            'color' => ['rgb' => WARNA_TEKS],
        ],
        'fill' => [
            'fillType' => Fill::FILL_SOLID,
            'startColor' => ['rgb' => WARNA_SOFT],
        ],
        'borders' => [
            'allBorders' => [
                'borderStyle' => Border::BORDER_THIN,
                'color' => ['rgb' => WARNA_BORDER],
            ],
            'top' => [
                'borderStyle' => Border::BORDER_MEDIUM,
                'color' => ['rgb' => WARNA_TEAL],
            ],
        ],
        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
    ]);

    foreach ($format as $i => $kode) {
        $sheet->getStyle(kolomHuruf($i + 1) . $baris)
            ->getNumberFormat()->setFormatCode($kode);
    }

    $sheet->getRowDimension($baris)->setRowHeight(26);
}

function aturLebar($sheet, $lebar)
{
    foreach ($lebar as $i => $w) {
        $sheet->getColumnDimension(kolomHuruf($i + 1))->setWidth($w);
    }
}

function aturCetak($sheet, $barisHeader)
{
    $ps = $sheet->getPageSetup();

    $ps->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
    $ps->setPaperSize(PageSetup::PAPERSIZE_A4);
    $ps->setFitToWidth(1);
    $ps->setFitToHeight(0);
    $ps->setHorizontalCentered(true);

    if (method_exists($ps, 'setFitToPage')) {
        $ps->setFitToPage(true);
    }

    $ps->setRowsToRepeatAtTopByStartAndEnd($barisHeader, $barisHeader);

    $sheet->getHeaderFooter()->setOddFooter(
        '&L&8Bank Sampah TPS 3R Kopling Berjaya&R&8Halaman &P dari &N'
    );
}

function buatGrafik(
    $sheet,
    $namaSheet,
    $kolomKategori,
    $kolomNilai,
    $barisHeader,
    $awal,
    $akhir,
    $judulGrafik,
    $judulY,
    $kiriAtas,
    $kananBawah,
    $namaGrafik
) {
    $s = "'" . $namaSheet . "'!";
    $jumlahTitik = $akhir - $awal + 1;

    $label = [new DataSeriesValues(
        DataSeriesValues::DATASERIES_TYPE_STRING,
        $s . '$' . $kolomNilai . '$' . $barisHeader,
        null,
        1
    )];

    $kategori = [new DataSeriesValues(
        DataSeriesValues::DATASERIES_TYPE_STRING,
        $s . '$' . $kolomKategori . '$' . $awal . ':$' . $kolomKategori . '$' . $akhir,
        null,
        $jumlahTitik
    )];

    $nilai = [new DataSeriesValues(
        DataSeriesValues::DATASERIES_TYPE_NUMBER,
        $s . '$' . $kolomNilai . '$' . $awal . ':$' . $kolomNilai . '$' . $akhir,
        null,
        $jumlahTitik
    )];

    if (method_exists($nilai[0], 'setFillColor')) {
        $nilai[0]->setFillColor(WARNA_TEAL);
    }

    $seri = new DataSeries(
        DataSeries::TYPE_BARCHART,
        DataSeries::GROUPING_CLUSTERED,
        [0],
        $label,
        $kategori,
        $nilai
    );

    $seri->setPlotDirection(DataSeries::DIRECTION_COL);

    $area = new PlotArea(null, [$seri]);

    $grafik = new Chart(
        $namaGrafik,
        new Title($judulGrafik),
        null,
        $area,
        true,
        'gap',
        null,
        new Title($judulY)
    );

    $grafik->setTopLeftPosition($kiriAtas);
    $grafik->setBottomRightPosition($kananBawah);

    $sheet->addChart($grafik);
}

// ========================================
// INFORMASI LAPORAN
// ========================================

$periode = ($tanggal_awal ?: 'Semua tanggal') .
    ' s/d ' .
    ($tanggal_akhir ?: 'Semua tanggal');

$dicetakOleh = (string) (
    $_SESSION['nama_lengkap'] ??
    $_SESSION['username'] ??
    'Admin'
);

$dicetakInfo = date('d/m/Y H:i') . ' WIB, oleh ' . $dicetakOleh;

$namaBulan = [
    1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
    5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
    9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
];

// ========================================
// AMBIL SELURUH DATA
// ========================================

[$where, $params] = bangunKondisi(
    's.tanggal_setor',
    $tanggal_awal,
    $tanggal_akhir
);

[$wherePenarikan, $paramsPenarikan] = bangunKondisi(
    'p.tanggal_pengajuan',
    $tanggal_awal,
    $tanggal_akhir
);

// --- Statistik setoran ---

$sql_statistik = "
    SELECT
        COUNT(*) AS total_setoran,
        SUM(CASE WHEN s.status = 'diterima' THEN 1 ELSE 0 END) AS total_diterima,
        SUM(CASE WHEN s.status = 'menunggu' THEN 1 ELSE 0 END) AS total_menunggu,
        SUM(CASE WHEN s.status = 'ditolak' THEN 1 ELSE 0 END) AS total_ditolak,
        COALESCE(SUM(CASE WHEN s.status = 'diterima' THEN s.berat_kg ELSE 0 END), 0) AS total_berat,
        COALESCE(SUM(CASE WHEN s.status = 'diterima' THEN s.total_harga ELSE 0 END), 0) AS total_nilai,
        COUNT(DISTINCT CASE WHEN s.status = 'diterima' THEN s.user_id ELSE NULL END) AS warga_aktif
    FROM setoran_sampah s
    $where
";

$hasilStatistik = ambilSemua($conn, $sql_statistik, $params);
$statistik = $hasilStatistik[0] ?? [];

$totalSetoran = (int) ($statistik['total_setoran'] ?? 0);
$totalDiterima = (int) ($statistik['total_diterima'] ?? 0);
$totalMenunggu = (int) ($statistik['total_menunggu'] ?? 0);
$totalDitolak = (int) ($statistik['total_ditolak'] ?? 0);
$totalBerat = (float) ($statistik['total_berat'] ?? 0);
$totalNilai = (float) ($statistik['total_nilai'] ?? 0);
$wargaAktif = (int) ($statistik['warga_aktif'] ?? 0);

// --- Rekap kategori ---

$rowsKategori = ambilSemua($conn, "
    SELECT
        k.nama_kategori,
        COUNT(s.id) AS jumlah_setoran,
        COALESCE(SUM(s.berat_kg), 0) AS total_berat,
        COALESCE(SUM(s.total_harga), 0) AS total_nilai
    FROM setoran_sampah s
    LEFT JOIN kategori_sampah k ON s.kategori_id = k.id
    $where
    AND s.status = 'diterima'
    GROUP BY s.kategori_id, k.nama_kategori
    ORDER BY total_berat DESC
", $params);

// --- Rekap bulanan ---

$rowsBulanan = ambilSemua($conn, "
    SELECT
        DATE_FORMAT(s.tanggal_setor, '%Y-%m') AS periode,
        COUNT(*) AS total_pengajuan,
        SUM(CASE WHEN s.status = 'diterima' THEN 1 ELSE 0 END) AS diterima,
        SUM(CASE WHEN s.status = 'menunggu' THEN 1 ELSE 0 END) AS menunggu,
        SUM(CASE WHEN s.status = 'ditolak' THEN 1 ELSE 0 END) AS ditolak,
        COALESCE(SUM(CASE WHEN s.status = 'diterima' THEN s.berat_kg ELSE 0 END), 0) AS berat,
        COALESCE(SUM(CASE WHEN s.status = 'diterima' THEN s.total_harga ELSE 0 END), 0) AS nilai
    FROM setoran_sampah s
    $where
    GROUP BY DATE_FORMAT(s.tanggal_setor, '%Y-%m')
    ORDER BY periode ASC
", $params);

// --- Rekap warga ---

$rowsWarga = ambilSemua($conn, "
    SELECT
        u.nama_lengkap,
        u.username,
        COUNT(s.id) AS jumlah_setoran,
        COALESCE(SUM(s.berat_kg), 0) AS total_berat,
        COALESCE(SUM(s.total_harga), 0) AS total_nilai,
        COALESCE(MAX(t.saldo), 0) AS saldo
    FROM setoran_sampah s
    INNER JOIN users u ON s.user_id = u.id
    LEFT JOIN tabungan_warga t ON t.user_id = u.id
    $where
    AND s.status = 'diterima'
    GROUP BY u.id, u.nama_lengkap, u.username
    ORDER BY total_nilai DESC
", $params);

// --- Riwayat setoran ---

$rowsRiwayat = ambilSemua($conn, "
    SELECT
        s.id,
        s.tanggal_setor,
        s.berat_kg,
        s.harga_per_kg,
        s.total_harga,
        s.status,
        s.catatan,
        s.alasan_penolakan,
        u.nama_lengkap,
        u.username,
        k.nama_kategori
    FROM setoran_sampah s
    LEFT JOIN users u ON s.user_id = u.id
    LEFT JOIN kategori_sampah k ON s.kategori_id = k.id
    $where
    ORDER BY s.id DESC
", $params);

// --- Penarikan tabungan ---

$rowsPenarikan = ambilSemua($conn, "
    SELECT
        p.id,
        p.jumlah,
        p.metode_penarikan,
        p.status,
        p.catatan,
        p.nama_pemilik_rekening,
        p.nomor_rekening,
        p.tanggal_pengajuan,
        p.tanggal_diproses,
        u.nama_lengkap,
        u.username
    FROM penarikan_tabungan p
    INNER JOIN users u ON p.user_id = u.id
    $wherePenarikan
    ORDER BY p.id DESC
", $paramsPenarikan);

// --- Saldo tabungan saat ini ---

$hasilSaldo = ambilSemua(
    $conn,
    "SELECT COALESCE(SUM(saldo), 0) AS total_saldo FROM tabungan_warga"
);

$totalSaldo = (float) ($hasilSaldo[0]['total_saldo'] ?? 0);

// --- Mutasi tabungan (kolom tanggal dideteksi otomatis) ---

$kolomMutasi = [];
$hasilKolom = mysqli_query($conn, "SHOW COLUMNS FROM mutasi_tabungan");

if ($hasilKolom) {
    while ($k = mysqli_fetch_assoc($hasilKolom)) {
        $kolomMutasi[] = $k['Field'];
    }
}

$kolomTanggalMutasi = null;

foreach (
    [
        'tanggal_transaksi',
        'tanggal_mutasi',
        'tanggal',
        'created_at',
        'waktu_transaksi',
        'waktu',
    ] as $kandidat
) {
    if (in_array($kandidat, $kolomMutasi, true)) {
        $kolomTanggalMutasi = $kandidat;
        break;
    }
}

$adaTanggalMutasi = $kolomTanggalMutasi !== null;

if ($adaTanggalMutasi) {
    [$whereMutasi, $paramsMutasi] = bangunKondisi(
        "m.`{$kolomTanggalMutasi}`",
        $tanggal_awal,
        $tanggal_akhir
    );
    $selectTanggalMutasi = ", m.`{$kolomTanggalMutasi}` AS tanggal_mutasi";
} else {
    $whereMutasi = " WHERE 1=1";
    $paramsMutasi = [];
    $selectTanggalMutasi = '';
}

$rowsMutasi = ambilSemua($conn, "
    SELECT
        m.id,
        m.jenis_transaksi,
        m.jumlah,
        m.keterangan
        $selectTanggalMutasi,
        u.nama_lengkap,
        u.username
    FROM mutasi_tabungan m
    INNER JOIN tabungan_warga t ON m.tabungan_id = t.id
    INNER JOIN users u ON t.user_id = u.id
    $whereMutasi
    ORDER BY m.id DESC
", $paramsMutasi);

// ========================================
// OLAH DATA TURUNAN
// ========================================

$persenDiterima = $totalSetoran > 0 ? $totalDiterima / $totalSetoran : 0;
$rataBerat = $totalDiterima > 0 ? $totalBerat / $totalDiterima : 0;
$rataNilai = $totalDiterima > 0 ? $totalNilai / $totalDiterima : 0;
$hargaRataKg = $totalBerat > 0 ? $totalNilai / $totalBerat : 0;

$kategoriTerbanyak = '-';

if (!empty($rowsKategori)) {
    $kategoriTerbanyak =
        ($rowsKategori[0]['nama_kategori'] ?? 'Tidak diketahui') .
        ' (' . number_format((float) $rowsKategori[0]['total_berat'], 2, ',', '.') . ' Kg)';
}

$wargaTeratas = '-';

if (!empty($rowsWarga)) {
    $wargaTeratas =
        $rowsWarga[0]['nama_lengkap'] .
        ' (Rp ' . number_format((float) $rowsWarga[0]['total_nilai'], 0, ',', '.') . ')';
}

$jumlahPenarikan = ['menunggu' => 0, 'disetujui' => 0, 'ditolak' => 0];
$nominalPenarikan = ['menunggu' => 0.0, 'disetujui' => 0.0, 'ditolak' => 0.0];

foreach ($rowsPenarikan as $p) {
    $st = strtolower($p['status'] ?? '');

    if (isset($jumlahPenarikan[$st])) {
        $jumlahPenarikan[$st]++;
        $nominalPenarikan[$st] += (float) $p['jumlah'];
    }
}

$totalMutasiMasuk = 0.0;
$totalMutasiKeluar = 0.0;

foreach ($rowsMutasi as $m) {
    if (strtolower($m['jenis_transaksi'] ?? '') === 'keluar') {
        $totalMutasiKeluar += (float) $m['jumlah'];
    } else {
        $totalMutasiMasuk += (float) $m['jumlah'];
    }
}

// ========================================
// BUAT FILE EXCEL
// ========================================

$spreadsheet = new Spreadsheet();

$spreadsheet->getProperties()
    ->setCreator('Bank Sampah TPS 3R Kopling Berjaya')
    ->setTitle('Laporan Bank Sampah Digital')
    ->setSubject('Laporan periode ' . $periode);

// ========================================
// SHEET 1: RINGKASAN
// ========================================

$sheet1 = $spreadsheet->getActiveSheet();
$sheet1->setTitle('Ringkasan');

buatKepala(
    $sheet1,
    'LAPORAN BANK SAMPAH DIGITAL',
    3,
    $periode,
    $dicetakInfo,
    WARNA_NAVY
);

$sheet1->setCellValue('A5', 'INDIKATOR');
$sheet1->setCellValue('B5', 'NILAI');
$sheet1->setCellValue('C5', 'KETERANGAN');
gayaHeader($sheet1, 'A5:C5');
$sheet1->getRowDimension(5)->setRowHeight(28);

$ringkasan = [
    ['bagian', 'A. STATISTIK SETORAN'],
    ['Total Pengajuan Setoran', $totalSetoran, $fmtInt, 'Seluruh status pada periode'],
    ['Setoran Diterima', $totalDiterima, $fmtInt, ''],
    ['Menunggu Verifikasi', $totalMenunggu, $fmtInt, ''],
    ['Setoran Ditolak', $totalDitolak, $fmtInt, ''],
    ['Persentase Setoran Diterima', (float) $persenDiterima, $fmtPct, 'Diterima dibagi total pengajuan'],
    ['Warga Aktif', $wargaAktif, $fmtInt, 'Warga dengan setoran diterima'],

    ['bagian', 'B. HASIL PENGELOLAAN SAMPAH'],
    ['Total Berat Sampah', $totalBerat, $fmtKg, 'Hanya setoran diterima'],
    ['Nilai Ekonomi', $totalNilai, $fmtRp, 'Hanya setoran diterima'],
    ['Rata-rata Berat per Setoran', (float) $rataBerat, $fmtKg, ''],
    ['Rata-rata Nilai per Setoran', (float) $rataNilai, $fmtRp, ''],
    ['Harga Rata-rata per Kg', (float) $hargaRataKg, $fmtRp, 'Nilai ekonomi dibagi total berat'],
    ['Kategori Terbanyak', $kategoriTerbanyak, null, 'Berdasarkan total berat'],
    ['Warga Teratas', $wargaTeratas, null, 'Berdasarkan total nilai setoran'],

    ['bagian', 'C. PENARIKAN TABUNGAN'],
    ['Total Pengajuan Penarikan', count($rowsPenarikan), $fmtInt, 'Berdasarkan tanggal pengajuan'],
    ['Penarikan Disetujui', $jumlahPenarikan['disetujui'], $fmtInt, ''],
    ['Nominal Penarikan Disetujui', $nominalPenarikan['disetujui'], $fmtRp, ''],
    ['Penarikan Menunggu', $jumlahPenarikan['menunggu'], $fmtInt, ''],
    ['Nominal Penarikan Menunggu', $nominalPenarikan['menunggu'], $fmtRp, ''],
    ['Penarikan Ditolak', $jumlahPenarikan['ditolak'], $fmtInt, ''],

    ['bagian', 'D. TABUNGAN WARGA'],
    ['Total Saldo Tabungan Warga', $totalSaldo, $fmtRp, 'Posisi saat laporan dicetak (tidak terpengaruh periode)'],
    ['Total Mutasi Masuk', $totalMutasiMasuk, $fmtRp, $adaTanggalMutasi ? 'Sesuai periode' : 'Seluruh waktu'],
    ['Total Mutasi Keluar', $totalMutasiKeluar, $fmtRp, $adaTanggalMutasi ? 'Sesuai periode' : 'Seluruh waktu'],
];

$baris = 6;

foreach ($ringkasan as $item) {

    if ($item[0] === 'bagian') {

        $sheet1->setCellValue("A{$baris}", $item[1]);
        $sheet1->mergeCells("A{$baris}:C{$baris}");

        $sheet1->getStyle("A{$baris}:C{$baris}")->applyFromArray([
            'font' => [
                'bold' => true,
                'color' => ['rgb' => WARNA_TEKS],
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'CFE6EC'],
            ],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $sheet1->getRowDimension($baris)->setRowHeight(24);

    } else {

        isiSel($sheet1, "A{$baris}", $item[0]);
        isiSel($sheet1, "B{$baris}", $item[1]);
        isiSel($sheet1, "C{$baris}", $item[3]);

        $sheet1->getStyle("A{$baris}")->getFont()->setBold(true);

        $sheet1->getStyle("B{$baris}")->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        if ($item[2] !== null) {
            $sheet1->getStyle("B{$baris}")
                ->getNumberFormat()->setFormatCode($item[2]);
        }

        $sheet1->getStyle("C{$baris}")->applyFromArray([
            'font' => [
                'italic' => true,
                'size' => 10,
                'color' => ['rgb' => WARNA_ABU],
            ],
        ]);

        isiLatar($sheet1, "A{$baris}:C{$baris}", WARNA_STRIPE);

        $sheet1->getRowDimension($baris)->setRowHeight(22);
    }

    $sheet1->getStyle("A{$baris}:C{$baris}")->applyFromArray([
        'borders' => [
            'allBorders' => [
                'borderStyle' => Border::BORDER_THIN,
                'color' => ['rgb' => WARNA_BORDER],
            ],
        ],
        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
    ]);

    $baris++;
}

aturLebar($sheet1, [36, 38, 52]);
$sheet1->freezePane('A6');
aturCetak($sheet1, 5);

// ========================================
// SHEET 2: REKAP KATEGORI
// ========================================

$sheet2 = $spreadsheet->createSheet();
$sheet2->setTitle('Rekap Kategori');

buatKepala(
    $sheet2,
    'REKAP BERDASARKAN KATEGORI',
    7,
    $periode,
    $dicetakInfo,
    WARNA_TEAL
);

$sumBeratKategori = 0.0;
$sumNilaiKategori = 0.0;
$sumSetoranKategori = 0;

foreach ($rowsKategori as $k) {
    $sumBeratKategori += (float) $k['total_berat'];
    $sumNilaiKategori += (float) $k['total_nilai'];
    $sumSetoranKategori += (int) $k['jumlah_setoran'];
}

$dataKategori = [];

foreach ($rowsKategori as $i => $k) {
    $berat = (float) $k['total_berat'];
    $nilai = (float) $k['total_nilai'];

    $dataKategori[] = [
        $i + 1,
        $k['nama_kategori'] ?? 'Tidak diketahui',
        (int) $k['jumlah_setoran'],
        $berat,
        $nilai,
        $berat > 0 ? $nilai / $berat : 0.0,
        $sumBeratKategori > 0 ? $berat / $sumBeratKategori : 0.0,
    ];
}

$infoKategori = tulisTabel(
    $sheet2,
    5,
    [
        'No',
        'Kategori Sampah',
        'Jumlah Setoran',
        'Total Berat',
        'Nilai Ekonomi',
        'Rata-rata Harga per Kg',
        'Kontribusi Berat',
    ],
    $dataKategori,
    [2 => $fmtInt, 3 => $fmtKg, 4 => $fmtRp, 5 => $fmtRp, 6 => $fmtPct],
    [0]
);

if (!$infoKategori['kosong']) {

    tulisTotal(
        $sheet2,
        $infoKategori['akhir'] + 1,
        7,
        [
            1 => 'TOTAL',
            2 => $sumSetoranKategori,
            3 => $sumBeratKategori,
            4 => $sumNilaiKategori,
            5 => $sumBeratKategori > 0 ? $sumNilaiKategori / $sumBeratKategori : 0.0,
            6 => 1.0,
        ],
        [2 => $fmtInt, 3 => $fmtKg, 4 => $fmtRp, 5 => $fmtRp, 6 => $fmtPct]
    );

    buatGrafik(
        $sheet2,
        'Rekap Kategori',
        'B',
        'D',
        5,
        $infoKategori['awal'],
        $infoKategori['akhir'],
        'Berat Sampah per Kategori',
        'Berat (Kg)',
        'I5',
        'Q22',
        'grafikKategori'
    );
}

$sheet2->setAutoFilter('A5:G' . $infoKategori['akhir']);
aturLebar($sheet2, [8, 28, 18, 20, 22, 24, 18]);
$sheet2->freezePane('A6');
aturCetak($sheet2, 5);

// ========================================
// SHEET 3: REKAP BULANAN
// ========================================

$sheet3 = $spreadsheet->createSheet();
$sheet3->setTitle('Rekap Bulanan');

buatKepala(
    $sheet3,
    'REKAP SETORAN PER BULAN',
    7,
    $periode,
    $dicetakInfo,
    WARNA_CYAN
);

$dataBulanan = [];
$sumBulanan = [0, 0, 0, 0, 0.0, 0.0];

foreach ($rowsBulanan as $b) {
    $pecah = explode('-', $b['periode'] ?? '');
    $label = $b['periode'] ?? '-';

    if (count($pecah) === 2 && isset($namaBulan[(int) $pecah[1]])) {
        $label = $namaBulan[(int) $pecah[1]] . ' ' . $pecah[0];
    }

    $row = [
        $label,
        (int) $b['total_pengajuan'],
        (int) $b['diterima'],
        (int) $b['menunggu'],
        (int) $b['ditolak'],
        (float) $b['berat'],
        (float) $b['nilai'],
    ];

    for ($i = 0; $i < 6; $i++) {
        $sumBulanan[$i] += $row[$i + 1];
    }

    $dataBulanan[] = $row;
}

$infoBulanan = tulisTabel(
    $sheet3,
    5,
    [
        'Bulan',
        'Total Pengajuan',
        'Diterima',
        'Menunggu',
        'Ditolak',
        'Berat Diterima',
        'Nilai Diterima',
    ],
    $dataBulanan,
    [1 => $fmtInt, 2 => $fmtInt, 3 => $fmtInt, 4 => $fmtInt, 5 => $fmtKg, 6 => $fmtRp],
    [0]
);

if (!$infoBulanan['kosong']) {

    tulisTotal(
        $sheet3,
        $infoBulanan['akhir'] + 1,
        7,
        [
            0 => 'TOTAL',
            1 => $sumBulanan[0],
            2 => $sumBulanan[1],
            3 => $sumBulanan[2],
            4 => $sumBulanan[3],
            5 => $sumBulanan[4],
            6 => $sumBulanan[5],
        ],
        [1 => $fmtInt, 2 => $fmtInt, 3 => $fmtInt, 4 => $fmtInt, 5 => $fmtKg, 6 => $fmtRp]
    );

    buatGrafik(
        $sheet3,
        'Rekap Bulanan',
        'A',
        'F',
        5,
        $infoBulanan['awal'],
        $infoBulanan['akhir'],
        'Berat Sampah Diterima per Bulan',
        'Berat (Kg)',
        'I5',
        'Q22',
        'grafikBulanan'
    );
}

$sheet3->setAutoFilter('A5:G' . $infoBulanan['akhir']);
aturLebar($sheet3, [16, 18, 14, 14, 14, 20, 22]);
$sheet3->freezePane('A6');
aturCetak($sheet3, 5);

// ========================================
// SHEET 4: REKAP WARGA
// ========================================

$sheet4 = $spreadsheet->createSheet();
$sheet4->setTitle('Rekap Warga');

buatKepala(
    $sheet4,
    'REKAP SETORAN PER WARGA',
    7,
    $periode,
    $dicetakInfo,
    WARNA_TEAL
);

$dataWarga = [];
$sumWarga = [0, 0.0, 0.0, 0.0];

foreach ($rowsWarga as $i => $w) {
    $row = [
        $i + 1,
        $w['nama_lengkap'] ?? '-',
        $w['username'] ?? '-',
        (int) $w['jumlah_setoran'],
        (float) $w['total_berat'],
        (float) $w['total_nilai'],
        (float) $w['saldo'],
    ];

    $sumWarga[0] += $row[3];
    $sumWarga[1] += $row[4];
    $sumWarga[2] += $row[5];
    $sumWarga[3] += $row[6];

    $dataWarga[] = $row;
}

$infoWarga = tulisTabel(
    $sheet4,
    5,
    [
        'No',
        'Nama Warga',
        'Username',
        'Jumlah Setoran Diterima',
        'Total Berat',
        'Total Nilai Setoran',
        'Saldo Tabungan Saat Ini',
    ],
    $dataWarga,
    [3 => $fmtInt, 4 => $fmtKg, 5 => $fmtRp, 6 => $fmtRp],
    [0]
);

if (!$infoWarga['kosong']) {
    tulisTotal(
        $sheet4,
        $infoWarga['akhir'] + 1,
        7,
        [
            1 => 'TOTAL',
            3 => $sumWarga[0],
            4 => $sumWarga[1],
            5 => $sumWarga[2],
            6 => $sumWarga[3],
        ],
        [3 => $fmtInt, 4 => $fmtKg, 5 => $fmtRp, 6 => $fmtRp]
    );
}

$sheet4->setAutoFilter('A5:G' . $infoWarga['akhir']);
aturLebar($sheet4, [8, 28, 20, 22, 20, 22, 24]);
$sheet4->freezePane('A6');
aturCetak($sheet4, 5);

// ========================================
// SHEET 5: RIWAYAT SETORAN
// ========================================

$sheet5 = $spreadsheet->createSheet();
$sheet5->setTitle('Riwayat Setoran');

buatKepala(
    $sheet5,
    'RIWAYAT SELURUH SETORAN',
    12,
    $periode,
    $dicetakInfo,
    WARNA_NAVY
);

$dataRiwayat = [];
$riwayatDiterima = 0;
$riwayatBerat = 0.0;
$riwayatNilai = 0.0;

foreach ($rowsRiwayat as $i => $r) {
    $st = strtolower($r['status'] ?? '');
    $berat = (float) $r['berat_kg'];
    $nilai = (float) $r['total_harga'];

    if ($st === 'diterima') {
        $riwayatDiterima++;
        $riwayatBerat += $berat;
        $riwayatNilai += $nilai;
    }

    $dataRiwayat[] = [
        $i + 1,
        (int) $r['id'],
        keSerial($r['tanggal_setor'] ?? ''),
        $r['nama_lengkap'] ?? '-',
        $r['username'] ?? '-',
        $r['nama_kategori'] ?? '-',
        $berat,
        (float) $r['harga_per_kg'],
        $nilai,
        ucfirst($st),
        $r['catatan'] ?? '',
        $r['alasan_penolakan'] ?? '',
    ];
}

$infoRiwayat = tulisTabel(
    $sheet5,
    5,
    [
        'No',
        'ID Setoran',
        'Tanggal Setor',
        'Nama Warga',
        'Username',
        'Kategori Sampah',
        'Berat',
        'Harga per Kg',
        'Total Harga',
        'Status',
        'Catatan Warga',
        'Alasan Penolakan',
    ],
    $dataRiwayat,
    [1 => '0', 2 => $fmtTgl, 6 => $fmtKg, 7 => $fmtRp, 8 => $fmtRp],
    [0, 1, 2, 9],
    9
);

if (!$infoRiwayat['kosong']) {

    $sheet5->getStyle('K' . $infoRiwayat['awal'] . ':L' . $infoRiwayat['akhir'])
        ->getAlignment()->setWrapText(true);

    tulisTotal(
        $sheet5,
        $infoRiwayat['akhir'] + 1,
        12,
        [
            3 => 'TOTAL SETORAN DITERIMA',
            5 => $riwayatDiterima,
            6 => $riwayatBerat,
            8 => $riwayatNilai,
        ],
        [5 => '#,##0" setoran"', 6 => $fmtKg, 8 => $fmtRp]
    );
}

$sheet5->setAutoFilter('A5:L' . $infoRiwayat['akhir']);
aturLebar($sheet5, [7, 12, 15, 26, 18, 22, 16, 18, 20, 14, 34, 34]);
$sheet5->freezePane('A6');
aturCetak($sheet5, 5);

// ========================================
// SHEET 6: PENARIKAN TABUNGAN
// ========================================

$sheet6 = $spreadsheet->createSheet();
$sheet6->setTitle('Penarikan Tabungan');

buatKepala(
    $sheet6,
    'RIWAYAT PENARIKAN TABUNGAN',
    12,
    $periode,
    $dicetakInfo,
    'E49A0F'
);

$dataPenarikan = [];

foreach ($rowsPenarikan as $i => $p) {
    $st = strtolower($p['status'] ?? '');
    $metode = strtolower($p['metode_penarikan'] ?? '');

    $dataPenarikan[] = [
        $i + 1,
        (int) $p['id'],
        keSerial($p['tanggal_pengajuan'] ?? ''),
        $p['nama_lengkap'] ?? '-',
        $p['username'] ?? '-',
        (float) $p['jumlah'],
        ucfirst($metode),
        $metode === 'transfer' ? ($p['nama_pemilik_rekening'] ?? '-') : '-',
        $metode === 'transfer' ? ($p['nomor_rekening'] ?? '-') : '-',
        ucfirst($st),
        keSerial($p['tanggal_diproses'] ?? ''),
        $p['catatan'] ?? '',
    ];
}

$infoPenarikan = tulisTabel(
    $sheet6,
    5,
    [
        'No',
        'ID Pengajuan',
        'Tanggal Pengajuan',
        'Nama Warga',
        'Username',
        'Nominal',
        'Metode',
        'Nama Pemilik Rekening',
        'Nomor Rekening',
        'Status',
        'Tanggal Diproses',
        'Catatan',
    ],
    $dataPenarikan,
    [1 => '0', 2 => $fmtTglJam, 5 => $fmtRp, 10 => $fmtTglJam],
    [0, 1, 2, 6, 8, 9, 10],
    9
);

if (!$infoPenarikan['kosong']) {

    $sheet6->getStyle('L' . $infoPenarikan['awal'] . ':L' . $infoPenarikan['akhir'])
        ->getAlignment()->setWrapText(true);

    tulisTotal(
        $sheet6,
        $infoPenarikan['akhir'] + 1,
        12,
        [
            3 => 'TOTAL DISETUJUI',
            5 => $nominalPenarikan['disetujui'],
        ],
        [5 => $fmtRp]
    );
}

$sheet6->setAutoFilter('A5:L' . $infoPenarikan['akhir']);
aturLebar($sheet6, [7, 14, 20, 26, 18, 18, 14, 26, 22, 14, 20, 38]);
$sheet6->freezePane('A6');
aturCetak($sheet6, 5);

// ========================================
// SHEET 7: MUTASI TABUNGAN
// ========================================

$sheet7 = $spreadsheet->createSheet();
$sheet7->setTitle('Mutasi Tabungan');

$jumlahKolomMutasi = $adaTanggalMutasi ? 7 : 6;

buatKepala(
    $sheet7,
    'MUTASI TABUNGAN WARGA',
    $jumlahKolomMutasi,
    $periode,
    $dicetakInfo,
    '0D9488'
);

$dataMutasi = [];

foreach ($rowsMutasi as $i => $m) {
    $jenis = strtolower($m['jenis_transaksi'] ?? '') === 'keluar'
        ? 'Keluar'
        : 'Masuk';

    if ($adaTanggalMutasi) {
        $dataMutasi[] = [
            $i + 1,
            keSerial($m['tanggal_mutasi'] ?? ''),
            $m['nama_lengkap'] ?? '-',
            $m['username'] ?? '-',
            $jenis,
            (float) $m['jumlah'],
            $m['keterangan'] ?? '',
        ];
    } else {
        $dataMutasi[] = [
            $i + 1,
            $m['nama_lengkap'] ?? '-',
            $m['username'] ?? '-',
            $jenis,
            (float) $m['jumlah'],
            $m['keterangan'] ?? '',
        ];
    }
}

if ($adaTanggalMutasi) {
    $headerMutasi = ['No', 'Tanggal', 'Nama Warga', 'Username', 'Jenis', 'Jumlah', 'Keterangan'];
    $idxLabel = 2;
    $idxJenis = 4;
    $idxJumlah = 5;
    $formatMutasi = [1 => $fmtTglJam, 5 => $fmtRp];
    $tengahMutasi = [0, 1, 4];
    $lebarMutasi = [7, 20, 28, 20, 14, 22, 52];
    $idxKet = 6;
} else {
    $headerMutasi = ['No', 'Nama Warga', 'Username', 'Jenis', 'Jumlah', 'Keterangan'];
    $idxLabel = 1;
    $idxJenis = 3;
    $idxJumlah = 4;
    $formatMutasi = [4 => $fmtRp];
    $tengahMutasi = [0, 3];
    $lebarMutasi = [7, 28, 20, 14, 22, 52];
    $idxKet = 5;
}

$infoMutasi = tulisTabel(
    $sheet7,
    5,
    $headerMutasi,
    $dataMutasi,
    $formatMutasi,
    $tengahMutasi,
    $idxJenis
);

if (!$infoMutasi['kosong']) {

    $hurufKet = kolomHuruf($idxKet + 1);

    $sheet7->getStyle(
        $hurufKet . $infoMutasi['awal'] . ':' . $hurufKet . $infoMutasi['akhir']
    )->getAlignment()->setWrapText(true);

    tulisTotal(
        $sheet7,
        $infoMutasi['akhir'] + 1,
        $jumlahKolomMutasi,
        [$idxLabel => 'TOTAL MASUK', $idxJumlah => $totalMutasiMasuk],
        [$idxJumlah => $fmtRp]
    );

    tulisTotal(
        $sheet7,
        $infoMutasi['akhir'] + 2,
        $jumlahKolomMutasi,
        [$idxLabel => 'TOTAL KELUAR', $idxJumlah => $totalMutasiKeluar],
        [$idxJumlah => $fmtRp]
    );
}

$sheet7->setAutoFilter(
    'A5:' . kolomHuruf($jumlahKolomMutasi) . $infoMutasi['akhir']
);
aturLebar($sheet7, $lebarMutasi);
$sheet7->freezePane('A6');
aturCetak($sheet7, 5);

// ========================================
// DOWNLOAD EXCEL
// ========================================

$spreadsheet->setActiveSheetIndex(0);

$namaFile = 'Laporan_Bank_Sampah_' . date('Ymd_His') . '.xlsx';

if (ob_get_length()) {
    ob_end_clean();
}

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $namaFile . '"');
header('Cache-Control: max-age=0');

$writer = new Xlsx($spreadsheet);
$writer->setIncludeCharts(true);
$writer->save('php://output');

$spreadsheet->disconnectWorksheets();
exit;