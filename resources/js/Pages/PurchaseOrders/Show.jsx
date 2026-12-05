import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useRef, useState } from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import BackButton from '@/Components/BackButton';
import InputError from '@/Components/InputError';
import RequiredMark from '@/Components/RequiredMark';
import { Button } from '@/Components/Catalyst/button';
import {
    Dialog,
    DialogActions,
    DialogBody,
    DialogTitle,
} from '@/Components/Catalyst/dialog';
import { Heading, Subheading } from '@/Components/Catalyst/heading';
import { Input } from '@/Components/Catalyst/input';
import { Select } from '@/Components/Catalyst/select';
import { Textarea } from '@/Components/Catalyst/textarea';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/Catalyst/table';
import {
    PencilSquareIcon,
    TrashIcon,
} from '@heroicons/react/24/outline/index.js';
import {
    ArrowDownTrayIcon,
    ClipboardDocumentIcon,
    PrinterIcon,
} from '@heroicons/react/16/solid';
import PriceInput from '@/Pages/Products/Components/PriceInput';
import ProductSelect from '@/Pages/Pos/Components/ProductSelect';
import {
    formatDate,
    formatDateWithTime,
    formatRupiah,
    formatStockBreakdown,
} from '@/utils.js';
import { badgeClass, statusClass } from './status';

function Field({
    label,
    htmlFor,
    required = false,
    error,
    className = '',
    children,
}) {
    return (
        <div className={`min-w-0 ${className}`}>
            <label
                htmlFor={htmlFor}
                className="mb-2 block text-sm font-medium text-zinc-900 dark:text-zinc-100"
            >
                {label}
                {required && <RequiredMark />}
            </label>
            {children}
            <InputError message={error} className="mt-2" />
        </div>
    );
}

function Section({ title, children }) {
    return (
        <section className="rounded-xl border border-zinc-950/10 p-4 dark:border-white/10 sm:p-5">
            <Subheading className="mb-4">{title}</Subheading>
            {children}
        </section>
    );
}

function Notice({ tone = 'blue', title, children }) {
    const tones = {
        blue: 'border-blue-500 bg-blue-50 text-blue-900 dark:bg-blue-950/40 dark:text-blue-200',
        yellow: 'border-yellow-500 bg-yellow-50 text-yellow-900 dark:bg-yellow-950/40 dark:text-yellow-200',
        zinc: 'border-zinc-400 bg-zinc-50 text-zinc-800 dark:border-zinc-500 dark:bg-white/5 dark:text-zinc-200',
    };

    return (
        <div
            className={`mt-3 border-l-4 p-3 text-sm ${tones[tone]}`}
            role="status"
        >
            <p className="font-semibold">{title}</p>
            {children && <div className="mt-1">{children}</div>}
        </div>
    );
}

// Other open orders for a product, so it is not ordered twice.
function OtherOrders({ orders }) {
    if (!orders?.length) {
        return null;
    }

    return (
        <p className="mt-1 text-xs font-medium text-amber-700 dark:text-amber-300">
            Masih dipesan di{' '}
            {orders
                .map(
                    (other) =>
                        `${other.number} (${other.supplier ?? '-'}, ${other.status}): ${formatNumber(other.quantity)} ${other.unit ?? ''}`,
                )
                .join('; ')}
        </p>
    );
}

const roundPrice = (value) => Math.round(value * 100) / 100;
const formatNumber = (value) => Number(value).toLocaleString('id-ID');

// Goods receipt status colours, as on the receipt list.
const receiptStatusClass = {
    draft: 'bg-yellow-50 text-yellow-800 ring-yellow-600/20 dark:bg-yellow-500/10 dark:text-yellow-200 dark:ring-yellow-500/30',
    waiting_approval:
        'bg-blue-50 text-blue-700 ring-blue-600/20 dark:bg-blue-500/10 dark:text-blue-300 dark:ring-blue-500/30',
    completed:
        'bg-green-50 text-green-700 ring-green-600/20 dark:bg-green-500/10 dark:text-green-300 dark:ring-green-500/30',
    cancelled:
        'bg-zinc-50 text-zinc-600 ring-zinc-500/20 dark:bg-white/5 dark:text-zinc-300 dark:ring-white/10',
};

// What came in for an order line (base units), also in the line's unit when
// it fits whole packages, marked once the line is received in full.
function ReceivedAmount({ row }) {
    const ordered = row.quantity * row.unit_factor;
    const received = row.received ?? 0;
    const inUnit =
        row.unit_factor > 1 && received > 0 && received % row.unit_factor === 0;

    return (
        <>
            <span
                className={
                    received >= ordered
                        ? 'font-medium text-green-700 dark:text-green-400'
                        : 'text-zinc-950 dark:text-white'
                }
            >
                {inUnit
                    ? `${formatNumber(received / row.unit_factor)} ${row.unit}`
                    : `${formatNumber(received)} ${row.product?.unit ?? ''}`}
            </span>
            {inUnit && (
                <p className="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                    = {formatNumber(received)} {row.product?.unit}
                </p>
            )}
            {received > ordered && (
                <p className="mt-1 text-xs font-medium text-amber-700 dark:text-amber-300">
                    Melebihi pesanan
                </p>
            )}
            {received > 0 && received < ordered && (
                <p className="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                    Sisa {formatNumber(ordered - received)} {row.product?.unit}
                </p>
            )}
        </>
    );
}
// "Name — SIPA 123", marked when it is the responsible pharmacist or the
// license ran out.
const pharmacistLabel = (pharmacist) =>
    [
        `${pharmacist.name} — SIPA ${pharmacist.license_number}`,
        pharmacist.is_responsible && '(APJ)',
        pharmacist.license_status === 'expired' && '(SIPA kedaluwarsa)',
        pharmacist.license_status === 'expiring' && '(SIPA segera habis)',
    ]
        .filter(Boolean)
        .join(' ');

// The order as a chat message for the supplier's sales, without prices.
const whatsappText = (order, storeName) =>
    [
        `*Surat Pesanan ${order.number}*`,
        storeName,
        `Tanggal: ${formatDate(order.order_date)}`,
        `Kepada: ${order.supplier?.name ?? '-'}`,
        '',
        ...order.items.map(
            (row, index) =>
                `${index + 1}. ${row.product?.name ?? '-'} — ${formatNumber(row.quantity)} ${row.unit ?? ''}${row.note ? ` (${row.note})` : ''}`,
        ),
        ...(order.note ? ['', `Catatan: ${order.note}`] : []),
        ...(order.pharmacist_name
            ? [
                  '',
                  `Pemesan: ${order.pharmacist_name}${order.pharmacist_license ? ` (SIPA ${order.pharmacist_license})` : ''}`,
              ]
            : []),
        '',
        'Terima kasih.',
    ].join('\n');

// The clipboard API only works on https or localhost; elsewhere a hidden
// text area is copied instead.
async function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) {
        await navigator.clipboard.writeText(text);

        return;
    }

    const area = document.createElement('textarea');
    area.value = text;
    area.setAttribute('readonly', '');
    area.style.position = 'fixed';
    area.style.opacity = '0';
    document.body.appendChild(area);
    area.select();
    const copied = document.execCommand('copy');
    document.body.removeChild(area);

    if (!copied) {
        throw new Error('copy failed');
    }
}

const rupiahOrDash = (value) =>
    value === null || value === undefined || value === ''
        ? '-'
        : formatRupiah(value);

export default function PurchaseOrderShow({
    order,
    summary,
    can,
    isAdmin,
    statuses,
    pharmacists = [],
    defaultPharmacistId = null,
    today,
    success,
}) {
    const { errors: pageErrors = {}, store } = usePage().props;
    const [copyState, setCopyState] = useState(null); // copied | failed
    const [editing, setEditing] = useState(null);
    // The chosen product: { id, name, unit, stock, packages, purchase_price }.
    const [selected, setSelected] = useState(null);
    const [otherOrders, setOtherOrders] = useState([]);
    const [confirm, setConfirm] = useState(null); // submit | return | order | close | cancel
    const [receiving, setReceiving] = useState(false);
    const productSelectRef = useRef(null);

    const header = useForm({ note: order.note ?? '' });

    const item = useForm({
        product_id: '',
        // A package of the product, or '' for its base unit.
        product_unit_id: '',
        quantity: '',
        purchase_price: '',
        note: '',
    });

    const action = useForm({
        order_date: today,
        pharmacist_id: defaultPharmacistId ?? '',
        review_note: '',
        close_note: '',
    });

    // The unit the line is ordered in: a package of the product, else its
    // base unit. Quantity and price are per that unit.
    const unitOptions = selected?.packages ?? [];
    const chosenPackage =
        unitOptions.find(
            (option) => option.id === Number(item.data.product_unit_id),
        ) ?? null;
    const factor = chosenPackage?.factor ?? 1;
    const baseUnit = selected?.unit ?? 'satuan dasar';

    // The latest purchase price per base unit, in the given number of base units.
    const estimate = (units) =>
        Number(selected?.purchase_price) > 0
            ? roundPrice(Number(selected.purchase_price) * units)
            : null;

    const resetItemForm = () => {
        item.reset();
        item.clearErrors();
        setEditing(null);
        setSelected(null);
        setOtherOrders([]);
        productSelectRef.current?.reset();
    };

    const fetchOtherOrders = async (productId) => {
        try {
            const response = await fetch(
                route('purchase-orders.open-orders', [order.id, productId]),
                { headers: { Accept: 'application/json' } },
            );
            setOtherOrders(response.ok ? await response.json() : []);
        } catch {
            setOtherOrders([]);
        }
    };

    const selectProduct = (product) => {
        setSelected(product || null);
        setOtherOrders([]);

        if (!product) {
            item.setData((data) => ({ ...data, product_id: '' }));

            return;
        }

        // Ordered in its largest package by default, as suppliers sell.
        const largest = [...(product.packages ?? [])].sort(
            (a, b) => b.factor - a.factor,
        )[0];
        const units = largest?.factor ?? 1;

        item.setData((data) => ({
            ...data,
            product_id: product.id,
            product_unit_id: largest ? largest.id : '',
            purchase_price:
                isAdmin && Number(product.purchase_price) > 0
                    ? roundPrice(Number(product.purchase_price) * units)
                    : '',
        }));
        fetchOtherOrders(product.id);
    };

    // Switching the unit rescales a price that is still the prefilled one.
    const setUnit = (value) => {
        const next =
            unitOptions.find((option) => option.id === Number(value)) ?? null;

        item.setData((data) => {
            const prefilled = estimate(factor);
            const untouched =
                data.purchase_price === '' ||
                (prefilled !== null &&
                    Number(data.purchase_price) === prefilled);

            return {
                ...data,
                product_unit_id: next ? next.id : '',
                purchase_price:
                    isAdmin && untouched && estimate(next?.factor ?? 1) !== null
                        ? estimate(next?.factor ?? 1)
                        : data.purchase_price,
            };
        });
    };

    const saveItem = (e) => {
        e.preventDefault();

        const options = { preserveScroll: true, onSuccess: resetItemForm };

        // Prices are the admin's: a cashier's line goes without one.
        item.transform((data) => ({
            ...data,
            product_unit_id:
                data.product_unit_id === '' ? null : data.product_unit_id,
            purchase_price: isAdmin
                ? data.purchase_price === ''
                    ? null
                    : data.purchase_price
                : undefined,
        }));

        if (editing) {
            item.patch(
                route('purchase-orders.items.update', [order.id, editing.id]),
                options,
            );
        } else {
            item.post(route('purchase-orders.items.store', order.id), options);
        }
    };

    // Load a line into the form above to change it; the product stays.
    const startEdit = (row) => {
        item.clearErrors();
        item.setData({
            product_id: row.product_id,
            product_unit_id: row.product_unit_id ?? '',
            quantity: row.quantity,
            purchase_price: row.purchase_price ?? '',
            note: row.note ?? '',
        });
        setEditing(row);
        setSelected(
            row.product
                ? {
                      ...row.product,
                      packages: row.unit_options,
                      // The prefilled price only rescales with a known base price.
                      purchase_price:
                          row.purchase_price !== null &&
                          row.purchase_price !== undefined
                              ? Number(row.purchase_price) / row.unit_factor
                              : null,
                  }
                : null,
        );
        setOtherOrders(row.other_orders ?? []);
        document
            .getElementById('item-form')
            ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    };

    const removeItem = (row) => {
        router.delete(
            route('purchase-orders.items.destroy', [order.id, row.id]),
            { preserveScroll: true },
        );
    };

    const saveNote = (e) => {
        e.preventDefault();
        header.patch(route('purchase-orders.update', order.id), {
            preserveScroll: true,
            onSuccess: () => header.setDefaults(),
        });
    };

    const openConfirm = (name) => {
        action.reset();
        action.clearErrors();
        setConfirm(name);
    };

    const closeConfirm = () => {
        setConfirm(null);
        action.clearErrors();
    };

    const runAction = (e) => {
        e.preventDefault();

        const fields = {
            order: ['order_date', 'pharmacist_id'],
            return: ['review_note'],
            close: ['close_note'],
        }[confirm];

        action.transform((data) =>
            Object.fromEntries(
                Object.entries(data)
                    .filter(([key]) => (fields ?? []).includes(key))
                    .map(([key, value]) => [key, value === '' ? null : value]),
            ),
        );

        action.post(route(`purchase-orders.${confirm}`, order.id), {
            preserveScroll: true,
            onSuccess: () => setConfirm(null),
        });
    };

    // Open this user's goods receipt for the order (made if there is none).
    const receive = () =>
        router.post(
            route('purchase-orders.receive', order.id),
            {},
            {
                preserveScroll: true,
                onStart: () => setReceiving(true),
                onFinish: () => setReceiving(false),
            },
        );

    const copyWhatsapp = async () => {
        try {
            await copyText(whatsappText(order, store?.name ?? ''));
            setCopyState('copied');
        } catch {
            setCopyState('failed');
        }

        setTimeout(() => setCopyState(null), 2500);
    };

    const unpriced = summary?.unpriced ?? 0;
    const confirmText = {
        submit: {
            title: 'Ajukan ke Admin?',
            body: `${order.items.length} barang diajukan ke admin. Setelah diajukan, pemesanan tidak bisa diubah lagi sampai admin memesan atau mengembalikannya.`,
            button: 'Ya, Ajukan',
        },
        return: {
            title: 'Kembalikan ke Kasir?',
            body: 'Pemesanan kembali menjadi draft dan bisa diubah lagi oleh kasir.',
            button: 'Ya, Kembalikan',
        },
        order: {
            title: 'Tandai Dipesan?',
            body: `Pemesanan mendapat nomor SP dan dianggap sudah dikirim ke ${order.supplier?.name ?? 'supplier'}. Supplier ini lalu bisa dibuatkan draft pemesanan baru.${unpriced > 0 ? ` ${unpriced} barang belum ada perkiraan harganya.` : ''}`,
            button: 'Ya, Tandai Dipesan',
        },
        close: {
            title: 'Tutup Pemesanan?',
            body: 'Pemesanan ditutup karena sisa barangnya tidak akan datang. Pemesanan yang ditutup tidak bisa dibuka lagi.',
            button: 'Ya, Tutup',
        },
        cancel: {
            title: 'Batalkan Pemesanan?',
            body: 'Pemesanan dibatalkan dan tidak bisa dibuka lagi.',
            button: 'Ya, Batalkan',
        },
    }[confirm];

    const details = [
        ['Supplier', order.supplier?.name],
        [
            order.has_number ? 'Tanggal SP' : 'Tanggal Dibuat',
            formatDate(order.order_date),
        ],
        ['Dibuat oleh', order.user],
        ...(order.has_number
            ? [
                  [
                      'Apoteker penanda tangan',
                      order.pharmacist_name
                          ? `${order.pharmacist_name}${order.pharmacist_license ? ` — SIPA ${order.pharmacist_license}` : ''}`
                          : null,
                  ],
              ]
            : []),
        ...(order.ordered_at
            ? [
                  [
                      'Dipesan oleh',
                      `${order.orderer ?? '-'}, ${formatDateWithTime(order.ordered_at)}`,
                  ],
              ]
            : []),
        ...(order.closed_at
            ? [
                  [
                      'Ditutup oleh',
                      `${order.closer ?? '-'}, ${formatDateWithTime(order.closed_at)}`,
                  ],
                  ['Alasan ditutup', order.close_note, true],
              ]
            : []),
        ...(order.cancelled_at
            ? [['Dibatalkan', formatDateWithTime(order.cancelled_at)]]
            : []),
        ...(can.edit ? [] : [['Catatan', order.note, true]]),
    ];

    return (
        <>
            <Head title={`Pemesanan ${order.number}`} />

            <AdminLayout>
                <div className="mx-auto max-w-5xl">
                    <BackButton link={route('purchase-orders.index')} />

                    <div className="mt-5 flex flex-wrap items-center gap-3">
                        <Heading>Pemesanan {order.number}</Heading>
                        <span
                            className={`${badgeClass} ${statusClass[order.status]}`}
                        >
                            {statuses[order.status]}
                        </span>
                        {can.print && (
                            <div className="ml-auto flex flex-wrap items-center gap-2">
                                <Button
                                    outline
                                    className="cursor-pointer"
                                    // A plain page in a new tab that opens the print dialog.
                                    onClick={() =>
                                        window.open(
                                            route(
                                                'purchase-orders.letter',
                                                order.id,
                                            ),
                                            '_blank',
                                            'noopener',
                                        )
                                    }
                                >
                                    <PrinterIcon />
                                    Cetak SP
                                </Button>
                                <Button
                                    plain
                                    className="cursor-pointer"
                                    // An attachment: the browser downloads it and stays here.
                                    onClick={() =>
                                        window.location.assign(
                                            route(
                                                'purchase-orders.letter.pdf',
                                                order.id,
                                            ),
                                        )
                                    }
                                >
                                    <ArrowDownTrayIcon />
                                    PDF
                                </Button>
                                <Button
                                    plain
                                    className="cursor-pointer"
                                    onClick={copyWhatsapp}
                                >
                                    <ClipboardDocumentIcon />
                                    {copyState === 'copied'
                                        ? 'Teks Disalin'
                                        : 'Salin Teks WhatsApp'}
                                </Button>
                            </div>
                        )}
                    </div>
                    {copyState === 'failed' && (
                        <p className="mt-2 text-sm font-medium text-red-600 dark:text-red-400">
                            Teks gagal disalin. Coba lagi, atau cetak SP.
                        </p>
                    )}

                    {success && (
                        <p
                            role="status"
                            className="mt-3 text-sm font-medium text-green-600 dark:text-green-400"
                        >
                            {success}
                        </p>
                    )}
                    <InputError
                        message={pageErrors.order ?? item.errors.order}
                        className="mt-3"
                    />

                    {order.status === 'waiting_approval' && (
                        <Notice title="Menunggu persetujuan admin">
                            Diajukan oleh {order.review_requester ?? '-'}
                            {order.review_requested_at &&
                                ` pada ${formatDateWithTime(order.review_requested_at)}`}
                            .{' '}
                            {isAdmin
                                ? 'Periksa barang dan perkiraan harganya, lalu tandai dipesan setelah SP dikirim ke supplier.'
                                : 'Pemesanan ini tidak bisa diubah sampai admin memesan atau mengembalikannya.'}
                        </Notice>
                    )}

                    {order.status === 'draft' && order.review_note && (
                        <Notice tone="yellow" title="Dikembalikan oleh admin">
                            {order.review_note}
                        </Notice>
                    )}

                    {order.status === 'draft' && !isAdmin && (
                        <p className="mt-3 text-sm text-zinc-600 dark:text-zinc-400">
                            Draft ini dipakai bersama untuk supplier{' '}
                            {order.supplier?.name}. Tambahkan barang yang perlu
                            dipesan, lalu ajukan ke admin; admin melengkapi
                            harga dan mengirim SP.
                        </p>
                    )}

                    {['ordered', 'partially_received'].includes(
                        order.status,
                    ) && (
                        <Notice tone="zinc" title="Menunggu barang datang">
                            Stok bertambah saat barangnya dicatat di Penerimaan
                            Barang. Tekan Terima Barang untuk membuka penerimaan
                            yang terisi dari sisa pesanan.
                        </Notice>
                    )}

                    <div className="mt-6 space-y-5">
                        <Section title="Data Pemesanan">
                            <dl className="grid gap-x-5 gap-y-3 text-sm sm:grid-cols-2">
                                {details.map(([label, value, wide]) => (
                                    <div
                                        key={label}
                                        className={
                                            wide ? 'sm:col-span-2' : undefined
                                        }
                                    >
                                        <dt className="text-zinc-500 dark:text-zinc-400">
                                            {label}
                                        </dt>
                                        <dd className="whitespace-pre-line font-medium text-zinc-950 dark:text-white">
                                            {value || '-'}
                                        </dd>
                                    </div>
                                ))}
                            </dl>

                            {can.edit && (
                                <form onSubmit={saveNote} className="mt-4">
                                    <Field
                                        label="Catatan"
                                        htmlFor="note"
                                        error={header.errors.note}
                                    >
                                        <Textarea
                                            id="note"
                                            rows={2}
                                            maxLength={255}
                                            resizable={false}
                                            value={header.data.note}
                                            onChange={(e) =>
                                                header.setData(
                                                    'note',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Field>
                                    <Button
                                        type="submit"
                                        outline
                                        className="mt-3 cursor-pointer"
                                        disabled={
                                            header.processing || !header.isDirty
                                        }
                                    >
                                        Simpan Catatan
                                    </Button>
                                </form>
                            )}
                        </Section>

                        {can.edit && (
                            <Section
                                title={
                                    editing ? 'Ubah Barang' : 'Tambah Barang'
                                }
                            >
                                <form id="item-form" onSubmit={saveItem}>
                                    <div className="grid gap-x-5 gap-y-4 sm:grid-cols-2 lg:grid-cols-4">
                                        <div className="sm:col-span-2 lg:col-span-4">
                                            <Field
                                                label="Produk"
                                                htmlFor="product"
                                                required={!editing}
                                                error={item.errors.product_id}
                                            >
                                                {editing ? (
                                                    <Input
                                                        id="product"
                                                        value={
                                                            editing.product
                                                                ?.name ?? ''
                                                        }
                                                        disabled
                                                        readOnly
                                                    />
                                                ) : (
                                                    <ProductSelect
                                                        ref={productSelectRef}
                                                        includeInactive={
                                                            isAdmin
                                                        }
                                                        onChange={selectProduct}
                                                    />
                                                )}
                                            </Field>
                                            {selected && (
                                                <p className="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                                                    Stok sekarang:{' '}
                                                    {formatNumber(
                                                        selected.stock ?? 0,
                                                    )}{' '}
                                                    {baseUnit}
                                                    {formatStockBreakdown(
                                                        selected.stock,
                                                        baseUnit,
                                                        selected.packages,
                                                    ) &&
                                                        ` (${formatStockBreakdown(selected.stock, baseUnit, selected.packages)})`}
                                                </p>
                                            )}
                                            <OtherOrders orders={otherOrders} />
                                        </div>
                                        <Field
                                            label="Satuan"
                                            htmlFor="product_unit_id"
                                            error={item.errors.product_unit_id}
                                        >
                                            <Select
                                                id="product_unit_id"
                                                value={
                                                    item.data.product_unit_id
                                                }
                                                disabled={!selected}
                                                onChange={(e) =>
                                                    setUnit(e.target.value)
                                                }
                                            >
                                                <option value="">
                                                    {baseUnit}
                                                </option>
                                                {unitOptions.map((option) => (
                                                    <option
                                                        key={option.id}
                                                        value={option.id}
                                                    >
                                                        {option.unit} (
                                                        {formatNumber(
                                                            option.factor,
                                                        )}{' '}
                                                        {baseUnit})
                                                    </option>
                                                ))}
                                            </Select>
                                        </Field>
                                        <Field
                                            label="Jumlah"
                                            htmlFor="quantity"
                                            required
                                            error={item.errors.quantity}
                                        >
                                            <Input
                                                id="quantity"
                                                type="number"
                                                min="1"
                                                step="1"
                                                required
                                                value={item.data.quantity}
                                                onChange={(e) =>
                                                    item.setData(
                                                        'quantity',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                            {factor > 1 &&
                                                Number(item.data.quantity) >
                                                    0 && (
                                                    <p className="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                                        ={' '}
                                                        {formatNumber(
                                                            Number(
                                                                item.data
                                                                    .quantity,
                                                            ) * factor,
                                                        )}{' '}
                                                        {baseUnit}
                                                    </p>
                                                )}
                                        </Field>
                                        {isAdmin && (
                                            <Field
                                                label={`Perkiraan Harga per ${chosenPackage?.unit ?? baseUnit}`}
                                                htmlFor="purchase_price"
                                                error={
                                                    item.errors.purchase_price
                                                }
                                            >
                                                <PriceInput
                                                    id="purchase_price"
                                                    type="number"
                                                    min="0"
                                                    step="any"
                                                    value={
                                                        item.data.purchase_price
                                                    }
                                                    onChange={(e) =>
                                                        item.setData(
                                                            'purchase_price',
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                            </Field>
                                        )}
                                        <Field
                                            label="Keterangan"
                                            htmlFor="item_note"
                                            error={item.errors.note}
                                            className={
                                                isAdmin
                                                    ? undefined
                                                    : 'lg:col-span-2'
                                            }
                                        >
                                            <Input
                                                id="item_note"
                                                maxLength={255}
                                                value={item.data.note}
                                                onChange={(e) =>
                                                    item.setData(
                                                        'note',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                    </div>
                                    {!isAdmin && (
                                        <p className="mt-3 text-xs text-zinc-500 dark:text-zinc-400">
                                            Harga diisi oleh admin.
                                        </p>
                                    )}
                                    <Button
                                        type="submit"
                                        className="mt-4 cursor-pointer"
                                        disabled={
                                            item.processing ||
                                            (!editing &&
                                                item.data.product_id === '')
                                        }
                                    >
                                        {editing
                                            ? 'Simpan Perubahan'
                                            : 'Tambah ke Daftar'}
                                    </Button>
                                    {editing && (
                                        <Button
                                            type="button"
                                            plain
                                            className="ml-2 mt-4 cursor-pointer"
                                            onClick={resetItemForm}
                                        >
                                            Batal Ubah
                                        </Button>
                                    )}
                                </form>
                            </Section>
                        )}

                        <Section
                            title={`Daftar Barang (${order.items.length})`}
                        >
                            {order.items.length === 0 ? (
                                <p className="text-sm text-zinc-500 dark:text-zinc-400">
                                    Belum ada barang.
                                </p>
                            ) : (
                                <Table className="[--gutter:theme(spacing.4)]">
                                    <TableHead>
                                        <TableRow>
                                            <TableHeader>#</TableHeader>
                                            <TableHeader>Produk</TableHeader>
                                            <TableHeader className="text-right">
                                                Stok Sekarang
                                            </TableHeader>
                                            <TableHeader className="text-right">
                                                Jumlah Dipesan
                                            </TableHeader>
                                            {order.has_number && (
                                                <TableHeader className="text-right">
                                                    Diterima
                                                </TableHeader>
                                            )}
                                            {isAdmin && (
                                                <>
                                                    <TableHeader className="text-right">
                                                        Perkiraan Harga
                                                    </TableHeader>
                                                    <TableHeader className="text-right">
                                                        Subtotal
                                                    </TableHeader>
                                                </>
                                            )}
                                            {can.edit && (
                                                <TableHeader className="w-px">
                                                    <span className="sr-only">
                                                        Aksi
                                                    </span>
                                                </TableHeader>
                                            )}
                                        </TableRow>
                                    </TableHead>
                                    <TableBody>
                                        {order.items.map((row, index) => (
                                            <TableRow key={row.id}>
                                                <TableCell className="align-top text-zinc-500 dark:text-zinc-400">
                                                    {index + 1}
                                                </TableCell>
                                                <TableCell className="whitespace-normal align-top">
                                                    <span className="font-medium text-zinc-950 dark:text-white">
                                                        {row.product?.name}
                                                    </span>
                                                    {row.product?.deleted && (
                                                        <span className="ml-1 text-xs font-semibold text-red-600 dark:text-red-400">
                                                            (dihapus)
                                                        </span>
                                                    )}
                                                    {row.product?.status ===
                                                        'inactive' && (
                                                        <span className="ml-1 text-xs font-semibold text-yellow-700 dark:text-yellow-300">
                                                            (nonaktif)
                                                        </span>
                                                    )}
                                                    {row.note && (
                                                        <p className="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                                            {row.note}
                                                        </p>
                                                    )}
                                                    <OtherOrders
                                                        orders={
                                                            row.other_orders
                                                        }
                                                    />
                                                </TableCell>
                                                <TableCell className="text-right align-top">
                                                    {formatNumber(
                                                        row.product?.stock ?? 0,
                                                    )}{' '}
                                                    {row.product?.unit}
                                                    {formatStockBreakdown(
                                                        row.product?.stock,
                                                        row.product?.unit,
                                                        row.product?.packages,
                                                    ) && (
                                                        <p className="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                                            {formatStockBreakdown(
                                                                row.product
                                                                    ?.stock,
                                                                row.product
                                                                    ?.unit,
                                                                row.product
                                                                    ?.packages,
                                                            )}
                                                        </p>
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-right align-top">
                                                    {formatNumber(row.quantity)}{' '}
                                                    {row.unit}
                                                    {row.unit_factor > 1 && (
                                                        <p className="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                                            ={' '}
                                                            {formatNumber(
                                                                row.quantity *
                                                                    row.unit_factor,
                                                            )}{' '}
                                                            {row.product?.unit}
                                                        </p>
                                                    )}
                                                    {row.missing_package && (
                                                        <p className="mt-1 text-xs font-medium text-red-600 dark:text-red-400">
                                                            Kemasan ini sudah
                                                            dihapus dari produk;
                                                            ubah satuannya.
                                                        </p>
                                                    )}
                                                </TableCell>
                                                {order.has_number && (
                                                    <TableCell className="text-right align-top">
                                                        <ReceivedAmount
                                                            row={row}
                                                        />
                                                    </TableCell>
                                                )}
                                                {isAdmin && (
                                                    <>
                                                        <TableCell className="text-right align-top">
                                                            {rupiahOrDash(
                                                                row.purchase_price,
                                                            )}
                                                        </TableCell>
                                                        <TableCell className="text-right align-top">
                                                            {row.purchase_price !==
                                                            null
                                                                ? formatRupiah(
                                                                      row.quantity *
                                                                          Number(
                                                                              row.purchase_price,
                                                                          ),
                                                                  )
                                                                : '-'}
                                                        </TableCell>
                                                    </>
                                                )}
                                                {can.edit && (
                                                    <TableCell className="w-px align-top">
                                                        <div className="inline-flex items-center gap-2">
                                                            <Button
                                                                outline
                                                                className="size-9 shrink-0 cursor-pointer !p-0"
                                                                aria-label={`Ubah ${row.product?.name}`}
                                                                title="Ubah barang"
                                                                onClick={() =>
                                                                    startEdit(
                                                                        row,
                                                                    )
                                                                }
                                                            >
                                                                <PencilSquareIcon
                                                                    aria-hidden="true"
                                                                    className="size-4"
                                                                />
                                                            </Button>
                                                            <Button
                                                                outline
                                                                disabled={
                                                                    editing !==
                                                                    null
                                                                }
                                                                className={`size-9 shrink-0 !p-0 text-red-500 dark:text-red-400 ${editing ? 'cursor-not-allowed' : 'cursor-pointer'}`}
                                                                aria-label={`Hapus ${row.product?.name}`}
                                                                title={
                                                                    editing
                                                                        ? 'Selesaikan atau batalkan ubah barang dulu'
                                                                        : 'Hapus barang'
                                                                }
                                                                onClick={() =>
                                                                    removeItem(
                                                                        row,
                                                                    )
                                                                }
                                                            >
                                                                <TrashIcon
                                                                    aria-hidden="true"
                                                                    className="size-4"
                                                                />
                                                            </Button>
                                                        </div>
                                                    </TableCell>
                                                )}
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                            {isAdmin && summary && order.items.length > 0 && (
                                <div className="mt-4 text-right text-sm">
                                    <p className="font-semibold text-zinc-950 dark:text-white">
                                        Perkiraan total:{' '}
                                        {formatRupiah(summary.estimated_total)}
                                    </p>
                                    {summary.unpriced > 0 && (
                                        <p className="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                            {summary.unpriced} barang belum ada
                                            perkiraan harganya (tidak dihitung).
                                        </p>
                                    )}
                                    <p className="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                        Harga akhir mengikuti faktur dari
                                        supplier.
                                    </p>
                                </div>
                            )}
                        </Section>

                        {order.receipts.length > 0 && (
                            <Section
                                title={`Penerimaan Barang (${order.receipts.length})`}
                            >
                                <Table className="[--gutter:theme(spacing.4)]">
                                    <TableHead>
                                        <TableRow>
                                            <TableHeader>Nomor</TableHeader>
                                            <TableHeader>Tanggal</TableHeader>
                                            <TableHeader>
                                                No. Faktur
                                            </TableHeader>
                                            <TableHeader>Petugas</TableHeader>
                                            <TableHeader>Status</TableHeader>
                                            <TableHeader className="w-px">
                                                <span className="sr-only">
                                                    Aksi
                                                </span>
                                            </TableHeader>
                                        </TableRow>
                                    </TableHead>
                                    <TableBody>
                                        {order.receipts.map((receipt) => (
                                            <TableRow key={receipt.id}>
                                                <TableCell className="font-medium text-zinc-950 dark:text-white">
                                                    {receipt.number}
                                                </TableCell>
                                                <TableCell>
                                                    {formatDate(
                                                        receipt.event_date,
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    {receipt.reference_number ??
                                                        '-'}
                                                </TableCell>
                                                <TableCell>
                                                    {receipt.user ?? '-'}
                                                </TableCell>
                                                <TableCell>
                                                    <span
                                                        className={`${badgeClass} ${receiptStatusClass[receipt.status] ?? receiptStatusClass.draft}`}
                                                    >
                                                        {receipt.status_label}
                                                    </span>
                                                </TableCell>
                                                <TableCell className="w-px text-right">
                                                    {receipt.can_open && (
                                                        <Button
                                                            plain
                                                            href={route(
                                                                'stock-events.show',
                                                                receipt.id,
                                                            )}
                                                            className="cursor-pointer"
                                                        >
                                                            Buka
                                                        </Button>
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                                <p className="mt-3 text-xs text-zinc-500 dark:text-zinc-400">
                                    Hanya penerimaan yang sudah disetujui yang
                                    dihitung sebagai barang diterima.
                                </p>
                            </Section>
                        )}

                        {(can.submit ||
                            can.return ||
                            can.order ||
                            can.close ||
                            can.cancel ||
                            can.receive) && (
                            <div className="flex flex-wrap justify-end gap-3">
                                {can.cancel && (
                                    <Button
                                        outline
                                        className="cursor-pointer text-red-600 dark:text-red-400"
                                        onClick={() => openConfirm('cancel')}
                                    >
                                        {order.status === 'draft'
                                            ? 'Batalkan Draft'
                                            : 'Batalkan Pemesanan'}
                                    </Button>
                                )}
                                {can.return && (
                                    <Button
                                        outline
                                        className="cursor-pointer"
                                        onClick={() => openConfirm('return')}
                                    >
                                        Kembalikan ke Kasir
                                    </Button>
                                )}
                                {can.close && (
                                    <Button
                                        outline
                                        className="cursor-pointer"
                                        onClick={() => openConfirm('close')}
                                    >
                                        Tutup Pemesanan
                                    </Button>
                                )}
                                {can.submit && (
                                    <Button
                                        className="cursor-pointer"
                                        disabled={order.items.length === 0}
                                        onClick={() => openConfirm('submit')}
                                    >
                                        Ajukan ke Admin
                                    </Button>
                                )}
                                {can.order && (
                                    <Button
                                        className="cursor-pointer"
                                        disabled={order.items.length === 0}
                                        onClick={() => openConfirm('order')}
                                    >
                                        Tandai Dipesan
                                    </Button>
                                )}
                                {can.receive && (
                                    <Button
                                        className="cursor-pointer"
                                        disabled={receiving}
                                        onClick={receive}
                                    >
                                        Terima Barang
                                    </Button>
                                )}
                            </div>
                        )}
                    </div>
                </div>
            </AdminLayout>

            <Dialog open={confirm !== null} onClose={closeConfirm}>
                <form onSubmit={runAction}>
                    <DialogTitle>{confirmText?.title}</DialogTitle>
                    <DialogBody>
                        <p className="text-sm text-zinc-600 dark:text-zinc-300">
                            {confirmText?.body}
                        </p>

                        {confirm === 'order' && (
                            <Field
                                label="Tanggal SP"
                                htmlFor="order_date"
                                required
                                error={action.errors.order_date}
                                className="mt-4"
                            >
                                <Input
                                    id="order_date"
                                    type="date"
                                    required
                                    max={today}
                                    value={action.data.order_date}
                                    onChange={(e) =>
                                        action.setData(
                                            'order_date',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                        )}

                        {confirm === 'order' && (
                            <Field
                                label="Apoteker Penanda Tangan SP"
                                htmlFor="pharmacist_id"
                                error={action.errors.pharmacist_id}
                                className="mt-4"
                            >
                                <Select
                                    id="pharmacist_id"
                                    value={action.data.pharmacist_id}
                                    onChange={(e) =>
                                        action.setData(
                                            'pharmacist_id',
                                            e.target.value,
                                        )
                                    }
                                >
                                    <option value="">
                                        Kosongkan (tulis tangan di SP)
                                    </option>
                                    {pharmacists.map((pharmacist) => (
                                        <option
                                            key={pharmacist.id}
                                            value={pharmacist.id}
                                        >
                                            {pharmacistLabel(pharmacist)}
                                        </option>
                                    ))}
                                </Select>
                                {pharmacists.length === 0 && (
                                    <p className="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                                        Belum ada apoteker aktif. Tambahkan di
                                        menu Apoteker agar nama dan SIPA
                                        tercetak di SP.
                                    </p>
                                )}
                            </Field>
                        )}

                        {confirm === 'return' && (
                            <Field
                                label="Catatan untuk kasir"
                                htmlFor="review_note"
                                error={action.errors.review_note}
                                className="mt-4"
                            >
                                <Textarea
                                    id="review_note"
                                    rows={3}
                                    maxLength={255}
                                    resizable={false}
                                    value={action.data.review_note}
                                    onChange={(e) =>
                                        action.setData(
                                            'review_note',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                        )}

                        {confirm === 'close' && (
                            <Field
                                label="Alasan ditutup"
                                htmlFor="close_note"
                                error={action.errors.close_note}
                                className="mt-4"
                            >
                                <Textarea
                                    id="close_note"
                                    rows={3}
                                    maxLength={255}
                                    resizable={false}
                                    placeholder="Misal: stok di PBF kosong"
                                    value={action.data.close_note}
                                    onChange={(e) =>
                                        action.setData(
                                            'close_note',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                        )}

                        {action.errors.order && (
                            <p className="mt-3 text-sm font-medium text-red-600 dark:text-red-400">
                                {action.errors.order}
                            </p>
                        )}
                    </DialogBody>
                    <DialogActions>
                        <Button plain type="button" onClick={closeConfirm}>
                            Kembali
                        </Button>
                        <Button
                            type="submit"
                            className="cursor-pointer"
                            disabled={action.processing}
                        >
                            {confirmText?.button}
                        </Button>
                    </DialogActions>
                </form>
            </Dialog>
        </>
    );
}
