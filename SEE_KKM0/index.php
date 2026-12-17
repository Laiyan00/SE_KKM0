<?php
// Gunakan mode return-value agar penanganan error di halaman ini konsisten
// di PHP 8.1+ (yang default-nya melempar mysqli_sql_exception).
mysqli_report(MYSQLI_REPORT_OFF);

require_once __DIR__ . '/koneksi.php';

$menus = [];
$dbError = '';

$sql = "SELECT id_menu, kode_menu, nama_menu, harga, tersedia_ice, tersedia_hot, file_gambar
        FROM menu_kopi
        ORDER BY id_menu ASC";
$result = mysqli_query($conn, $sql);

if ($result === false) {
    $dbError = 'Katalog menu belum dapat dimuat. Pastikan database menu_kkm0 sudah diimpor.';
} else {
    while ($row = mysqli_fetch_assoc($result)) {
        $menus[] = $row;
    }
    mysqli_free_result($result);
}

function formatRupiah($angka): string
{
    return 'Rp ' . number_format((int) $angka, 0, ',', '.');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#3E2723">
    <title>Kantin Kopi Mahasiswa (KKM0) &mdash; Pesan Kopi Favoritmu</title>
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

        <div class="header-actions">
            <nav class="header-nav" aria-label="Navigasi utama">
                <a class="nav-link is-active" href="index.php" aria-current="page">Katalog</a>
                <a class="nav-link" href="pesanan.php">Pesanan</a>
            </nav>

            <button type="button" class="cart-btn" id="openCart" aria-controls="cartPanel" aria-expanded="false">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="9" cy="20" r="1.4"/>
                    <circle cx="18" cy="20" r="1.4"/>
                    <path d="M2.5 3h2.2l2.3 11.2a2 2 0 0 0 2 1.6h8.7a2 2 0 0 0 2-1.6L21 7H6"/>
                </svg>
                <span class="cart-btn-label">Keranjang</span>
                <span class="cart-badge" id="cartCount" aria-label="Jumlah item di keranjang">0</span>
            </button>
        </div>
    </div>
</header>

<main class="page">
    <section class="container catalog-intro">
        <p class="eyebrow">Menu Katalog</p>
        <h1>Kopi favorit anak kampus,<br><span>diseduh pas pesananmu.</span></h1>
        <p class="intro-copy">
            Pilih racikan kopi, tentukan suhu Ice atau Hot, lalu tambahkan catatan khusus.
            Pesananmu langsung diteruskan ke barista KKM0.
        </p>
    </section>

    <section class="container catalog" aria-labelledby="catalogTitle">
        <div class="catalog-head">
            <h2 id="catalogTitle">Daftar Menu</h2>
            <p class="result-count" id="resultCount" aria-live="polite">
                <?= count($menus) ?> menu tersedia
            </p>
        </div>

        <div class="catalog-toolbar">
            <div class="search-field">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="7"/>
                    <path d="m16.5 16.5 4 4"/>
                </svg>
                <label class="sr-only" for="searchInput">Cari menu kopi</label>
                <input
                    type="search"
                    id="searchInput"
                    placeholder="Cari nama atau kode kopi&hellip;"
                    autocomplete="off"
                >
                <button type="button" class="search-clear" id="clearSearch" aria-label="Hapus pencarian" hidden>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true">
                        <path d="M6 6l12 12M18 6 6 18"/>
                    </svg>
                </button>
            </div>

            <div class="filter-bar" id="filterBar" role="group" aria-label="Filter varian suhu">
                <button type="button" class="filter-chip is-active" data-filter="all" aria-pressed="true">Semua</button>
                <button type="button" class="filter-chip" data-filter="ice" aria-pressed="false">Ice</button>
                <button type="button" class="filter-chip" data-filter="hot" aria-pressed="false">Hot</button>
            </div>
        </div>

        <?php if ($dbError !== ''): ?>
            <div class="notice notice-error" role="alert"><?= htmlspecialchars($dbError) ?></div>
        <?php endif; ?>

        <div class="menu-grid" id="menuGrid">
            <?php foreach ($menus as $row): ?>
                <?php
                $idMenu      = (int) $row['id_menu'];
                $namaMenu    = (string) $row['nama_menu'];
                $kodeMenu    = (string) $row['kode_menu'];
                $harga       = (int) $row['harga'];
                $tersediaIce = (int) $row['tersedia_ice'] === 1;
                $tersediaHot = (int) $row['tersedia_hot'] === 1;
                $fileGambar  = trim((string) $row['file_gambar']);
                if ($fileGambar === '') {
                    $fileGambar = 'kkm' . $idMenu . '.jpg';
                }
                $tersedia = $tersediaIce || $tersediaHot;
                ?>
                <article
                    class="menu-card"
                    data-id="<?= $idMenu ?>"
                    data-kode="<?= htmlspecialchars($kodeMenu, ENT_QUOTES, 'UTF-8') ?>"
                    data-nama="<?= htmlspecialchars($namaMenu, ENT_QUOTES, 'UTF-8') ?>"
                    data-harga="<?= $harga ?>"
                    data-ice="<?= $tersediaIce ? '1' : '0' ?>"
                    data-hot="<?= $tersediaHot ? '1' : '0' ?>"
                >
                    <div class="menu-media">
                        <img
                            src="img/<?= htmlspecialchars($fileGambar, ENT_QUOTES, 'UTF-8') ?>"
                            alt="<?= htmlspecialchars($namaMenu, ENT_QUOTES, 'UTF-8') ?>"
                            loading="lazy"
                            onerror="this.onerror=null; this.src='img/kkm1.jpg';"
                        >
                        <span class="menu-code"><?= htmlspecialchars($kodeMenu) ?></span>
                    </div>

                    <div class="menu-body">
                        <div class="menu-title-row">
                            <h3 class="menu-name"><?= htmlspecialchars($namaMenu) ?></h3>
                            <p class="menu-price"><?= formatRupiah($harga) ?></p>
                        </div>

                        <?php if ($tersedia): ?>
                            <div class="variant-group" role="group" aria-label="Pilih varian suhu untuk <?= htmlspecialchars($namaMenu, ENT_QUOTES, 'UTF-8') ?>">
                                <?php if ($tersediaIce): ?>
                                    <button type="button" class="variant-btn is-active" data-suhu="Ice" aria-pressed="true">Ice</button>
                                <?php endif; ?>
                                <?php if ($tersediaHot): ?>
                                    <button type="button" class="variant-btn<?= $tersediaIce ? '' : ' is-active' ?>" data-suhu="Hot" aria-pressed="<?= $tersediaIce ? 'false' : 'true' ?>">Hot</button>
                                <?php endif; ?>
                            </div>

                            <label class="note-field">
                                <span class="sr-only">Catatan pesanan untuk <?= htmlspecialchars($namaMenu, ENT_QUOTES, 'UTF-8') ?></span>
                                <input
                                    type="text"
                                    class="note-input"
                                    maxlength="80"
                                    placeholder="Catatan (mis. less sugar, normal ice)"
                                    autocomplete="off"
                                >
                            </label>

                            <button type="button" class="add-btn">Tambah ke Keranjang</button>
                        <?php else: ?>
                            <p class="not-available">Sedang tidak tersedia</p>
                            <button type="button" class="add-btn" disabled>Tambah ke Keranjang</button>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <div class="empty-state" id="noResults" hidden>
            <span class="empty-icon" aria-hidden="true">&#9749;</span>
            <h3>Menu tidak ditemukan</h3>
            <p>Coba kata kunci lain (mis. &ldquo;latte&rdquo; atau kode &ldquo;KKM-03&rdquo;) atau ganti filter varian.</p>
        </div>

        <?php if (!$dbError && !$menus): ?>
            <div class="empty-state">
                <span class="empty-icon" aria-hidden="true">&#9749;</span>
                <h3>Belum ada menu</h3>
                <p>Tambahkan data menu ke tabel <code>menu_kopi</code> untuk mulai berjualan.</p>
            </div>
        <?php endif; ?>
    </section>
</main>

<footer class="site-footer">
    <div class="container footer-inner">
        <p><strong>Kantin Kopi Mahasiswa (KKM0)</strong> &middot; Kopi terjangkau, rasa juara.</p>
        <p class="footer-note">Pesanan diproses pada jam operasional kantin. &middot; <a class="footer-link" href="pesanan.php">Daftar pesanan masuk</a></p>
    </div>
</footer>

<div class="overlay" id="overlay" aria-hidden="true"></div>

<aside class="cart-panel" id="cartPanel" role="dialog" aria-modal="true" aria-labelledby="cartTitle" aria-hidden="true">
    <div class="cart-head">
        <div>
            <p class="eyebrow">Pesananmu</p>
            <h2 id="cartTitle">Keranjang Belanja</h2>
        </div>
        <button type="button" class="icon-btn" id="closeCart" aria-label="Tutup keranjang">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true">
                <path d="M6 6l12 12M18 6 6 18"/>
            </svg>
        </button>
    </div>

    <div class="cart-scroll">
        <div class="cart-empty" id="cartEmpty">
            <span class="empty-icon" aria-hidden="true">&#128717;</span>
            <h3>Keranjang masih kosong</h3>
            <p>Pilih menu kopi favoritmu, lalu tekan <strong>Tambah ke Keranjang</strong>.</p>
        </div>

        <ul class="cart-list" id="cartList" aria-label="Item di keranjang"></ul>

        <form class="checkout-form" id="checkoutForm" novalidate hidden>
            <h3 class="form-title">Data Pemesan</h3>

            <div class="field">
                <label for="namaPemesan">Nama pemesan <span class="req">*</span></label>
                <input type="text" id="namaPemesan" name="nama_pemesan" maxlength="100" placeholder="Nama lengkap" autocomplete="name">
                <span class="field-error" data-error-for="namaPemesan"></span>
            </div>

            <div class="field">
                <label for="noWa">Nomor WhatsApp <span class="req">*</span></label>
                <input type="tel" id="noWa" name="no_wa" maxlength="20" placeholder="08xxxxxxxxxx" inputmode="tel" autocomplete="tel">
                <span class="field-error" data-error-for="noWa"></span>
            </div>

            <fieldset class="field choice-field">
                <legend>Tipe pesanan <span class="req">*</span></legend>
                <div class="choice-group">
                    <label class="choice">
                        <input type="radio" name="tipe_pesanan" value="Dine-in" checked>
                        <span>Dine-in</span>
                    </label>
                    <label class="choice">
                        <input type="radio" name="tipe_pesanan" value="Take Away">
                        <span>Take Away</span>
                    </label>
                </div>
            </fieldset>

            <div class="field" id="mejaField">
                <label for="noMeja">Nomor meja <span class="req">*</span></label>
                <input type="text" id="noMeja" name="no_meja" maxlength="10" placeholder="Contoh: A12" autocomplete="off">
                <span class="field-error" data-error-for="noMeja"></span>
            </div>

            <fieldset class="field choice-field">
                <legend>Metode bayar <span class="req">*</span></legend>
                <div class="choice-group">
                    <label class="choice">
                        <input type="radio" name="metode_bayar" value="Tunai" checked>
                        <span>Tunai</span>
                    </label>
                    <label class="choice">
                        <input type="radio" name="metode_bayar" value="QRIS">
                        <span>QRIS</span>
                    </label>
                </div>
            </fieldset>

            <p class="form-error" id="checkoutError" role="alert" hidden></p>
        </form>
    </div>

    <div class="cart-footer">
        <div class="cart-total-row">
            <div>
                <span class="cart-total-label">Total</span>
                <span class="cart-total-items" id="cartTotalItems">0 item</span>
            </div>
            <strong id="cartTotal">Rp 0</strong>
        </div>
        <button type="submit" class="btn-primary btn-block" id="submitOrder" form="checkoutForm" disabled>
            Pesan Sekarang
        </button>
    </div>
</aside>

<div class="modal" id="receiptModal" hidden>
    <div class="modal-backdrop" data-close-receipt></div>
    <div class="receipt-card" role="dialog" aria-modal="true" aria-labelledby="receiptTitle" tabindex="-1">
        <div class="receipt-head">
            <span class="receipt-check" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m5 12.5 4.5 4.5L19 7"/>
                </svg>
            </span>
            <p class="eyebrow">Pesanan diterima</p>
            <h2 id="receiptTitle">Struk Konfirmasi</h2>
            <p class="receipt-sub">Tunjukkan struk ini ke kasir KKM0.</p>
        </div>

        <div class="receipt-body" id="receiptBody"></div>

        <button type="button" class="btn-primary btn-block" id="receiptDone">Selesai</button>
    </div>
</div>

<div class="toast-stack" id="toastStack" role="status" aria-live="polite"></div>

<script src="js/script.js" defer></script>
</body>
</html>
