import RequiredMark from '@/Components/RequiredMark';
import { Head, router, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import BackButton from '@/Components/BackButton';
import InputError from '@/Components/InputError';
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
import PriceInput from '@/Pages/Products/Components/PriceInput';
import SupplierSelect from '@/Pages/Products/Components/SupplierSelect';
import ProductSelect from '@/Pages/Pos/Components/ProductSelect';
import { formatDate, formatDateWithTime, formatRupiah } from '@/utils.js';

const badgeClass =
    'inline-flex items-center rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset';

const statusClass = {
    draft: 'bg-yellow-50 text-yellow-800 ring-yellow-600/20 dark:bg-yellow-500/10 dark:text-yellow-200 dark:ring-yellow-500/30',
    waiting_approval:
        'bg-blue-50 text-blue-700 ring-blue-600/20 dark:bg-blue-500/10 dark:text-blue-300 dark:ring-blue-500/30',
    completed:
        'bg-green-50 text-green-700 ring-green-600/20 dark:bg-green-500/10 dark:text-green-300 dark:ring-green-500/30',
    cancelled:
        'bg-zinc-50 text-zinc-600 ring-zinc-500/20 dark:bg-white/5 dark:text-zinc-300 dark:ring-white/10',
};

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

// Margin of a sell price on the purchase price; note says where the sell
// price comes from when no new one is typed in.
function MarginHint({ sell, buy, note = '' }) {
    if (sell === null || Number.isNaN(sell) || !(buy > 0)) {
        return null;
    }

    const margin = sell - buy;

    return (
        <p className="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
            Margin {formatRupiah(margin)} ({((margin / buy) * 100).toFixed(1)}
            %){note}
        </p>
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

// The purchase price an admin approves a line with: the line's own (set
// through the edit form), else the latest purchase price of the product.
const purchasePrice = (row) =>
    row.purchase_price ?? row.last_purchase_price ?? null;

const roundPrice = (value) => Math.round(value * 100) / 100;
const formatNumber = (value) => Number(value).toLocaleString('id-ID');

// A base-unit amount of an order line, also in the line's unit when it fits
// whole packages of it.
const formatOrderAmount = (amount, line) => {
    const base = `${formatNumber(amount)} ${line.base_unit ?? ''}`.trim();

    if (line.unit_factor > 1 && amount > 0 && amount % line.unit_factor === 0) {
        return `${formatNumber(amount / line.unit_factor)} ${line.unit} (${base})`;
    }

    return base;
};

const orderFlagLabel = {
    outside: 'Di luar pesanan',
    over: 'Melebihi pesanan',
};

export default function StockEventShow({
    event,
    isAdmin,
    customerTypes = [],
    orderOptions = [],
    typeLabel,
    statuses,
    success,
}) {
    const isDraft = event.status === 'draft';
    const isWaiting = event.status === 'waiting_approval';
    const isOpen = isDraft || isWaiting;
    // A receipt waiting for approval is the admin's to change.
    const canEdit = isDraft || (isWaiting && isAdmin);
    const [confirm, setConfirm] = useState(null); // 'complete' | 'cancel' | 'submit'
    const [selected, setSelected] = useState(null);
    const [editing, setEditing] = useState(null);
    // Customer types whose sell price the admin typed (or the line already
    // had); only those are sent, so a type following the general price keeps
    // following it.
    const [touchedTypes, setTouchedTypes] = useState({});
    const productSelectRef = useRef(null);
    const [actionError, setActionError] = useState(null);

    const header = useForm({
        supplier_id: event.supplier_id ?? '',
        // The purchase order received; its supplier is the receipt's.
        purchase_order_id: event.purchase_order_id ?? '',
        reference_number: event.reference_number ?? '',
        event_date: event.event_date,
        note: event.note ?? '',
    });

    const item = useForm({
        product_id: '',
        // A package of the product, or '' for its base unit.
        product_unit_id: '',
        batch_number: '',
        expire_date: '',
        quantity: '',
        purchase_price: '',
        sell_price: '',
        // { customer_type_id: price } for the non-default customer types.
        type_sell_prices: {},
    });

    const saveHeader = (e) => {
        e.preventDefault();
        header.patch(route('stock-events.update', event.id), {
            preserveScroll: true,
            // The saved values become the new baseline for isDirty.
            onSuccess: () => header.setDefaults(),
        });
    };

    const resetItemForm = () => {
        item.reset();
        item.clearErrors();
        setEditing(null);
        setSelected(null);
        setTouchedTypes({});
        productSelectRef.current?.reset();
    };

    // The sell prices the form starts with: the product's current ones.
    const currentSellPrices = (product) => ({
        sell_price: product?.general_sell_price ?? '',
        type_sell_prices: Object.fromEntries(
            customerTypes.map((type) => [
                type.id,
                product?.sell_prices?.[type.id] ??
                    product?.general_sell_price ??
                    '',
            ]),
        ),
    });

    const sameNumber = (a, b) =>
        a !== '' && a !== null && b !== null && Number(a) === Number(b);

    const addItem = (e) => {
        e.preventDefault();

        const options = { preserveScroll: true, onSuccess: resetItemForm };

        // Prices are the admin's: a cashier's line goes without them. The
        // prefilled current prices are no change: the general one is only
        // sent when it differs, a type's only when the admin typed it.
        item.transform((data) =>
            isAdmin
                ? {
                      ...data,
                      sell_price: sameNumber(
                          data.sell_price,
                          selected?.general_sell_price ?? null,
                      )
                          ? ''
                          : data.sell_price,
                      type_sell_prices: Object.fromEntries(
                          Object.entries(data.type_sell_prices ?? {}).filter(
                              ([typeId]) => touchedTypes[typeId],
                          ),
                      ),
                  }
                : {
                      ...data,
                      purchase_price: undefined,
                      sell_price: undefined,
                      type_sell_prices: undefined,
                  },
        );

        if (editing) {
            item.patch(
                route('stock-events.items.update', [event.id, editing.id]),
                options,
            );
        } else {
            item.post(route('stock-events.items.store', event.id), options);
        }
    };

    // Load a line into the form below to change it; the product stays.
    const startEdit = (row) => {
        item.clearErrors();
        item.setData({
            product_id: row.product_id,
            product_unit_id: row.product_unit_id ?? '',
            batch_number: row.batch_number,
            expire_date: row.expire_date ?? '',
            quantity: row.quantity,
            purchase_price: row.purchase_price ?? row.last_purchase_price ?? '',
            // The line's new prices, else the current ones. Only the active
            // types the form shows: a price for a type deactivated since then
            // is dropped instead of refused on save.
            sell_price: row.sell_price ?? row.current_sell_price ?? '',
            type_sell_prices: Object.fromEntries(
                customerTypes.map((type) => [
                    type.id,
                    row.type_sell_prices?.[type.id] ??
                        row.current_type_sell_prices?.[type.id] ??
                        '',
                ]),
            ),
        });
        setTouchedTypes(
            Object.fromEntries(
                customerTypes
                    .filter(
                        (type) =>
                            row.type_sell_prices?.[type.id] !== undefined &&
                            row.type_sell_prices?.[type.id] !== null,
                    )
                    .map((type) => [type.id, true]),
            ),
        );
        setEditing(row);
        // The line's product has no prices of its own; the admin's line
        // carries the current ones for the hints below the price fields.
        setSelected(
            row.product
                ? {
                      ...row.product,
                      packages: row.packages,
                      purchase_price: row.base_purchase_price,
                      general_sell_price: row.current_sell_price,
                      sell_prices: row.current_type_sell_prices,
                      own_sell_prices: row.own_type_sell_prices,
                  }
                : null,
        );
        document
            .getElementById('item-form')
            ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    };

    // Receive an order line: its product, in the unit it was ordered in when
    // what is left fits whole packages (else in the base unit), with what is
    // left and, for an admin, the order's estimated price.
    const receiveLine = (line) => {
        if (!line.product) {
            return;
        }

        resetItemForm();
        productSelectRef.current?.select(line.product);

        const pkg =
            line.product.packages?.find(
                (option) => option.id === line.product_unit_id,
            ) ?? null;
        const inPackage = pkg !== null && line.remaining % pkg.factor === 0;
        const units = inPackage ? pkg.factor : 1;
        const basePrice =
            line.purchase_price !== null && line.purchase_price !== undefined
                ? Number(line.purchase_price) / line.unit_factor
                : null;

        item.setData((data) => ({
            ...data,
            product_unit_id: inPackage ? pkg.id : '',
            quantity: line.remaining / units,
            purchase_price:
                isAdmin && basePrice !== null
                    ? roundPrice(basePrice * units)
                    : isAdmin &&
                        line.product.purchase_price !== null &&
                        line.product.purchase_price !== undefined
                      ? roundPrice(Number(line.product.purchase_price) * units)
                      : data.purchase_price,
        }));

        document
            .getElementById('item-form')
            ?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    };

    // The order the header form points at, for its supplier.
    const chosenOrder =
        orderOptions.find(
            (option) => option.id === Number(header.data.purchase_order_id),
        ) ?? null;

    const removeItem = (row) => {
        router.delete(route('stock-events.items.destroy', [event.id, row.id]), {
            preserveScroll: true,
        });
    };

    const runAction = () => {
        const name = confirm;

        // Approving sends the purchase prices the list shows; a line without
        // one (no price of its own and no latest price) is refused by the
        // server and is priced through the edit form.
        const payload =
            name === 'complete'
                ? {
                      purchase_prices: Object.fromEntries(
                          event.items
                              .filter((row) => purchasePrice(row) !== null)
                              .map((row) => [row.id, purchasePrice(row)]),
                      ),
                  }
                : {};

        const post = () =>
            router.post(route(`stock-events.${name}`, event.id), payload, {
                preserveScroll: true,
                onSuccess: () => setConfirm(null),
                onError: (errors) =>
                    setActionError(
                        errors.event ??
                            (Object.keys(errors).some((key) =>
                                key.startsWith('purchase_prices'),
                            )
                                ? 'Periksa harga beli di daftar barang; ubah lewat tombol ubah.'
                                : 'Gagal memproses penerimaan.'),
                    ),
            });

        // Unsaved changes to the receipt data are saved first, so completing
        // or submitting never drops a supplier or invoice number typed in
        // but not saved.
        if ((name === 'complete' || name === 'submit') && header.isDirty) {
            header.patch(route('stock-events.update', event.id), {
                preserveScroll: true,
                onSuccess: () => {
                    header.setDefaults();
                    post();
                },
                onError: () => {
                    setActionError(
                        'Data penerimaan belum valid. Periksa isian di bagian Data Penerimaan.',
                    );
                },
            });

            return;
        }

        post();
    };

    const closeConfirm = () => {
        setConfirm(null);
        setActionError(null);
    };

    // The admin's total, from the prices in the list (while open) or saved.
    const priceOf = (row) => (isOpen ? purchasePrice(row) : row.purchase_price);
    const total = event.items.reduce(
        (sum, row) => sum + row.quantity * Number(priceOf(row) || 0),
        0,
    );

    // The unit the line is received in: a package of the product, else its
    // base unit. Quantity and purchase price are per that unit.
    const packages = selected?.packages ?? [];
    const chosenPackage =
        packages.find(
            (option) => option.id === Number(item.data.product_unit_id),
        ) ?? null;
    const factor = chosenPackage?.factor ?? 1;
    const baseUnit = selected?.unit ?? 'satuan dasar';
    const lineUnit = chosenPackage?.unit ?? baseUnit;
    // The latest purchase price per base unit, in the given number of base units.
    const lastPurchasePrice = (units) =>
        selected?.purchase_price !== null &&
        selected?.purchase_price !== undefined
            ? roundPrice(Number(selected.purchase_price) * units)
            : null;
    // Switching the unit rescales a purchase price that is still the
    // prefilled latest one.
    const setUnit = (value) => {
        const next =
            packages.find((option) => option.id === Number(value)) ?? null;

        item.setData((data) => {
            const prefilled = lastPurchasePrice(factor);
            const untouched =
                data.purchase_price === '' ||
                (prefilled !== null &&
                    Number(data.purchase_price) === prefilled);

            return {
                ...data,
                product_unit_id: next ? next.id : '',
                purchase_price:
                    isAdmin && untouched && prefilled !== null
                        ? lastPurchasePrice(next?.factor ?? 1)
                        : data.purchase_price,
            };
        });
    };

    // Margin on the purchase price per base unit (the unit sell prices are
    // in), using the new sell price when one is typed, else the product's
    // current one.
    const buy = Number(item.data.purchase_price) / factor;
    const typeSellPrice = (typeId) =>
        item.data.type_sell_prices?.[typeId] ?? '';
    // A type without a price of its own follows the general price, also the
    // new one typed in here once the receipt is completed.
    const followsGeneral = (typeId) =>
        selected !== null &&
        (selected.own_sell_prices?.[typeId] === undefined ||
            selected.own_sell_prices?.[typeId] === null);
    const setTypeSellPrice = (typeId, value) => {
        setTouchedTypes((current) => ({ ...current, [typeId]: true }));
        item.setData((data) => ({
            ...data,
            type_sell_prices: { ...data.type_sell_prices, [typeId]: value },
        }));
    };
    // A type that follows the general price and was not typed in shows the
    // new general price, which is what it gets once the receipt completes.
    const setSellPrice = (value) =>
        item.setData((data) => ({
            ...data,
            sell_price: value,
            type_sell_prices: Object.fromEntries(
                customerTypes.map((type) => [
                    type.id,
                    !touchedTypes[type.id] && followsGeneral(type.id)
                        ? value
                        : (data.type_sell_prices?.[type.id] ?? ''),
                ]),
            ),
        }));
    // The new prices for the other types of a line, as "Medis: Rp 7.500".
    const rupiahOrDash = (value) =>
        value === null || value === undefined || value === ''
            ? '-'
            : formatRupiah(value);
    // A line's sell prices once the receipt completes: its new price, else
    // the current one. A type without a price of its own follows the general
    // price, also a new one.
    const generalSellAfter = (row) =>
        row.sell_price ?? row.current_sell_price ?? null;
    const typeSellAfter = (row, typeId) => {
        const own = row.type_sell_prices?.[typeId];

        if (own !== undefined && own !== null) {
            return own;
        }

        const followsGeneralPrice =
            row.own_type_sell_prices?.[typeId] === undefined ||
            row.own_type_sell_prices?.[typeId] === null;

        return followsGeneralPrice && row.sell_price !== null
            ? row.sell_price
            : (row.current_type_sell_prices?.[typeId] ?? null);
    };
    const typeSellPriceLabels = (row) =>
        customerTypes
            .filter(
                (type) =>
                    row.type_sell_prices?.[type.id] !== undefined &&
                    row.type_sell_prices?.[type.id] !== null,
            )
            .map(
                (type) =>
                    `${type.name}: ${formatRupiah(row.type_sell_prices[type.id])}`,
            );

    return (
        <>
            <Head title={`${typeLabel} ${event.number}`} />

            <AdminLayout>
                <div className="mx-auto max-w-5xl">
                    <BackButton link={route('stock-events.index')} />

                    <div className="mt-5 flex flex-wrap items-center gap-3">
                        <Heading>
                            {typeLabel} {event.number}
                        </Heading>
                        <span
                            className={`${badgeClass} ${statusClass[event.status]}`}
                        >
                            {statuses[event.status]}
                        </span>
                    </div>

                    {success && (
                        <p
                            role="status"
                            className="mt-3 text-sm font-medium text-green-600 dark:text-green-400"
                        >
                            {success}
                        </p>
                    )}
                    <InputError
                        message={
                            item.errors.event ??
                            header.errors.event ??
                            undefined
                        }
                        className="mt-3"
                    />

                    {isWaiting && (
                        <div
                            className="mt-3 border-l-4 border-blue-500 bg-blue-50 p-3 text-sm text-blue-900 dark:bg-blue-950/40 dark:text-blue-200"
                            role="status"
                        >
                            <p className="font-semibold">
                                Menunggu persetujuan admin
                            </p>
                            <p className="mt-1">
                                Diajukan oleh {event.review_requester ?? '-'}
                                {event.review_requested_at &&
                                    ` pada ${formatDateWithTime(event.review_requested_at)}`}
                                .{' '}
                                {isAdmin
                                    ? 'Periksa barangnya. Harga beli memakai harga beli terakhir; ubah harga lewat tombol ubah di tiap baris, lalu setujui.'
                                    : 'Stok bertambah setelah admin menyetujui. Penerimaan ini tidak bisa diubah lagi.'}
                            </p>
                        </div>
                    )}

                    {isDraft && !isAdmin && (
                        <p className="mt-3 text-sm text-zinc-600 dark:text-zinc-400">
                            Catat barang yang datang tanpa harga. Setelah
                            selesai, ajukan ke admin; admin mengisi harga beli
                            dan menyetujui penerimaan.
                        </p>
                    )}

                    <div className="mt-6 space-y-5">
                        {canEdit ? (
                            <Section title="Data Penerimaan">
                                <form onSubmit={saveHeader}>
                                    <div className="grid gap-x-5 gap-y-4 sm:grid-cols-2">
                                        <Field
                                            label="Pemesanan"
                                            htmlFor="purchase_order_id"
                                            error={
                                                header.errors.purchase_order_id
                                            }
                                        >
                                            <Select
                                                id="purchase_order_id"
                                                value={
                                                    header.data
                                                        .purchase_order_id
                                                }
                                                onChange={(e) =>
                                                    header.setData(
                                                        'purchase_order_id',
                                                        e.target.value,
                                                    )
                                                }
                                            >
                                                <option value="">
                                                    Tanpa pemesanan
                                                </option>
                                                {orderOptions.map((option) => (
                                                    <option
                                                        key={option.id}
                                                        value={option.id}
                                                    >
                                                        {option.number} —{' '}
                                                        {option.supplier ?? '-'}{' '}
                                                        ({option.status})
                                                    </option>
                                                ))}
                                            </Select>
                                        </Field>
                                        <Field
                                            label="Supplier"
                                            htmlFor="supplier_id"
                                            error={header.errors.supplier_id}
                                        >
                                            {chosenOrder ? (
                                                // The order's supplier, saved with it.
                                                <Input
                                                    id="supplier_id"
                                                    value={
                                                        chosenOrder.supplier ??
                                                        ''
                                                    }
                                                    disabled
                                                    readOnly
                                                />
                                            ) : (
                                                <SupplierSelect
                                                    // Remounted when an order is let go, with its supplier kept.
                                                    key={
                                                        event.purchase_order_id ??
                                                        'none'
                                                    }
                                                    id="supplier_id"
                                                    placeholder="Ketik nama supplier (kosongkan bila tanpa supplier)"
                                                    initialName={
                                                        event.supplier?.name ??
                                                        ''
                                                    }
                                                    clearOnType
                                                    onChange={(id) =>
                                                        header.setData(
                                                            'supplier_id',
                                                            id,
                                                        )
                                                    }
                                                />
                                            )}
                                        </Field>
                                        <Field
                                            label="Nomor Faktur / Surat Jalan"
                                            htmlFor="reference_number"
                                            error={
                                                header.errors.reference_number
                                            }
                                        >
                                            <Input
                                                id="reference_number"
                                                value={
                                                    header.data.reference_number
                                                }
                                                onChange={(e) =>
                                                    header.setData(
                                                        'reference_number',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                        <Field
                                            label="Tanggal Penerimaan"
                                            htmlFor="event_date"
                                            required
                                            error={header.errors.event_date}
                                        >
                                            <Input
                                                id="event_date"
                                                type="date"
                                                value={header.data.event_date}
                                                onChange={(e) =>
                                                    header.setData(
                                                        'event_date',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                        <div className="sm:col-span-2">
                                            <Field
                                                label="Catatan"
                                                htmlFor="note"
                                                error={header.errors.note}
                                            >
                                                <Textarea
                                                    id="note"
                                                    rows={3}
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
                                        </div>
                                    </div>
                                    <Button
                                        type="submit"
                                        className="mt-4 cursor-pointer"
                                        disabled={header.processing}
                                    >
                                        Simpan Data
                                    </Button>
                                </form>
                            </Section>
                        ) : (
                            <Section title="Data Penerimaan">
                                <dl className="grid gap-x-5 gap-y-3 text-sm sm:grid-cols-2">
                                    {[
                                        [
                                            'Pemesanan',
                                            event.purchase_order?.number,
                                        ],
                                        ['Supplier', event.supplier?.name],
                                        [
                                            'Nomor Faktur / Surat Jalan',
                                            event.reference_number,
                                        ],
                                        [
                                            'Tanggal Penerimaan',
                                            formatDate(event.event_date),
                                        ],
                                        ['Petugas', event.user?.name],
                                        ['Catatan', event.note, true],
                                    ].map(([label, value, wide]) => (
                                        <div
                                            key={label}
                                            className={
                                                wide
                                                    ? 'sm:col-span-2'
                                                    : undefined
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
                            </Section>
                        )}

                        {event.purchase_order && (
                            <Section
                                title={`Sisa Pesanan ${event.purchase_order.number}`}
                            >
                                {!event.purchase_order.awaiting_goods && (
                                    <p
                                        className="mb-3 border-l-4 border-amber-500 bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
                                        role="status"
                                    >
                                        Pemesanan ini sudah{' '}
                                        {event.purchase_order.status_label.toLowerCase()}
                                        .{' '}
                                        {isOpen
                                            ? 'Penerimaan tidak bisa disetujui selama masih terhubung; pilih "Tanpa pemesanan" di Data Penerimaan bila barangnya tetap diterima.'
                                            : ''}
                                    </p>
                                )}
                                <Table className="[--gutter:theme(spacing.4)]">
                                    <TableHead>
                                        <TableRow>
                                            <TableHeader>Produk</TableHeader>
                                            <TableHeader className="text-right">
                                                Dipesan
                                            </TableHeader>
                                            <TableHeader className="text-right">
                                                Sudah Diterima
                                            </TableHeader>
                                            {isOpen && (
                                                <TableHeader className="text-right">
                                                    Di Penerimaan Ini
                                                </TableHeader>
                                            )}
                                            <TableHeader className="text-right">
                                                Sisa
                                            </TableHeader>
                                            {canEdit && (
                                                <TableHeader className="w-px">
                                                    <span className="sr-only">
                                                        Aksi
                                                    </span>
                                                </TableHeader>
                                            )}
                                        </TableRow>
                                    </TableHead>
                                    <TableBody>
                                        {event.purchase_order.lines.map(
                                            (line) => (
                                                <TableRow key={line.id}>
                                                    <TableCell className="font-medium text-zinc-950 dark:text-white">
                                                        {line.product_name}
                                                    </TableCell>
                                                    <TableCell className="text-right">
                                                        {formatOrderAmount(
                                                            line.ordered,
                                                            line,
                                                        )}
                                                    </TableCell>
                                                    <TableCell className="text-right">
                                                        {formatOrderAmount(
                                                            line.received,
                                                            line,
                                                        )}
                                                    </TableCell>
                                                    {isOpen && (
                                                        <TableCell className="text-right">
                                                            {formatOrderAmount(
                                                                line.in_receipt,
                                                                line,
                                                            )}
                                                        </TableCell>
                                                    )}
                                                    <TableCell
                                                        className={`text-right font-medium ${
                                                            line.remaining > 0
                                                                ? 'text-zinc-950 dark:text-white'
                                                                : 'text-green-700 dark:text-green-400'
                                                        }`}
                                                    >
                                                        {line.remaining > 0
                                                            ? formatOrderAmount(
                                                                  line.remaining,
                                                                  line,
                                                              )
                                                            : 'Lengkap'}
                                                    </TableCell>
                                                    {canEdit && (
                                                        <TableCell className="w-px text-right">
                                                            {line.remaining >
                                                                0 &&
                                                                line.product &&
                                                                !editing && (
                                                                    <Button
                                                                        outline
                                                                        type="button"
                                                                        className="cursor-pointer"
                                                                        onClick={() =>
                                                                            receiveLine(
                                                                                line,
                                                                            )
                                                                        }
                                                                        aria-label={`Terima ${line.product_name}`}
                                                                    >
                                                                        Terima
                                                                    </Button>
                                                                )}
                                                        </TableCell>
                                                    )}
                                                </TableRow>
                                            ),
                                        )}
                                    </TableBody>
                                </Table>
                                {canEdit && (
                                    <p className="mt-3 text-xs text-zinc-500 dark:text-zinc-400">
                                        Tombol Terima mengisi form barang dengan
                                        sisa pesanan; lengkapi batch dan tanggal
                                        kedaluwarsa. Satu baris pesanan boleh
                                        diterima dalam beberapa batch.
                                    </p>
                                )}
                            </Section>
                        )}

                        {canEdit && (
                            <Section
                                title={
                                    editing ? 'Ubah Barang' : 'Tambah Barang'
                                }
                            >
                                <form id="item-form" onSubmit={addItem}>
                                    <div className="grid gap-x-5 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
                                        <div className="sm:col-span-2 lg:col-span-3">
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
                                                        onChange={(product) => {
                                                            setSelected(
                                                                product || null,
                                                            );
                                                            setTouchedTypes({});
                                                            item.setData(
                                                                (data) => ({
                                                                    ...data,
                                                                    // Prefilled with the current sell prices.
                                                                    ...(isAdmin
                                                                        ? currentSellPrices(
                                                                              product ||
                                                                                  null,
                                                                          )
                                                                        : {}),
                                                                    product_id:
                                                                        product?.id ??
                                                                        '',
                                                                    product_unit_id:
                                                                        '',
                                                                    // Prefilled with the latest purchase price.
                                                                    purchase_price:
                                                                        isAdmin &&
                                                                        data.purchase_price ===
                                                                            '' &&
                                                                        product?.purchase_price !=
                                                                            null
                                                                            ? product.purchase_price
                                                                            : data.purchase_price,
                                                                }),
                                                            );
                                                        }}
                                                    />
                                                )}
                                            </Field>
                                            {selected && (
                                                <p className="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                                                    Stok saat ini:{' '}
                                                    {selected.stock}{' '}
                                                    {selected.unit}
                                                </p>
                                            )}
                                            {selected?.status ===
                                                'inactive' && (
                                                <p className="mt-1 text-xs font-medium text-yellow-700 dark:text-yellow-300">
                                                    Produk ini nonaktif. Stok
                                                    tetap bertambah, tetapi
                                                    produk baru bisa dijual
                                                    setelah diaktifkan lewat
                                                    Edit Produk.
                                                </p>
                                            )}
                                        </div>
                                        <Field
                                            label="Nomor Batch"
                                            htmlFor="batch_number"
                                            required
                                            error={item.errors.batch_number}
                                        >
                                            <Input
                                                id="batch_number"
                                                value={item.data.batch_number}
                                                onChange={(e) =>
                                                    item.setData(
                                                        'batch_number',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                        <Field
                                            label="Tanggal Kedaluwarsa"
                                            htmlFor="item_expire_date"
                                            error={item.errors.expire_date}
                                        >
                                            <Input
                                                id="item_expire_date"
                                                type="date"
                                                value={item.data.expire_date}
                                                onChange={(e) =>
                                                    item.setData(
                                                        'expire_date',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                        {packages.length > 0 && (
                                            <Field
                                                label="Satuan"
                                                htmlFor="product_unit_id"
                                                error={
                                                    item.errors.product_unit_id
                                                }
                                            >
                                                <Select
                                                    id="product_unit_id"
                                                    value={
                                                        item.data
                                                            .product_unit_id
                                                    }
                                                    onChange={(e) =>
                                                        setUnit(e.target.value)
                                                    }
                                                >
                                                    <option value="">
                                                        {baseUnit} (satuan
                                                        dasar)
                                                    </option>
                                                    {packages.map((option) => (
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
                                        )}
                                        <Field
                                            label={`Jumlah (${lineUnit})`}
                                            htmlFor="quantity"
                                            required
                                            error={item.errors.quantity}
                                        >
                                            <Input
                                                id="quantity"
                                                type="number"
                                                min="1"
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
                                                    <p className="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                                                        ={' '}
                                                        {formatNumber(
                                                            Number(
                                                                item.data
                                                                    .quantity,
                                                            ) * factor,
                                                        )}{' '}
                                                        {baseUnit} masuk ke stok
                                                    </p>
                                                )}
                                        </Field>
                                        {isAdmin && (
                                            <>
                                                <Field
                                                    label={`Harga Beli (per ${lineUnit})`}
                                                    htmlFor="purchase_price"
                                                    required
                                                    error={
                                                        item.errors
                                                            .purchase_price
                                                    }
                                                >
                                                    <PriceInput
                                                        id="purchase_price"
                                                        type="number"
                                                        min="0"
                                                        step="any"
                                                        value={
                                                            item.data
                                                                .purchase_price
                                                        }
                                                        onChange={(e) =>
                                                            item.setData(
                                                                'purchase_price',
                                                                e.target.value,
                                                            )
                                                        }
                                                    />
                                                    {selected && (
                                                        <p className="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                                                            Harga beli terakhir:{' '}
                                                            {formatRupiah(
                                                                selected.purchase_price,
                                                            )}{' '}
                                                            per {baseUnit}
                                                            {factor > 1 &&
                                                                ` (${formatRupiah(lastPurchasePrice(factor))} per ${lineUnit})`}
                                                        </p>
                                                    )}
                                                    {factor > 1 && buy > 0 && (
                                                        <p className="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                                            ≈{' '}
                                                            {formatRupiah(buy)}{' '}
                                                            per {baseUnit}
                                                        </p>
                                                    )}
                                                </Field>
                                                <Field
                                                    // With other types, the sell prices share a row of their own.
                                                    className={
                                                        customerTypes.length > 0
                                                            ? 'sm:col-start-1'
                                                            : ''
                                                    }
                                                    label={
                                                        packages.length > 0
                                                            ? `Harga Jual (per ${baseUnit})`
                                                            : 'Harga Jual'
                                                    }
                                                    htmlFor="sell_price"
                                                    error={
                                                        item.errors.sell_price
                                                    }
                                                >
                                                    <PriceInput
                                                        id="sell_price"
                                                        type="number"
                                                        min="0"
                                                        step="any"
                                                        value={
                                                            item.data.sell_price
                                                        }
                                                        onChange={(e) =>
                                                            setSellPrice(
                                                                e.target.value,
                                                            )
                                                        }
                                                    />
                                                    <MarginHint
                                                        sell={
                                                            item.data
                                                                .sell_price !==
                                                            ''
                                                                ? Number(
                                                                      item.data
                                                                          .sell_price,
                                                                  )
                                                                : null
                                                        }
                                                        buy={buy}
                                                    />
                                                </Field>
                                                {customerTypes.map((type) => (
                                                    <Field
                                                        key={type.id}
                                                        label={
                                                            packages.length > 0
                                                                ? `Harga Jual ${type.name} (per ${baseUnit})`
                                                                : `Harga Jual ${type.name}`
                                                        }
                                                        htmlFor={`type_sell_price_${type.id}`}
                                                        error={
                                                            item.errors[
                                                                `type_sell_prices.${type.id}`
                                                            ] ??
                                                            item.errors
                                                                .type_sell_prices
                                                        }
                                                    >
                                                        <PriceInput
                                                            id={`type_sell_price_${type.id}`}
                                                            type="number"
                                                            min="0"
                                                            step="any"
                                                            value={typeSellPrice(
                                                                type.id,
                                                            )}
                                                            onChange={(e) =>
                                                                setTypeSellPrice(
                                                                    type.id,
                                                                    e.target
                                                                        .value,
                                                                )
                                                            }
                                                        />
                                                        <MarginHint
                                                            sell={
                                                                typeSellPrice(
                                                                    type.id,
                                                                ) !== ''
                                                                    ? Number(
                                                                          typeSellPrice(
                                                                              type.id,
                                                                          ),
                                                                      )
                                                                    : null
                                                            }
                                                            buy={buy}
                                                        />
                                                    </Field>
                                                ))}
                                            </>
                                        )}
                                    </div>
                                    <Button
                                        type="submit"
                                        className="mt-4 cursor-pointer"
                                        disabled={item.processing}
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
                            title={`Daftar Barang (${event.items.length})`}
                        >
                            {event.items.length === 0 ? (
                                <p className="text-sm text-zinc-500 dark:text-zinc-400">
                                    Belum ada barang.
                                </p>
                            ) : (
                                <Table className="[--gutter:theme(spacing.4)]">
                                    <TableHead>
                                        <TableRow>
                                            <TableHeader>#</TableHeader>
                                            <TableHeader>Produk</TableHeader>
                                            <TableHeader>Batch</TableHeader>
                                            <TableHeader>Expire</TableHeader>
                                            <TableHeader className="text-right">
                                                Jumlah
                                            </TableHeader>
                                            {isAdmin && (
                                                <>
                                                    <TableHeader className="text-right">
                                                        Harga Beli
                                                    </TableHeader>
                                                    {isOpen ? (
                                                        // The sell prices after completing, per customer type.
                                                        <>
                                                            <TableHeader className="text-right">
                                                                Jual Umum
                                                            </TableHeader>
                                                            {customerTypes.map(
                                                                (type) => (
                                                                    <TableHeader
                                                                        key={
                                                                            type.id
                                                                        }
                                                                        className="text-right"
                                                                    >
                                                                        Jual{' '}
                                                                        {
                                                                            type.name
                                                                        }
                                                                    </TableHeader>
                                                                ),
                                                            )}
                                                        </>
                                                    ) : (
                                                        <TableHeader className="text-right">
                                                            Harga Jual Baru
                                                        </TableHeader>
                                                    )}
                                                    <TableHeader className="text-right">
                                                        Subtotal
                                                    </TableHeader>
                                                </>
                                            )}
                                            {canEdit && (
                                                <TableHeader className="w-px">
                                                    <span className="sr-only">
                                                        Aksi
                                                    </span>
                                                </TableHeader>
                                            )}
                                        </TableRow>
                                    </TableHead>
                                    <TableBody>
                                        {event.items.map((row, index) => (
                                            <TableRow key={row.id}>
                                                <TableCell className="text-zinc-500 dark:text-zinc-400">
                                                    {index + 1}
                                                </TableCell>
                                                <TableCell className="font-medium">
                                                    {row.product?.name}
                                                    {row.order_flag && (
                                                        <p className="mt-1">
                                                            <span className="inline-flex rounded-md bg-amber-100 px-1.5 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-500/15 dark:text-amber-300">
                                                                {
                                                                    orderFlagLabel[
                                                                        row
                                                                            .order_flag
                                                                    ]
                                                                }
                                                            </span>
                                                        </p>
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    {row.batch_number}
                                                </TableCell>
                                                <TableCell>
                                                    {row.expire_date
                                                        ? formatDate(
                                                              row.expire_date,
                                                          )
                                                        : '-'}
                                                </TableCell>
                                                <TableCell className="text-right">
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
                                                            ubah satuan dan
                                                            jumlahnya.
                                                        </p>
                                                    )}
                                                </TableCell>
                                                {isAdmin && isOpen && (
                                                    <>
                                                        <TableCell className="text-right">
                                                            {rupiahOrDash(
                                                                purchasePrice(
                                                                    row,
                                                                ),
                                                            )}
                                                        </TableCell>
                                                        <TableCell className="text-right">
                                                            {rupiahOrDash(
                                                                generalSellAfter(
                                                                    row,
                                                                ),
                                                            )}
                                                        </TableCell>
                                                        {customerTypes.map(
                                                            (type) => (
                                                                <TableCell
                                                                    key={
                                                                        type.id
                                                                    }
                                                                    className="text-right"
                                                                >
                                                                    {rupiahOrDash(
                                                                        typeSellAfter(
                                                                            row,
                                                                            type.id,
                                                                        ),
                                                                    )}
                                                                </TableCell>
                                                            ),
                                                        )}
                                                        <TableCell className="text-right">
                                                            {formatRupiah(
                                                                row.quantity *
                                                                    Number(
                                                                        purchasePrice(
                                                                            row,
                                                                        ) || 0,
                                                                    ),
                                                            )}
                                                        </TableCell>
                                                    </>
                                                )}
                                                {isAdmin && !isOpen && (
                                                    <>
                                                        <TableCell className="text-right">
                                                            {row.purchase_price !==
                                                            null
                                                                ? formatRupiah(
                                                                      row.purchase_price,
                                                                  )
                                                                : '-'}
                                                        </TableCell>
                                                        <TableCell className="text-right">
                                                            {row.sell_price !==
                                                            null
                                                                ? `Umum: ${formatRupiah(row.sell_price)}`
                                                                : '-'}
                                                            {typeSellPriceLabels(
                                                                row,
                                                            ).map((label) => (
                                                                <p
                                                                    key={label}
                                                                    className="mt-1 text-xs text-zinc-500 dark:text-zinc-400"
                                                                >
                                                                    {label}
                                                                </p>
                                                            ))}
                                                        </TableCell>
                                                        <TableCell className="text-right">
                                                            {formatRupiah(
                                                                row.quantity *
                                                                    Number(
                                                                        row.purchase_price ||
                                                                            0,
                                                                    ),
                                                            )}
                                                        </TableCell>
                                                    </>
                                                )}
                                                {canEdit && (
                                                    <TableCell className="w-px">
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
                                                                className={`size-9 shrink-0 !p-0 text-red-500 ${editing ? 'cursor-not-allowed' : 'cursor-pointer'}`}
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
                            {isAdmin &&
                                event.items.some(
                                    (row) => row.unit_factor > 1,
                                ) && (
                                    <p className="mt-4 text-xs text-zinc-500 dark:text-zinc-400">
                                        Harga beli per satuan di kolom Jumlah;
                                        harga jual per satuan dasar produk.
                                    </p>
                                )}
                            {isAdmin && (
                                <p className="mt-4 text-right text-sm font-semibold">
                                    Total nilai: {formatRupiah(total)}
                                </p>
                            )}
                        </Section>

                        {isDraft && !isAdmin && (
                            <div className="flex flex-wrap justify-end gap-3">
                                <Button
                                    className="cursor-pointer"
                                    disabled={event.items.length === 0}
                                    onClick={() => setConfirm('submit')}
                                >
                                    Ajukan ke Admin
                                </Button>
                            </div>
                        )}

                        {isOpen && isAdmin && (
                            <div className="flex flex-wrap justify-end gap-3">
                                <Button
                                    outline
                                    className="cursor-pointer text-red-600"
                                    onClick={() => setConfirm('cancel')}
                                >
                                    {isWaiting
                                        ? 'Batalkan Penerimaan'
                                        : 'Batalkan Draft'}
                                </Button>
                                <Button
                                    className="cursor-pointer"
                                    disabled={event.items.length === 0}
                                    onClick={() => setConfirm('complete')}
                                >
                                    {isWaiting
                                        ? 'Setujui & Selesaikan'
                                        : 'Selesaikan Penerimaan'}
                                </Button>
                            </div>
                        )}
                    </div>
                </div>
            </AdminLayout>

            <Dialog open={confirm !== null} onClose={closeConfirm}>
                <DialogTitle>
                    {confirm === 'complete'
                        ? isWaiting
                            ? 'Setujui Penerimaan?'
                            : 'Selesaikan Penerimaan?'
                        : confirm === 'submit'
                          ? 'Ajukan ke Admin?'
                          : isWaiting
                            ? 'Batalkan Penerimaan?'
                            : 'Batalkan Draft?'}
                </DialogTitle>
                <DialogBody>
                    <p className="text-sm text-zinc-600 dark:text-zinc-300">
                        {confirm === 'complete' &&
                            `Stok ${event.items.length} barang bertambah sekarang dengan harga beli yang diisi (total ${formatRupiah(total)}), dan penerimaan tidak bisa diubah lagi.`}
                        {confirm === 'submit' &&
                            `${event.items.length} barang diajukan ke admin. Setelah diajukan, penerimaan tidak bisa diubah lagi; stok bertambah setelah admin menyetujui.`}
                        {confirm === 'cancel' &&
                            'Penerimaan dibatalkan dan tidak mengubah stok. Penerimaan yang dibatalkan tidak bisa dibuka lagi.'}
                        {(confirm === 'complete' || confirm === 'submit') &&
                            header.isDirty &&
                            ' Perubahan di Data Penerimaan yang belum disimpan akan disimpan dulu.'}
                    </p>
                    {actionError && (
                        <p className="mt-3 text-sm font-medium text-red-600 dark:text-red-400">
                            {actionError}
                        </p>
                    )}
                </DialogBody>
                <DialogActions>
                    <Button plain onClick={closeConfirm}>
                        Kembali
                    </Button>
                    <Button className="cursor-pointer" onClick={runAction}>
                        {confirm === 'complete'
                            ? isWaiting
                                ? 'Ya, Setujui'
                                : 'Ya, Selesaikan'
                            : confirm === 'submit'
                              ? 'Ya, Ajukan'
                              : 'Ya, Batalkan'}
                    </Button>
                </DialogActions>
            </Dialog>
        </>
    );
}
