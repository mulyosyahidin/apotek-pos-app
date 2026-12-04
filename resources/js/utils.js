/**
 * Membatasi panjang teks hingga jumlah karakter tertentu.
 * Jika teks lebih panjang dari batas, akan ditambahkan suffix (default: '...').
 * @param {string} value - Teks yang akan diproses.
 * @param {number} max - Batas maksimal panjang teks. Jika -1, teks tidak akan dipotong.
 * @param {string} suffix - Teks tambahan jika teks dipotong (default: '...').
 * @returns {string} - Teks yang telah diproses.
 */
export const limitText = (value, max = -1, suffix = '...') => {
    if (value === null || value === undefined) {
        return '';
    }

    value = String(value);

    if (max === -1) {
        return value;
    }

    return value.length > max ? value.substring(0, max) + ' ' + suffix : value;
};

/**
 * Memformat tanggal menjadi format lokal Indonesia (DD/MM/YYYY).
 * @param {string|Date} date - Tanggal dalam format string atau objek Date.
 * @returns {string} - Tanggal yang telah diformat.
 */
export const formatDate = (date) => {
    return new Date(date).toLocaleDateString('id-ID');
};

/**
 * Memformat tanggal dan waktu menjadi format lokal Indonesia (DD/MM/YYYY, HH:MM).
 * Format menggunakan 24 jam tanpa AM/PM.
 * @param {string|Date} date - Tanggal dalam format string atau objek Date.
 * @returns {string} - Tanggal dan waktu yang telah diformat.
 */
export const formatDateWithTime = (date) => {
    return new Date(date)
        .toLocaleString('id-ID', {
            day: 'numeric',
            month: 'numeric',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            hour12: false,
        })
        .replace('.', ':');
};

/**
 * Memformat angka menjadi format mata uang Rupiah (IDR).
 * @param {number} value - Angka yang akan diformat.
 * @returns {string} - String dalam format mata uang Rupiah.
 */
export const formatRupiah = (value) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
    }).format(value);
};

/**
 * Mengembalikan label pembayaran berdasarkan tipe transaksi.
 * @param {string} type - Tipe pembayaran ('paid-off' atau 'debt').
 * @returns {string} - Label dalam bahasa Indonesia.
 */
export const transactionPaymentType = (type) => {
    switch (type) {
        case 'paid-off':
            return 'Lunas';
        case 'debt':
            return 'Hutang';
        default:
            return 'Tidak Diketahui'; // Menangani tipe yang tidak dikenali
    }
};

/**
 * Mengembalikan label kategori produk berdasarkan kode kategori.
 * @param {string} category - Kategori produk ('obat' atau 'bhp').
 * @returns {string} - Label dalam bahasa Indonesia.
 */
export const productGroupCategory = (category) => {
    switch (category) {
        case 'obat':
            return 'Obat';
        case 'bhp':
            return 'BHP';
        default:
            return 'Lainnya';
    }
};

/**
 * Menentukan apakah tanggal kedaluwarsa sudah lewat (sebelum hari ini, waktu lokal).
 * Produk yang kedaluwarsa hari ini belum dianggap kedaluwarsa.
 * @param {string|null} date - Tanggal kedaluwarsa (YYYY-MM-DD).
 * @returns {boolean}
 */
export const isExpired = (date) => {
    if (!date) {
        return false;
    }

    const now = new Date();
    const today = [
        now.getFullYear(),
        String(now.getMonth() + 1).padStart(2, '0'),
        String(now.getDate()).padStart(2, '0'),
    ].join('-');

    return String(date).slice(0, 10) < today;
};

/**
 * Mencetak nota transaksi tanpa meninggalkan halaman: nota (HTML sesuai
 * printer di Pengaturan) dimuat di iframe tersembunyi, lalu dialog cetak
 * browser dibuka untuk iframe itu.
 * @param {number} transactionId - ID transaksi.
 * @returns {Promise<void>} Gagal jika nota tidak dapat dimuat (mis. tidak berhak).
 */
export const printReceipt = (transactionId) =>
    new Promise((resolve, reject) => {
        const frame = document.createElement('iframe');

        frame.setAttribute('aria-hidden', 'true');
        frame.tabIndex = -1;
        Object.assign(frame.style, {
            position: 'fixed',
            right: '0',
            bottom: '0',
            width: '0',
            height: '0',
            border: '0',
        });

        let removed = false;
        const remove = () => {
            if (!removed) {
                removed = true;
                frame.remove();
            }
        };

        frame.onload = () => {
            const receiptWindow = frame.contentWindow;

            // An error page (403, 500) also "loads"; only print a receipt.
            if (
                !receiptWindow ||
                !receiptWindow.document.title.startsWith('Nota')
            ) {
                remove();
                reject(new Error('Nota tidak dapat dimuat.'));

                return;
            }

            receiptWindow.addEventListener(
                'afterprint',
                () => setTimeout(remove, 500),
                { once: true },
            );
            receiptWindow.focus();
            receiptWindow.print();
            // Fallback for browsers that never fire afterprint.
            setTimeout(remove, 60000);
            resolve();
        };

        frame.src = route('receipts.print', transactionId);
        document.body.appendChild(frame);
    });

/**
 * A quantity in a product's base unit spelled out in its packages, largest
 * first, e.g. 653 Tablet with Box = 100 and Strip = 10 gives
 * "6 Box, 5 Strip, 3 Tablet". packages are [{ unit, factor }]; null without
 * packages (the plain quantity says it all).
 */
export const formatStockBreakdown = (quantity, baseUnit, packages = []) => {
    if (!packages?.length) {
        return null;
    }

    let left = Math.max(0, Math.trunc(Number(quantity) || 0));
    const parts = [];

    [...packages]
        .sort((a, b) => b.factor - a.factor)
        .forEach((pkg) => {
            const count = Math.floor(left / pkg.factor);

            if (count > 0) {
                parts.push(`${count.toLocaleString('id-ID')} ${pkg.unit}`);
                left -= count * pkg.factor;
            }
        });

    if (left > 0 || parts.length === 0) {
        parts.push(`${left.toLocaleString('id-ID')} ${baseUnit}`);
    }

    return parts.join(', ');
};
