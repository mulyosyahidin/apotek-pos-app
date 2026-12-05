import { driver } from 'driver.js';
import 'driver.js/dist/driver.css';
import '../../../css/cashier-tour.css';

// Long enough for the page to settle, and for the mobile sidebar to finish
// sliding in or out (300 ms), before an element is measured.
const SETTLE_MS = 400;

// The sidebar and account button exist twice (desktop and mobile), so take the
// copy that is on screen.
function findVisible(name) {
    const element = [
        ...document.querySelectorAll(`[data-tour="${name}"]`),
    ].find((candidate) => candidate.getClientRects().length > 0);

    // The sidebar scrolls on its own; bring the item out from under its edges.
    element?.scrollIntoView({ block: 'nearest' });

    return element;
}

// One entry per menu item a cashier has, in sidebar order.
const MENU_STEPS = [
    [
        'menu-pos',
        'Kasir',
        'Halaman utama untuk melayani penjualan: pilih produk, atur jumlah, lalu terima pembayaran.',
    ],
    [
        'menu-my-transactions',
        'Transaksi Saya',
        'Riwayat penjualan yang Anda buat. Nota bisa dibuka dan dicetak ulang dari sini.',
    ],
    [
        'menu-products',
        'Produk',
        'Daftar obat dan barang beserta harga jual dan stoknya.',
    ],
    ['menu-product-groups', 'Grup Produk', 'Pengelompokan produk.'],
    [
        'menu-purchase-orders',
        'Pemesanan',
        'Catat barang yang perlu dipesan ke supplier, lalu ajukan ke admin untuk dikirim sebagai surat pesanan.',
    ],
    [
        'menu-stock-events',
        'Penerimaan Barang',
        'Catat barang yang datang dari supplier, lalu ajukan untuk disetujui admin.',
    ],
    [
        'menu-stock-outs',
        'Barang Keluar',
        'Catat barang yang rusak, hilang, atau akan dimusnahkan, lalu ajukan ke admin.',
    ],
    [
        'menu-expiry',
        'Pantau Kedaluwarsa',
        'Lihat batch yang sudah atau hampir kedaluwarsa dan batas returnya. Angka merah menandai batch yang belum ditindaklanjuti.',
    ],
    [
        'menu-stock-opnames',
        'Stok Opname',
        'Hitung stok fisik, lalu ajukan hasilnya untuk diperiksa admin.',
    ],
];

function buildSteps(isDesktop) {
    const step = (name, title, description, { inSidebar, side, align }) => ({
        element: () => findVisible(name),
        data: { inSidebar },
        popover: { title, description, side, align },
    });

    const welcome = {
        data: { inSidebar: false },
        popover: {
            title: 'Selamat datang!',
            description:
                'Mari kenali menu yang tersedia untuk Anda. Tur ini singkat dan bisa dilewati kapan saja.',
        },
    };

    const menuButton = step(
        'menu-button',
        'Tombol menu',
        'Di layar kecil, semua menu dibuka lewat tombol ini.',
        { inSidebar: false, side: 'bottom', align: 'start' },
    );

    const menus = MENU_STEPS.map(([name, title, description]) =>
        step(name, title, description, {
            inSidebar: true,
            side: isDesktop ? 'right' : 'bottom',
            align: 'start',
        }),
    );

    const account = step(
        'account',
        'Menu akun',
        'Ubah profil, ganti mode terang/gelap, atau keluar. Tur ini bisa diulang lewat "Tur Pengenalan".',
        {
            inSidebar: false,
            side: isDesktop ? 'right' : 'bottom',
            align: 'end',
        },
    );

    return [welcome, ...(isDesktop ? [] : [menuButton]), ...menus, account];
}

/**
 * Starts the tour. `onClose` runs when the cashier skips or finishes it. Returns
 * a cleanup function that stops the tour without calling `onClose`.
 */
export function startCashierTour({ isDesktop, setSidebarOpen, onClose }) {
    const steps = buildSteps(isDesktop);
    let isDisposed = false;
    let isMoving = false;
    let moveTimer;

    // On small screens the menu items live in a sidebar that has to be opened
    // or closed before moving to a step on the other side of it.
    const move = (offset) => {
        if (isMoving) {
            return;
        }

        const index = tour.getActiveIndex();
        const target = steps[index + offset];
        const go = () => (offset > 0 ? tour.moveNext() : tour.movePrevious());

        if (
            isDesktop ||
            !target ||
            target.data.inSidebar === steps[index].data.inSidebar
        ) {
            go();

            return;
        }

        isMoving = true;
        setSidebarOpen(target.data.inSidebar);
        moveTimer = setTimeout(() => {
            isMoving = false;

            if (tour.isActive()) {
                go();
            }
        }, SETTLE_MS);
    };

    const tour = driver({
        steps,
        popoverClass: 'cashier-tour',
        showProgress: true,
        progressText: '{{current}} dari {{total}}',
        nextBtnText: 'Lanjut',
        prevBtnText: 'Kembali',
        doneBtnText: 'Selesai',
        closeBtnLabel: 'Lewati tur',
        stagePadding: 4,
        stageRadius: 8,
        // A stray tap beside the popover must not end the tour for good.
        overlayClickBehavior: 'none',
        disableActiveInteraction: true,
        onNextClick: () => move(1),
        onPrevClick: () => move(-1),
        onPopoverRender: (popover) => {
            if (tour.isLastStep()) {
                return;
            }

            const skip = document.createElement('button');
            skip.type = 'button';
            skip.textContent = 'Lewati';
            skip.className = 'driver-popover-footer-btn cashier-tour-skip';
            skip.addEventListener('click', () => tour.destroy());
            popover.footerButtons.prepend(skip);
        },
        onDestroyed: () => {
            clearTimeout(moveTimer);

            if (!isDisposed) {
                onClose();
            }
        },
    });

    const startTimer = setTimeout(() => tour.drive(), SETTLE_MS);

    return () => {
        isDisposed = true;
        clearTimeout(startTimer);
        clearTimeout(moveTimer);
        tour.destroy();
        setSidebarOpen(false);
    };
}
