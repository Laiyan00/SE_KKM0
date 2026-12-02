<?php
// Mode return-value agar kegagalan query bisa ditampilkan sebagai pesan biasa
// di PHP 8.1+ (default-nya melempar mysqli_sql_exception).
mysqli_report(MYSQLI_REPORT_OFF);

require_once __DIR__ . '/koneksi.php';

date_default_timezone_set('Asia/Jakarta');

/**
 * Halaman ini hanya membaca data, jadi semua query memakai prepared statement
 * dengan nilai yang berasal dari database itu sendiri (bukan dari permintaan).
 */
$pesanan = [];
$dbError = '';

$sqlPesanan = "SELECT id_pesanan, kode_pesanan, nama_pemesan, no_wa, tipe_pesanan, no_meja,
                      metode_bayar, total_harga, status_pesanan, tanggal_pesan
               FROM pesanan
               ORDER BY tanggal_pesan DESC, id_pesanan DESC";

$resultPesanan = mysqli_query($conn, $sqlPesanan);

if ($resultPesanan === false) {
    $dbError = 'Daftar pesanan belum dapat dimuat. Pastikan tabel pesanan sudah ada di database menu_kkm0.';
} else {
    while ($row = mysqli_fetch_assoc($resultPesanan)) {
        $row['items'] = [];
        $pesanan[(int) $row['id_pesanan']] = $row;
    }
    mysqli_free_result($resultPesanan);
}

if ($pesanan !== []) {
    $ids          = array_keys($pesanan);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $types        = str_repeat('i', count($ids));

    $sqlDetail = "SELECT d.id_pesanan, d.varian_suhu, d.catatan, d.jumlah, d.subtotal,
                         m.kode_menu, m.nama_menu
                  FROM detail_pesanan d
                  INNER JOIN menu_kopi m ON m.id_menu = d.id_menu
                  WHERE d.id_pesanan IN ($placeholders)
                  ORDER BY d.id_detail ASC";

    $stmtDetail = mysqli_prepare($conn, $sqlDetail);

    if ($stmtDetail === false) {
        $dbError = 'Detail item pesanan belum dapat dimuat.';
    } else {
        mysqli_stmt_bind_param($stmtDetail, $types, ...$ids);

        if (mysqli_stmt_execute($stmtDetail)) {
            $resultDetail = mysqli_stmt_get_result($stmtDetail);

            if ($resultDetail !== false) {
                while ($detail = mysqli_fetch_assoc($resultDetail)) {
                    $idPesanan = (int) $detail['id_pesanan'];
                    if (isset($pesanan[$idPesanan])) {
                        $pesanan[$idPesanan]['items'][] = $detail;
                    }
                }
            }
        } else {
            $dbError = 'Detail item pesanan belum dapat dimuat.';
        }

        mysqli_stmt_close($stmtDetail);
    }
}

function formatRupiah($angka): string
{
    return 'Rp ' . number_format((int) $angka, 0, ',', '.');
}

function formatWaktuPesan(?string $tanggal): string
{
    if ($tanggal === null || $tanggal === '') {
        return '-';
    }

    $timestamp = strtotime($tanggal);
    if ($timestamp === false) {
        return $tanggal;
    }

    $bulan = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
        7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    return date('d', $timestamp) . ' ' . $bulan[(int) date('n', $timestamp)] . ' ' . date('Y', $timestamp)
        . ' &middot; ' . date('H:i', $timestamp) . ' WIB';
}

function kelasStatus(?string $status): string
{
    $slug = strtolower(str_replace(' ', '-', (string) $status));

    return in_array($slug, ['menunggu', 'diproses', 'selesai', 'dibatalkan'], true)
        ? 'is-' . $slug
        : 'is-menunggu';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#3E2723">
    <meta name="robots" content="noindex, nofollow">
    <title>Daftar Pesanan Masuk &mdash; KKM0</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600;9..144,700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css">
</head>
<body>

<header class="site-header">
    <div class="container header-inner">
        <a class="brand" href="index.php" aria-label="Kantin Kopi Mahasiswa KKM0 - halaman utama">
            <span class="brand-mark" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4 8h12v5a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5V8Z"/>
                    <path d="M16 9h2.5a2.5 2.5 0 0 1 0 5H16"/>
                    <path d="M7 3v2M10.5 2v3M14 3v2"/>
                </svg>
            </span>
            <span class="brand-text">
                <strong>Kantin Kopi Mahasiswa</strong>
                <small>KKM0 &middot; Racikan anak kampus</small>
            </span>
        </a>

        <a class="back-link" href="index.php">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M15 5l-7 7 7 7"/>
            </svg>
            <span>Katalog Menu</span>
        </a>
    </div>
</header>

<main class="orders-page">
    <section class="container orders-intro">
        <p class="eyebrow">Untuk Barista &amp; Kasir</p>
        <h1>Daftar Pesanan Masuk</h1>
        <p>
            <?php if ($dbError === ''): ?>
                <?= count($pesanan) ?> pesanan tercatat, yang terbaru di atas.
                Muat ulang halaman ini untuk melihat pesanan baru.
            <?php else: ?>
                Pesanan yang masuk lewat katalog akan tampil di sini.
            <?php endif; ?>
        </p>
    </section>

    <section class="container" aria-labelledby="daftarTitle">
        <h2 class="sr-only" id="daftarTitle">Daftar pesanan</h2>

        <?php if ($dbError !== ''): ?>
            <div class="notice notice-error" role="alert"><?= htmlspecialchars($dbError) ?></div>
        <?php endif; ?>

        <?php if ($dbError === '' && !$pesanan): ?>
            <div class="empty-state">
                <span class="empty-icon" aria-hidden="true">&#9749;</span>
                <h3>Belum ada pesanan</h3>
                <p>Pesanan yang dikirim dari halaman katalog akan muncul di sini lengkap dengan detail itemnya.</p>
            </div>
        <?php endif; ?>

        <div class="orders-list">
            <?php foreach ($pesanan as $row): ?>
                <?php
                $jumlahItem = 0;
                foreach ($row['items'] as $item) {
                    $jumlahItem += (int) $item['jumlah'];
                }
                ?>
                <article class="order-card">
                    <div class="order-top">
                        <div>
                            <p class="order-code"><?= htmlspecialchars((string) $row['kode_pesanan']) ?></p>
                            <p class="order-time"><?= formatWaktuPesan($row['tanggal_pesan']) ?></p>
                        </div>
                        <span class="order-status <?= kelasStatus($row['status_pesanan']) ?>">
                            <?= htmlspecialchars((string) $row['status_pesanan']) ?>
                        </span>
                    </div>

                    <dl class="order-meta">
                        <div>
                            <dt>Pemesan</dt>
                            <dd><?= htmlspecialchars((string) $row['nama_pemesan']) ?></dd>
                        </div>
                        <div>
                            <dt>WhatsApp</dt>
                            <dd><?= htmlspecialchars((string) $row['no_wa']) ?></dd>
                        </div>
                        <div>
                            <dt>Tipe</dt>
                            <dd>
                                <?= htmlspecialchars((string) $row['tipe_pesanan']) ?>
                                <?php if ($row['tipe_pesanan'] === 'Dine-in' && $row['no_meja'] !== null && $row['no_meja'] !== ''): ?>
                                    &middot; Meja <?= htmlspecialchars((string) $row['no_meja']) ?>
                                <?php endif; ?>
                            </dd>
                        </div>
                        <div>
                            <dt>Pembayaran</dt>
                            <dd><?= htmlspecialchars((string) $row['metode_bayar']) ?></dd>
                        </div>
                    </dl>

                    <?php if ($row['items']): ?>
                        <div class="order-items-wrap">
                            <table class="order-items">
                                <thead>
                                    <tr>
                                        <th scope="col">Menu</th>
                                        <th scope="col">Suhu</th>
                                        <th scope="col" class="num">Qty</th>
                                        <th scope="col" class="num">Subtotal</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($row['items'] as $item): ?>
                                        <tr>
                                            <td>
                                                <span class="order-item-name"><?= htmlspecialchars((string) $item['nama_menu']) ?></span>
                                                <span class="order-item-code"><?= htmlspecialchars((string) $item['kode_menu']) ?></span>
                                                <?php if ($item['catatan'] !== null && $item['catatan'] !== ''): ?>
                                                    <span class="order-item-note">&ldquo;<?= htmlspecialchars((string) $item['catatan']) ?>&rdquo;</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><span class="chip"><?= htmlspecialchars((string) $item['varian_suhu']) ?></span></td>
                                            <td class="num"><?= (int) $item['jumlah'] ?></td>
                                            <td class="num"><?= formatRupiah($item['subtotal']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="order-note">Detail item untuk pesanan ini tidak ditemukan.</p>
                    <?php endif; ?>

                    <div class="order-foot">
                        <span><?= $jumlahItem ?> porsi &middot; <?= count($row['items']) ?> baris item</span>
                        <strong class="order-total"><?= formatRupiah($row['total_harga']) ?></strong>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>
</main>

<footer class="site-footer">
    <div class="container footer-inner">
        <p><strong>Kantin Kopi Mahasiswa (KKM0)</strong> &middot; Daftar pesanan internal.</p>
        <p class="footer-note">Halaman ini menampilkan data pemesan; jangan dibagikan ke luar.</p>
    </div>
</footer>

</body>
</html>
