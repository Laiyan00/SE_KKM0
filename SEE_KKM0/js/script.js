/* ==========================================================================
   Kantin Kopi Mahasiswa (KKM0) — script.js
   Logika katalog, keranjang, checkout, dan struk konfirmasi.
   ========================================================================== */

(function () {
    "use strict";

    /* ---------------------------------------------------------------
       State
       --------------------------------------------------------------- */

    /** @type {Array<{id_menu:number,nama:string,kode:string,harga:number,varian_suhu:string,catatan:string,jumlah:number}>} */
    const cart = [];
    let lastFocusedElement = null;
    let isSubmitting = false;

    const MAX_QTY = 99;

    /* ---------------------------------------------------------------
       Elemen
       --------------------------------------------------------------- */

    const el = (id) => document.getElementById(id);

    const menuGrid = el("menuGrid");
    const searchInput = el("searchInput");
    const clearSearch = el("clearSearch");
    const resultCount = el("resultCount");
    const noResults = el("noResults");
    const filterBar = el("filterBar");

    let activeFilter = "all";

    const openCartBtn = el("openCart");
    const closeCartBtn = el("closeCart");
    const overlay = el("overlay");
    const cartPanel = el("cartPanel");
    const cartList = el("cartList");
    const cartEmpty = el("cartEmpty");
    const cartCount = el("cartCount");
    const cartTotal = el("cartTotal");
    const cartTotalItems = el("cartTotalItems");
    const submitOrder = el("submitOrder");

    const checkoutForm = el("checkoutForm");
    const namaPemesan = el("namaPemesan");
    const noWa = el("noWa");
    const noMeja = el("noMeja");
    const mejaField = el("mejaField");
    const checkoutError = el("checkoutError");
    const tipePesananInputs = document.querySelectorAll('input[name="tipe_pesanan"]');
    const metodeBayarInputs = document.querySelectorAll('input[name="metode_bayar"]');

    const receiptModal = el("receiptModal");
    const receiptBody = el("receiptBody");
    const receiptDone = el("receiptDone");

    const toastStack = el("toastStack");
    const menuCards = Array.from(document.querySelectorAll(".menu-card"));

    /* ---------------------------------------------------------------
       Utilitas
       --------------------------------------------------------------- */

    const formatRupiah = (value) => "Rp " + Number(value || 0).toLocaleString("id-ID");

    const escapeHtml = (value) =>
        String(value == null ? "" : value).replace(/[&<>"']/g, (char) => {
            return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[char];
        });

    const normalizeNote = (value) => String(value || "").trim().replace(/\s+/g, " ");

    const cartKey = (item) =>
        item.id_menu + "|" + item.varian_suhu + "|" + item.catatan.toLowerCase();

    const totalQuantity = () => cart.reduce((sum, item) => sum + item.jumlah, 0);

    const totalPrice = () => cart.reduce((sum, item) => sum + item.harga * item.jumlah, 0);

    const selectedValue = (inputs) => {
        for (const input of inputs) {
            if (input.checked) return input.value;
        }
        return "";
    };

    function showToast(message, type) {
        if (!toastStack) return;

        const toast = document.createElement("div");
        toast.className = "toast" + (type === "error" ? " is-error" : "");
        toast.innerHTML =
            (type === "error"
                ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16.5v.01"/></svg>'
                : '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7"/></svg>') +
            "<span>" + escapeHtml(message) + "</span>";

        toastStack.appendChild(toast);

        window.setTimeout(() => {
            toast.classList.add("is-leaving");
            window.setTimeout(() => toast.remove(), 260);
        }, 2600);
    }

    function bumpBadge() {
        if (!cartCount) return;
        cartCount.classList.remove("bump");
        void cartCount.offsetWidth;
        cartCount.classList.add("bump");
    }

    /* ---------------------------------------------------------------
       Pencarian menu
       --------------------------------------------------------------- */

    /** Cocokkan kartu dengan filter varian suhu yang sedang aktif. */
    function matchesFilter(card, filter) {
        if (filter === "ice") return card.dataset.ice === "1";
        if (filter === "hot") return card.dataset.hot === "1";
        return true;
    }

    function filterMenus() {
        if (!searchInput) return;

        const term = searchInput.value.trim().toLowerCase();
        let visible = 0;

        menuCards.forEach((card) => {
            const haystack = (
                (card.dataset.nama || "") + " " + (card.dataset.kode || "")
            ).toLowerCase();
            const match =
                haystack.indexOf(term) !== -1 && matchesFilter(card, activeFilter);
            card.hidden = !match;
            if (match) visible += 1;
        });

        if (resultCount) {
            resultCount.textContent =
                term !== "" || activeFilter !== "all"
                    ? visible + " menu ditemukan"
                    : menuCards.length + " menu tersedia";
        }

        if (noResults) {
            noResults.hidden = visible !== 0 || menuCards.length === 0;
        }

        if (clearSearch) {
            clearSearch.hidden = term === "";
        }
    }

    if (searchInput) {
        searchInput.addEventListener("input", filterMenus);
    }

    if (filterBar) {
        filterBar.addEventListener("click", (event) => {
            const chip = event.target.closest(".filter-chip");
            if (!chip) return;

            activeFilter = chip.dataset.filter || "all";

            filterBar.querySelectorAll(".filter-chip").forEach((btn) => {
                const isActive = btn === chip;
                btn.classList.toggle("is-active", isActive);
                btn.setAttribute("aria-pressed", isActive ? "true" : "false");
            });

            filterMenus();
        });
    }

    if (clearSearch) {
        clearSearch.addEventListener("click", () => {
            searchInput.value = "";
            searchInput.focus();
            filterMenus();
        });
    }

    /* ---------------------------------------------------------------
       Varian suhu & tambah ke keranjang
       --------------------------------------------------------------- */

    function activateVariant(button) {
        const group = button.closest(".variant-group");
        if (!group) return;

        group.querySelectorAll(".variant-btn").forEach((btn) => {
            const isActive = btn === button;
            btn.classList.toggle("is-active", isActive);
            btn.setAttribute("aria-pressed", isActive ? "true" : "false");
        });
    }

    function addToCart(card) {
        const variant = card.querySelector(".variant-btn.is-active");
        if (!variant) {
            showToast("Varian suhu untuk menu ini belum tersedia.", "error");
            return;
        }

        const noteInput = card.querySelector(".note-input");
        const item = {
            id_menu: Number(card.dataset.id),
            nama: card.dataset.nama || "",
            kode: card.dataset.kode || "",
            harga: Number(card.dataset.harga || 0),
            varian_suhu: variant.dataset.suhu,
            catatan: normalizeNote(noteInput ? noteInput.value : ""),
            jumlah: 1
        };

        if (!item.id_menu || item.harga <= 0) {
            showToast("Data menu tidak valid. Muat ulang halaman.", "error");
            return;
        }

        const key = cartKey(item);
        const existing = cart.find((row) => cartKey(row) === key);

        if (existing) {
            if (existing.jumlah >= MAX_QTY) {
                showToast("Maksimal " + MAX_QTY + " porsi per item.", "error");
                return;
            }
            existing.jumlah += 1;
        } else {
            cart.push(item);
        }

        if (noteInput) noteInput.value = "";
        renderCart();
        bumpBadge();

        showToast(
            item.nama + " (" + item.varian_suhu + ") masuk keranjang",
            "success"
        );
    }

    if (menuGrid) {
        menuGrid.addEventListener("click", (event) => {
            const variantBtn = event.target.closest(".variant-btn");
            if (variantBtn) {
                activateVariant(variantBtn);
                return;
            }

            const addBtn = event.target.closest(".add-btn");
            if (addBtn) {
                const card = addBtn.closest(".menu-card");
                if (card) addToCart(card);
            }
        });

        menuGrid.addEventListener("keydown", (event) => {
            const noteInput = event.target.closest(".note-input");
            if (noteInput && event.key === "Enter") {
                event.preventDefault();
                const card = noteInput.closest(".menu-card");
                if (card) addToCart(card);
            }
        });
    }

    /* ---------------------------------------------------------------
       Render keranjang
       --------------------------------------------------------------- */

    function cartItemTemplate(item, index) {
        const subtotal = item.harga * item.jumlah;
        const note = item.catatan
            ? '<span class="cart-note">&ldquo;' + escapeHtml(item.catatan) + '&rdquo;</span>'
            : "";

        return (
            '<li class="cart-item" data-index="' + index + '">' +
                '<div class="cart-item-top">' +
                    "<div>" +
                        '<p class="cart-item-name">' + escapeHtml(item.nama) + "</p>" +
                        '<p class="cart-item-meta">' +
                            '<span class="chip">' + escapeHtml(item.varian_suhu) + "</span>" +
                            note +
                        "</p>" +
                    "</div>" +
                    '<button type="button" class="icon-btn" data-action="remove" aria-label="Hapus ' + escapeHtml(item.nama) + ' dari keranjang">' +
                        '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M9 7V5h6v2M7 7l1 13h8l1-13"/></svg>' +
                    "</button>" +
                "</div>" +
                '<div class="cart-item-bottom">' +
                    '<span class="cart-item-price">' + formatRupiah(item.harga) + " / porsi</span>" +
                    '<div class="qty">' +
                        '<button type="button" data-action="decrease" aria-label="Kurangi porsi ' + escapeHtml(item.nama) + '"' + (item.jumlah <= 1 ? " disabled" : "") + ">&minus;</button>" +
                        "<span>" + item.jumlah + "</span>" +
                        '<button type="button" data-action="increase" aria-label="Tambah porsi ' + escapeHtml(item.nama) + '"' + (item.jumlah >= MAX_QTY ? " disabled" : "") + ">+</button>" +
                    "</div>" +
                    '<strong class="cart-item-subtotal">' + formatRupiah(subtotal) + "</strong>" +
                "</div>" +
            "</li>"
        );
    }

    function renderCart() {
        if (!cartList) return;

        cartList.innerHTML = cart.map(cartItemTemplate).join("");

        const hasItems = cart.length > 0;
        const quantity = totalQuantity();
        const total = totalPrice();

        if (cartEmpty) cartEmpty.hidden = hasItems;
        if (checkoutForm) checkoutForm.hidden = !hasItems;
        if (submitOrder) submitOrder.disabled = !hasItems || isSubmitting;

        if (cartCount) {
            cartCount.textContent = String(quantity);
            cartCount.setAttribute(
                "aria-label",
                quantity + " item di keranjang"
            );
        }

        if (cartTotal) cartTotal.textContent = formatRupiah(total);

        if (cartTotalItems) {
            cartTotalItems.textContent =
                quantity + " item" + (cart.length > 1 ? " · " + cart.length + " baris" : "");
        }
    }

    if (cartList) {
        cartList.addEventListener("click", (event) => {
            const actionBtn = event.target.closest("[data-action]");
            if (!actionBtn) return;

            const row = actionBtn.closest(".cart-item");
            if (!row) return;

            const index = Number(row.dataset.index);
            const item = cart[index];
            if (!item) return;

            const action = actionBtn.dataset.action;

            if (action === "increase") {
                if (item.jumlah >= MAX_QTY) {
                    showToast("Maksimal " + MAX_QTY + " porsi per item.", "error");
                    return;
                }
                item.jumlah += 1;
            } else if (action === "decrease") {
                if (item.jumlah <= 1) return;
                item.jumlah -= 1;
            } else if (action === "remove") {
                cart.splice(index, 1);
                showToast(item.nama + " dihapus dari keranjang", "success");
            }

            renderCart();
        });
    }

    /* ---------------------------------------------------------------
       Buka / tutup panel keranjang
       --------------------------------------------------------------- */

    function openCart() {
        if (!cartPanel || !overlay) return;

        lastFocusedElement = document.activeElement;
        document.body.classList.add("cart-open", "no-scroll");
        cartPanel.setAttribute("aria-hidden", "false");
        overlay.setAttribute("aria-hidden", "false");
        if (openCartBtn) openCartBtn.setAttribute("aria-expanded", "true");

        window.setTimeout(() => {
            if (closeCartBtn) closeCartBtn.focus();
            else cartPanel.focus();
        }, 80);
    }

    function closeCart() {
        if (!cartPanel || !overlay) return;

        document.body.classList.remove("cart-open", "no-scroll");
        cartPanel.setAttribute("aria-hidden", "true");
        overlay.setAttribute("aria-hidden", "true");
        if (openCartBtn) openCartBtn.setAttribute("aria-expanded", "false");

        if (lastFocusedElement && typeof lastFocusedElement.focus === "function") {
            lastFocusedElement.focus();
        }
    }

    if (openCartBtn) openCartBtn.addEventListener("click", openCart);
    if (closeCartBtn) closeCartBtn.addEventListener("click", closeCart);
    if (overlay) overlay.addEventListener("click", closeCart);

    /* ---------------------------------------------------------------
       Tipe pesanan: no_meja hanya untuk Dine-in
       --------------------------------------------------------------- */

    function syncMejaField() {
        const tipe = selectedValue(tipePesananInputs);
        const isDineIn = tipe === "Dine-in";

        if (mejaField) mejaField.hidden = !isDineIn;
        if (noMeja) {
            noMeja.disabled = !isDineIn;
            if (!isDineIn) {
                noMeja.value = "";
                clearFieldError(noMeja);
            }
        }
    }

    tipePesananInputs.forEach((input) => {
        input.addEventListener("change", syncMejaField);
    });

    /* ---------------------------------------------------------------
       Validasi form
       --------------------------------------------------------------- */

    function fieldErrorElement(input) {
        const field = input.closest(".field");
        return field ? field.querySelector(".field-error") : null;
    }

    function setFieldError(input, message) {
        const errorEl = fieldErrorElement(input);
        input.classList.add("is-invalid");
        input.setAttribute("aria-invalid", "true");
        if (errorEl) {
            errorEl.textContent = message;
            errorEl.classList.add("is-visible");
        }
    }

    function clearFieldError(input) {
        const errorEl = fieldErrorElement(input);
        input.classList.remove("is-invalid");
        input.removeAttribute("aria-invalid");
        if (errorEl) {
            errorEl.textContent = "";
            errorEl.classList.remove("is-visible");
        }
    }

    function clearAllErrors() {
        [namaPemesan, noWa, noMeja].forEach((input) => {
            if (input) clearFieldError(input);
        });
        if (checkoutError) {
            checkoutError.hidden = true;
            checkoutError.textContent = "";
        }
    }

    function validateCheckout() {
        let firstInvalid = null;
        let hasChoiceError = false;

        const markInvalid = (input, message) => {
            if (!input) return;
            setFieldError(input, message);
            if (!firstInvalid) firstInvalid = input;
        };

        const nama = namaPemesan ? namaPemesan.value.trim() : "";
        if (nama.length < 2) {
            markInvalid(namaPemesan, "Nama pemesan minimal 2 karakter.");
        } else if (nama.length > 100) {
            markInvalid(namaPemesan, "Nama pemesan maksimal 100 karakter.");
        }

        const waDigits = (noWa ? noWa.value : "").replace(/\D/g, "");
        if (waDigits.length < 9 || waDigits.length > 15) {
            markInvalid(noWa, "Nomor WhatsApp harus 9–15 digit angka.");
        }

        const tipe = selectedValue(tipePesananInputs);
        const metode = selectedValue(metodeBayarInputs);
        const choiceMessages = [];

        if (tipe !== "Dine-in" && tipe !== "Take Away") {
            choiceMessages.push("Pilih tipe pesanan Dine-in atau Take Away.");
        }
        if (metode !== "Tunai" && metode !== "QRIS") {
            choiceMessages.push("Pilih metode pembayaran Tunai atau QRIS.");
        }
        if (choiceMessages.length > 0) {
            hasChoiceError = true;
            if (checkoutError) {
                checkoutError.textContent = choiceMessages.join(" ");
                checkoutError.hidden = false;
            }
        }

        if (tipe === "Dine-in") {
            const meja = noMeja ? noMeja.value.trim() : "";
            if (meja === "") {
                markInvalid(noMeja, "Nomor meja wajib diisi untuk Dine-in.");
            } else if (!/^[A-Za-z0-9-]{1,10}$/.test(meja)) {
                markInvalid(noMeja, "Nomor meja maksimal 10 karakter (huruf/angka).");
            }
        }

        if (firstInvalid) {
            firstInvalid.focus();
        }

        return !firstInvalid && !hasChoiceError;
    }

    [namaPemesan, noWa, noMeja].forEach((input) => {
        if (!input) return;
        input.addEventListener("input", () => clearFieldError(input));
        input.addEventListener("blur", () => {
            if (input.id === "noWa" && input.value.trim() !== "") {
                const digits = input.value.replace(/\D/g, "");
                if (digits.length < 9 || digits.length > 15) {
                    setFieldError(input, "Nomor WhatsApp harus 9–15 digit angka.");
                }
            }
        });
    });

    /* ---------------------------------------------------------------
       Checkout — kirim ke proses_pesan.php
       --------------------------------------------------------------- */

    function buildPayload() {
        const tipe = selectedValue(tipePesananInputs);
        const isDineIn = tipe === "Dine-in";

        return {
            nama_pemesan: namaPemesan ? namaPemesan.value.trim() : "",
            no_wa: noWa ? noWa.value.trim() : "",
            tipe_pesanan: tipe,
            no_meja: isDineIn && noMeja ? noMeja.value.trim() : "",
            metode_bayar: selectedValue(metodeBayarInputs),
            items: cart.map((item) => ({
                id_menu: item.id_menu,
                varian_suhu: item.varian_suhu,
                catatan: item.catatan,
                jumlah: item.jumlah
            }))
        };
    }

    async function submitCheckout(event) {
        event.preventDefault();

        if (isSubmitting) return;

        clearAllErrors();

        if (cart.length === 0) {
            showToast("Keranjang masih kosong.", "error");
            return;
        }

        if (!validateCheckout()) {
            showToast("Lengkapi data pemesan terlebih dahulu.", "error");
            return;
        }

        isSubmitting = true;
        submitOrder.disabled = true;
        submitOrder.textContent = "Memproses pesanan…";

        try {
            const response = await fetch("proses_pesan.php", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json"
                },
                body: JSON.stringify(buildPayload())
            });

            const raw = await response.text();
            let data = null;

            try {
                data = JSON.parse(raw);
            } catch (parseError) {
                throw new Error("Respons server tidak valid. Pastikan PHP berjalan normal.");
            }

            if (!response.ok || !data || data.status !== "success") {
                throw new Error(
                    (data && data.message) ||
                        "Pesanan gagal diproses. Silakan coba lagi."
                );
            }

            cart.length = 0;
            renderCart();

            // reset() juga mengembalikan radio ke pilihan bawaannya (Dine-in, Tunai).
            if (checkoutForm) checkoutForm.reset();
            syncMejaField();

            closeCart();
            showReceipt(data);
        } catch (error) {
            const message =
                error && error.message
                    ? error.message
                    : "Terjadi kesalahan koneksi. Coba lagi.";
            if (checkoutError) {
                checkoutError.textContent = message;
                checkoutError.hidden = false;
            }
            showToast(message, "error");
        } finally {
            isSubmitting = false;
            if (submitOrder) {
                submitOrder.textContent = "Pesan Sekarang";
                submitOrder.disabled = cart.length === 0;
            }
        }
    }

    if (checkoutForm) {
        checkoutForm.addEventListener("submit", submitCheckout);
    }

    /* ---------------------------------------------------------------
       Struk konfirmasi
       --------------------------------------------------------------- */

    function formatWaktu(value) {
        if (!value) return "";
        const date = new Date(String(value).replace(" ", "T"));
        if (isNaN(date.getTime())) return String(value);

        try {
            return date.toLocaleString("id-ID", {
                day: "2-digit",
                month: "long",
                year: "numeric",
                hour: "2-digit",
                minute: "2-digit"
            });
        } catch (error) {
            return String(value);
        }
    }

    function showReceipt(data) {
        if (!receiptModal || !receiptBody) return;

        const ringkasan = data.ringkasan || {};
        const items = Array.isArray(ringkasan.items) ? ringkasan.items : [];
        const total = Number(ringkasan.total_harga || 0);
        const kode = data.kode_pesanan || ringkasan.kode_pesanan || "-";

        const itemHtml = items
            .map((item) => {
                const jumlah = Number(item.jumlah || 1);
                const hargaSatuan = Number(item.harga_satuan || 0);
                const subtotal = Number(item.subtotal || hargaSatuan * jumlah);
                const catatan = item.catatan
                    ? '<div class="receipt-item-meta">&ldquo;' + escapeHtml(item.catatan) + '&rdquo;</div>'
                    : "";

                return (
                    '<li class="receipt-item">' +
                        '<div class="receipt-item-main">' +
                            '<div class="receipt-item-name">' + escapeHtml(item.nama_menu || "Menu") + "</div>" +
                            '<div class="receipt-item-meta">' +
                                escapeHtml(item.varian_suhu || "-") + " · " + jumlah + " × " + formatRupiah(hargaSatuan) +
                            "</div>" +
                            catatan +
                        "</div>" +
                        '<span class="receipt-item-amount">' + formatRupiah(subtotal) + "</span>" +
                    "</li>"
                );
            })
            .join("");

        const mejaRow =
            ringkasan.tipe_pesanan === "Dine-in"
                ? "<div><dt>Nomor meja</dt><dd>" + escapeHtml(ringkasan.no_meja || "-") + "</dd></div>"
                : "";

        const waktu = formatWaktu(ringkasan.waktu);

        receiptBody.innerHTML =
            '<div class="receipt-code">' +
                "<span>Kode pesanan</span>" +
                "<strong>" + escapeHtml(kode) + "</strong>" +
            "</div>" +
            '<div class="receipt-divider"></div>' +
            '<ul class="receipt-items">' + itemHtml + "</ul>" +
            '<div class="receipt-divider"></div>' +
            '<dl class="receipt-summary">' +
                "<div><dt>Nama</dt><dd>" + escapeHtml(ringkasan.nama_pemesan || "-") + "</dd></div>" +
                "<div><dt>WhatsApp</dt><dd>" + escapeHtml(ringkasan.no_wa || "-") + "</dd></div>" +
                "<div><dt>Tipe</dt><dd>" + escapeHtml(ringkasan.tipe_pesanan || "-") + "</dd></div>" +
                mejaRow +
                "<div><dt>Pembayaran</dt><dd>" + escapeHtml(ringkasan.metode_bayar || "-") + "</dd></div>" +
                "<div><dt>Status</dt><dd>" + escapeHtml(ringkasan.status_pesanan || "Menunggu") + "</dd></div>" +
                (waktu ? "<div><dt>Waktu</dt><dd>" + escapeHtml(waktu) + "</dd></div>" : "") +
                '<div class="receipt-total"><dt>Total</dt><dd>' + formatRupiah(total) + "</dd></div>" +
            "</dl>" +
            '<p class="receipt-thanks">Terima kasih sudah memesan di Kantin Kopi Mahasiswa (KKM0).</p>';

        receiptModal.hidden = false;
        document.body.classList.add("no-scroll");

        const card = receiptModal.querySelector(".receipt-card");

        window.setTimeout(() => {
            if (card) card.focus();
        }, 60);
    }

    function closeReceipt() {
        if (!receiptModal) return;
        receiptModal.hidden = true;
        if (!document.body.classList.contains("cart-open")) {
            document.body.classList.remove("no-scroll");
        }
    }

    if (receiptDone) receiptDone.addEventListener("click", closeReceipt);

    if (receiptModal) {
        receiptModal.addEventListener("click", (event) => {
            if (event.target.closest("[data-close-receipt]")) closeReceipt();
        });
    }

    document.addEventListener("keydown", (event) => {
        if (event.key !== "Escape") return;

        if (receiptModal && !receiptModal.hidden) {
            closeReceipt();
            if (openCartBtn) openCartBtn.focus();
            return;
        }

        if (document.body.classList.contains("cart-open")) {
            closeCart();
        }
    });

    /* ---------------------------------------------------------------
       Inisialisasi
       --------------------------------------------------------------- */

    syncMejaField();
    renderCart();
    filterMenus();
})();
