<?php
/**
 * proses_pesan.php
 * Memproses checkout Kantin Kopi Mahasiswa (KKM0) secara atomik.
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, max-age=0');

date_default_timezone_set('Asia/Jakarta');

// Gunakan mode return-value agar setiap kegagalan query bisa diubah menjadi
// respons JSON yang jelas, bukan exception yang tidak tertangani.
mysqli_report(MYSQLI_REPORT_OFF);

require_once __DIR__ . '/koneksi.php';

/**
 * Kirim respons JSON lalu hentikan eksekusi.
 */
function respond(int $httpCode, array $payload): void
{
    http_response_code($httpCode);
    echo json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

/**
 * Kirim respons error terstruktur.
 */
function fail(string $message, int $httpCode = 422, array $extra = []): void
{
    respond($httpCode, array_merge([
        'status'  => 'error',
        'message' => $message,
    ], $extra));
}

/**
 * Ambil nilai teks dari payload. Nilai non-skalar (array/object) dianggap
 * kosong supaya tidak memunculkan peringatan "Array to string conversion"
 * yang bisa merusak body JSON.
 */
function scalarString($value): string
{
    return is_scalar($value) ? trim((string) $value) : '';
}

/**
 * Siapkan statement atau lempar exception dengan pesan jelas.
 */
function prepareOrFail(mysqli $conn, string $sql): mysqli_stmt
{
    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt === false) {
        throw new RuntimeException('Prepare statement gagal: ' . mysqli_error($conn));
    }
    return $stmt;
}

/* -------------------------------------------------------------------------
   1. Validasi metode & payload
   ------------------------------------------------------------------------- */

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    fail('Metode tidak diizinkan. Gunakan POST.', 405);
}

$raw = file_get_contents('php://input');
if ($raw === false || trim($raw) === '') {
    fail('Body permintaan kosong. Kirim data pesanan dalam format JSON.', 400);
}

if (strlen($raw) > 1048576) {
    fail('Ukuran data pesanan terlalu besar.', 413);
}

$data = json_decode($raw, true);
if (!is_array($data) || json_last_error() !== JSON_ERROR_NONE) {
    fail('Format JSON tidak valid.', 400);
}

$namaPemesan = scalarString($data['nama_pemesan'] ?? '');
$noWaRaw     = scalarString($data['no_wa'] ?? '');
$tipePesanan = scalarString($data['tipe_pesanan'] ?? '');
$noMeja      = scalarString($data['no_meja'] ?? '');
$metodeBayar = scalarString($data['metode_bayar'] ?? '');
$items       = $data['items'] ?? [];

$errors = [];

if ($namaPemesan === '') {
    $errors['nama_pemesan'] = 'Nama pemesan wajib diisi.';
} elseif (mb_strlen($namaPemesan) < 2) {
    $errors['nama_pemesan'] = 'Nama pemesan minimal 2 karakter.';
} elseif (mb_strlen($namaPemesan) > 100) {
    $errors['nama_pemesan'] = 'Nama pemesan maksimal 100 karakter.';
}

$noWaDigits = preg_replace('/\D+/', '', $noWaRaw) ?? '';
if ($noWaDigits === '') {
    $errors['no_wa'] = 'Nomor WhatsApp wajib diisi.';
} elseif (strlen($noWaDigits) < 9 || strlen($noWaDigits) > 15) {
    $errors['no_wa'] = 'Nomor WhatsApp harus terdiri dari 9–15 digit angka.';
}

if (!in_array($tipePesanan, ['Dine-in', 'Take Away'], true)) {
    $errors['tipe_pesanan'] = 'Tipe pesanan harus "Dine-in" atau "Take Away".';
}

if ($tipePesanan === 'Dine-in') {
    if ($noMeja === '') {
        $errors['no_meja'] = 'Nomor meja wajib diisi untuk pesanan Dine-in.';
    } elseif (!preg_match('/^[A-Za-z0-9-]{1,10}$/', $noMeja)) {
        $errors['no_meja'] = 'Nomor meja maksimal 10 karakter (huruf, angka, atau tanda hubung).';
    }
} else {
    $noMeja = '';
}

if (!in_array($metodeBayar, ['Tunai', 'QRIS'], true)) {
    $errors['metode_bayar'] = 'Metode bayar harus "Tunai" atau "QRIS".';
}

if (!is_array($items) || count($items) === 0) {
    $errors['items'] = 'Keranjang tidak boleh kosong.';
} elseif (count($items) > 50) {
    $errors['items'] = 'Maksimal 50 baris item per pesanan.';
}

if ($errors !== []) {
    fail('Data pesanan belum lengkap atau tidak valid.', 422, ['errors' => $errors]);
}

/* -------------------------------------------------------------------------
   2. Normalisasi item keranjang
   ------------------------------------------------------------------------- */

$items = array_values($items); // pastikan indeks 0..n-1 agar pesan error konsisten

$cleanItems = [];
$menuIds    = [];

foreach ($items as $index => $item) {
    if (!is_array($item)) {
        fail('Item pesanan ke-' . ($index + 1) . ' tidak valid.', 422);
    }

    $idMenu = filter_var(
        $item['id_menu'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
    if ($idMenu === false) {
        fail('ID menu pada item ke-' . ($index + 1) . ' tidak valid.', 422);
    }

    $varianSuhu = scalarString($item['varian_suhu'] ?? '');
    if (!in_array($varianSuhu, ['Ice', 'Hot'], true)) {
        fail('Varian suhu pada item ke-' . ($index + 1) . ' harus Ice atau Hot.', 422);
    }

    $jumlah = filter_var(
        $item['jumlah'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => 99]]
    );
    if ($jumlah === false) {
        fail('Jumlah porsi pada item ke-' . ($index + 1) . ' harus 1–99.', 422);
    }

    $catatan = scalarString($item['catatan'] ?? '');
    if (mb_strlen($catatan) > 80) {
        $catatan = mb_substr($catatan, 0, 80);
    }

    $cleanItems[] = [
        'id_menu'    => (int) $idMenu,
        'varian_suhu' => $varianSuhu,
        'catatan'    => $catatan,
        'jumlah'     => (int) $jumlah,
    ];

    $menuIds[(int) $idMenu] = true;
}

if ($cleanItems === []) {
    fail('Keranjang tidak boleh kosong.', 422);
}

/* -------------------------------------------------------------------------
   3. Ambil data menu asli (harga & ketersediaan dari database)
   ------------------------------------------------------------------------- */

$ids         = array_keys($menuIds);
$placeholders = implode(',', array_fill(0, count($ids), '?'));
$types        = str_repeat('i', count($ids));

$sqlMenu = "SELECT id_menu, kode_menu, nama_menu, harga, tersedia_ice, tersedia_hot
            FROM menu_kopi
            WHERE id_menu IN ($placeholders)";

$stmtMenu = mysqli_prepare($conn, $sqlMenu);
if ($stmtMenu === false) {
    // Jangan biarkan exception keluar sebagai fatal error HTML: kirim JSON.
    fail('Gagal menyiapkan query data menu.', 500);
}
mysqli_stmt_bind_param($stmtMenu, $types, ...$ids);

if (!mysqli_stmt_execute($stmtMenu)) {
    fail('Gagal membaca data menu dari database.', 500);
}

$resultMenu = mysqli_stmt_get_result($stmtMenu);
if ($resultMenu === false) {
    fail('Gagal mengambil hasil data menu.', 500);
}

$menuMap = [];
while ($row = mysqli_fetch_assoc($resultMenu)) {
    $menuMap[(int) $row['id_menu']] = $row;
}
mysqli_stmt_close($stmtMenu);

if (count($menuMap) !== count($ids)) {
    fail('Ada menu yang tidak ditemukan di database. Muat ulang halaman.', 422);
}

$totalHarga = 0;
$detailItems = [];

foreach ($cleanItems as $item) {
    $menu = $menuMap[$item['id_menu']];
    $namaMenu = (string) $menu['nama_menu'];

    if ($item['varian_suhu'] === 'Ice' && (int) $menu['tersedia_ice'] !== 1) {
        fail($namaMenu . ' tidak tersedia dalam varian Ice.', 422);
    }
    if ($item['varian_suhu'] === 'Hot' && (int) $menu['tersedia_hot'] !== 1) {
        fail($namaMenu . ' tidak tersedia dalam varian Hot.', 422);
    }

    $harga       = (int) $menu['harga'];
    $subtotal    = $harga * $item['jumlah'];
    $totalHarga += $subtotal;

    $detailItems[] = [
        'id_menu'    => (int) $menu['id_menu'],
        'nama_menu'  => $namaMenu,
        'varian_suhu' => $item['varian_suhu'],
        'catatan'    => $item['catatan'],
        'jumlah'     => $item['jumlah'],
        'harga_satuan' => $harga,
        'subtotal'   => $subtotal,
    ];
}

if ($totalHarga <= 0) {
    fail('Total pesanan tidak valid.', 422);
}

/* -------------------------------------------------------------------------
   4. Simpan pesanan secara atomik
   ------------------------------------------------------------------------- */

$idPesanan   = 0;
$kodePesanan = '';
$waktu       = date('Y-m-d H:i:s');
$tanggal     = substr($waktu, 0, 10);
$besok       = date('Y-m-d', strtotime($tanggal . ' +1 day'));
$prefixKode  = 'KKM-' . str_replace('-', '', $tanggal) . '-';

if (!mysqli_begin_transaction($conn)) {
    fail('Transaksi database tidak dapat dimulai.', 500);
}

try {
    // Hitung pesanan hari ini sebagai dasar nomor urut.
    $sqlCount = "SELECT COUNT(*) AS jumlah FROM pesanan
                 WHERE tanggal_pesan >= ? AND tanggal_pesan < ?";
    $stmtCount = prepareOrFail($conn, $sqlCount);
    mysqli_stmt_bind_param($stmtCount, 'ss', $tanggal, $besok);
    if (!mysqli_stmt_execute($stmtCount)) {
        throw new RuntimeException('Gagal menghitung pesanan hari ini: ' . mysqli_error($conn));
    }
    $resultCount = mysqli_stmt_get_result($stmtCount);
    $rowCount = $resultCount ? mysqli_fetch_assoc($resultCount) : null;
    $urutan = ((int) ($rowCount['jumlah'] ?? 0)) + 1;
    mysqli_stmt_close($stmtCount);

    $sqlInsertHeader = "INSERT INTO pesanan
        (kode_pesanan, nama_pemesan, no_wa, tipe_pesanan, no_meja, metode_bayar, total_harga, status_pesanan, tanggal_pesan)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'Menunggu', ?)";

    $stmtHeader = prepareOrFail($conn, $sqlInsertHeader);
    $noMejaValue = $noMeja !== '' ? $noMeja : null;

    // Ulangi nomor urut bila terjadi benturan kode (race condition).
    $saved = false;
    for ($attempt = 1; $attempt <= 20; $attempt++) {
        $kodePesanan = $prefixKode . str_pad((string) $urutan, 3, '0', STR_PAD_LEFT);

        mysqli_stmt_bind_param(
            $stmtHeader,
            'ssssssis',
            $kodePesanan,
            $namaPemesan,
            $noWaDigits,
            $tipePesanan,
            $noMejaValue,
            $metodeBayar,
            $totalHarga,
            $waktu
        );

        if (mysqli_stmt_execute($stmtHeader)) {
            $idPesanan = (int) mysqli_insert_id($conn);
            $saved = true;
            break;
        }

        if (mysqli_errno($conn) === 1062) { // duplicate key
            $urutan++;
            continue;
        }

        throw new RuntimeException('Gagal menyimpan header pesanan: ' . mysqli_error($conn));
    }

    if (!$saved || $idPesanan <= 0) {
        throw new RuntimeException('Gagal membuat kode pesanan unik.');
    }
    mysqli_stmt_close($stmtHeader);

    $sqlInsertDetail = "INSERT INTO detail_pesanan
        (id_pesanan, id_menu, varian_suhu, catatan, jumlah, subtotal)
        VALUES (?, ?, ?, ?, ?, ?)";
    $stmtDetail = prepareOrFail($conn, $sqlInsertDetail);

    foreach ($detailItems as $detail) {
        $catatanValue = $detail['catatan'] !== '' ? $detail['catatan'] : null;
        $idMenu       = $detail['id_menu'];
        $varianSuhu   = $detail['varian_suhu'];
        $jumlah       = $detail['jumlah'];
        $subtotal     = $detail['subtotal'];

        mysqli_stmt_bind_param(
            $stmtDetail,
            'iissii',
            $idPesanan,
            $idMenu,
            $varianSuhu,
            $catatanValue,
            $jumlah,
            $subtotal
        );

        if (!mysqli_stmt_execute($stmtDetail)) {
            throw new RuntimeException('Gagal menyimpan detail pesanan: ' . mysqli_error($conn));
        }
    }
    mysqli_stmt_close($stmtDetail);

    if (!mysqli_commit($conn)) {
        throw new RuntimeException('Commit transaksi gagal: ' . mysqli_error($conn));
    }

    respond(200, [
        'status'       => 'success',
        'message'      => 'Pesanan berhasil dibuat.',
        'kode_pesanan' => $kodePesanan,
        'ringkasan'    => [
            'kode_pesanan'   => $kodePesanan,
            'nama_pemesan'   => $namaPemesan,
            'no_wa'          => $noWaDigits,
            'tipe_pesanan'   => $tipePesanan,
            'no_meja'        => $tipePesanan === 'Dine-in' ? $noMeja : null,
            'metode_bayar'   => $metodeBayar,
            'total_harga'    => $totalHarga,
            'status_pesanan' => 'Menunggu',
            'waktu'          => $waktu,
            'items'          => $detailItems,
        ],
    ]);
} catch (Throwable $exception) {
    mysqli_rollback($conn);
    error_log('[KKM0] Checkout gagal: ' . $exception->getMessage());

    fail('Pesanan gagal diproses. Silakan coba lagi beberapa saat lagi.', 500);
}
