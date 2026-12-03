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

function Field({ label, htmlFor, error, className = '', children }) {
    return (
        <div className={`min-w-0 ${className}`}>
            <label
                htmlFor={htmlFor}
                className="mb-2 block text-sm font-medium text-zinc-900 dark:text-zinc-100"
            >
                {label}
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

// The prices an admin approves with: the line's own, else the latest purchase price.
const initialPrices = (items) =>
    Object.fromEntries(
        items.map((row) => [
            row.id,
            {
                purchase: row.purchase_price ?? row.last_purchase_price ?? '',
                sell: row.sell_price ?? '',
            },
        ]),
    );

export default function StockEventShow({
    event,
    isAdmin,
    customerTypes = [],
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
    // Only the prices the admin typed; the rest come from initialPrices.
    const [edited, setEdited] = useState({});
    const [priceErrors, setPriceErrors] = useState({});
    const [selected, setSelected] = useState(null);
    const [editing, setEditing] = useState(null);
    const productSelectRef = useRef(null);
    const [actionError, setActionError] = useState(null);

    // Effective price of a line: what the admin typed, else the prefill.
    const defaults = initialPrices(event.items);
    const priceValue = (id, field) =>
        edited[id]?.[field] ?? defaults[id]?.[field] ?? '';

    const setPrice = (id, field, value) =>
        setEdited((current) => ({
            ...current,
            [id]: { ...current[id], [field]: value },
        }));

    const header = useForm({
        supplier_id: event.supplier_id ?? '',
        reference_number: event.reference_number ?? '',
        event_date: event.event_date,
        note: event.note ?? '',
    });

    const item = useForm({
        product_id: '',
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
        productSelectRef.current?.reset();
    };

    const addItem = (e) => {
        e.preventDefault();

        const options = { preserveScroll: true, onSuccess: resetItemForm };

        // Prices are the admin's: a cashier's line goes without them.
        item.transform((data) =>
            isAdmin
                ? data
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
            batch_number: row.batch_number,
            expire_date: row.expire_date ?? '',
            quantity: row.quantity,
            purchase_price: row.purchase_price ?? row.last_purchase_price ?? '',
            sell_price: row.sell_price ?? '',
            // Only the active types the form shows: a price for a type
            // deactivated since then is dropped instead of refused on save.
            type_sell_prices: Object.fromEntries(
                customerTypes
                    .filter(
                        (type) =>
                            row.type_sell_prices?.[type.id] !== undefined &&
                            row.type_sell_prices?.[type.id] !== null,
                    )
                    .map((type) => [type.id, row.type_sell_prices[type.id]]),
            ),
        });
        setEditing(row);
        // The line's product has no prices of its own; the admin's line
        // carries the current ones for the hints below the price fields.
        setSelected(
            row.product
                ? {
                      ...row.product,
                      purchase_price: row.last_purchase_price,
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

    const removeItem = (row) => {
        router.delete(route('stock-events.items.destroy', [event.id, row.id]), {
            preserveScroll: true,
        });
    };

    const runAction = () => {
        const name = confirm;

        // Approving sends the prices the admin entered in the list.
        const payload =
            name === 'complete'
                ? {
                      purchase_prices: Object.fromEntries(
                          event.items.map((row) => [
                              row.id,
                              priceValue(row.id, 'purchase'),
                          ]),
                      ),
                      sell_prices: Object.fromEntries(
                          event.items.map((row) => [
                              row.id,
                              priceValue(row.id, 'sell'),
                          ]),
                      ),
                  }
                : {};

        const post = () =>
            router.post(route(`stock-events.${name}`, event.id), payload, {
                preserveScroll: true,
                onSuccess: () => {
                    setConfirm(null);
                    setPriceErrors({});
                    setEdited({});
                },
                onError: (errors) => {
                    const lineErrors = {};
                    Object.entries(errors).forEach(([key, message]) => {
                        const match = key.match(
                            /^(purchase|sell)_prices\.(\d+)$/,
                        );

                        if (match) {
                            lineErrors[`${match[2]}.${match[1]}`] = message;
                        }
                    });
                    setPriceErrors(lineErrors);
                    setActionError(
                        errors.event ??
                            (Object.keys(lineErrors).length
                                ? 'Periksa harga di daftar barang.'
                                : 'Gagal memproses penerimaan.'),
                    );
                },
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
    const priceOf = (row) =>
        isOpen ? priceValue(row.id, 'purchase') : row.purchase_price;
    const total = event.items.reduce(
        (sum, row) => sum + row.quantity * Number(priceOf(row) || 0),
        0,
    );

    // Margin on the purchase price, using the new sell price when one is
    // typed, else the product's current one.
    const buy = Number(item.data.purchase_price);
    const typeSellPrice = (typeId) =>
        item.data.type_sell_prices?.[typeId] ?? '';
    const currentTypeSellPrice = (typeId) =>
        selected?.sell_prices?.[typeId] ?? selected?.general_sell_price;
    // A type without a price of its own follows the general price, also the
    // new one typed in here once the receipt is completed.
    const followsGeneral = (typeId) =>
        selected !== null &&
        (selected.own_sell_prices?.[typeId] === undefined ||
            selected.own_sell_prices?.[typeId] === null);
    // The type's price after completing when its own field is left empty.
    const typePriceIfEmpty = (typeId) =>
        followsGeneral(typeId) && item.data.sell_price !== ''
            ? item.data.sell_price
            : currentTypeSellPrice(typeId);
    const setTypeSellPrice = (typeId, value) =>
        item.setData((data) => ({
            ...data,
            type_sell_prices: { ...data.type_sell_prices, [typeId]: value },
        }));
    // The new prices for the other types of a line, as "Medis: Rp 7.500".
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
                                    ? 'Periksa barangnya, isi harga beli (terisi harga beli terakhir), lalu setujui.'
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
                                            label="Supplier"
                                            htmlFor="supplier_id"
                                            error={header.errors.supplier_id}
                                        >
                                            <SupplierSelect
                                                id="supplier_id"
                                                placeholder="Ketik nama supplier (kosongkan bila tanpa supplier)"
                                                initialName={
                                                    event.supplier?.name ?? ''
                                                }
                                                clearOnType
                                                onChange={(id) =>
                                                    header.setData(
                                                        'supplier_id',
                                                        id,
                                                    )
                                                }
                                            />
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
                                            <dd className="whitespace-pre-line font-medium">
                                                {value || '-'}
                                            </dd>
                                        </div>
                                    ))}
                                </dl>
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
                                                            item.setData(
                                                                (data) => ({
                                                                    ...data,
                                                                    product_id:
                                                                        product?.id ??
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
                                        <Field
                                            label="Jumlah"
                                            htmlFor="quantity"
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
                                        </Field>
                                        {isAdmin && (
                                            <>
                                                <Field
                                                    label="Harga Beli (per satuan)"
                                                    htmlFor="purchase_price"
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
                                                            )}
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
                                                    label="Harga Jual Baru (opsional)"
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
                                                            item.setData(
                                                                'sell_price',
                                                                e.target.value,
                                                            )
                                                        }
                                                    />
                                                    {selected && (
                                                        <p className="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                                                            Harga jual sekarang:{' '}
                                                            {formatRupiah(
                                                                selected.general_sell_price,
                                                            )}
                                                        </p>
                                                    )}
                                                    <MarginHint
                                                        sell={
                                                            item.data
                                                                .sell_price !==
                                                            ''
                                                                ? Number(
                                                                      item.data
                                                                          .sell_price,
                                                                  )
                                                                : selected
                                                                  ? Number(
                                                                        selected.general_sell_price,
                                                                    )
                                                                  : null
                                                        }
                                                        buy={buy}
                                                        note={
                                                            item.data
                                                                .sell_price ===
                                                            ''
                                                                ? ' dari harga jual sekarang'
                                                                : ''
                                                        }
                                                    />
                                                    <p className="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                                        Kosongkan agar harga
                                                        jual tidak berubah.
                                                    </p>
                                                </Field>
                                                {customerTypes.map((type) => (
                                                    <Field
                                                        key={type.id}
                                                        label={`Harga Jual ${type.name} Baru (opsional)`}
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
                                                        {selected && (
                                                            <p className="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                                                                Harga jual{' '}
                                                                {type.name}{' '}
                                                                sekarang:{' '}
                                                                {formatRupiah(
                                                                    currentTypeSellPrice(
                                                                        type.id,
                                                                    ),
                                                                )}
                                                                {followsGeneral(
                                                                    type.id,
                                                                ) &&
                                                                    ' (ikut harga Umum)'}
                                                            </p>
                                                        )}
                                                        {typeSellPrice(
                                                            type.id,
                                                        ) === '' &&
                                                            followsGeneral(
                                                                type.id,
                                                            ) &&
                                                            item.data
                                                                .sell_price !==
                                                                '' && (
                                                                <p className="mt-1 text-xs font-medium text-amber-700 dark:text-amber-300">
                                                                    Jika
                                                                    dikosongkan,
                                                                    harga{' '}
                                                                    {type.name}{' '}
                                                                    ikut harga
                                                                    jual baru:{' '}
                                                                    {formatRupiah(
                                                                        item
                                                                            .data
                                                                            .sell_price,
                                                                    )}
                                                                </p>
                                                            )}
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
                                                                    : selected
                                                                      ? Number(
                                                                            typePriceIfEmpty(
                                                                                type.id,
                                                                            ),
                                                                        )
                                                                      : null
                                                            }
                                                            buy={buy}
                                                            note={
                                                                typeSellPrice(
                                                                    type.id,
                                                                ) !== ''
                                                                    ? ''
                                                                    : followsGeneral(
                                                                            type.id,
                                                                        ) &&
                                                                        item
                                                                            .data
                                                                            .sell_price !==
                                                                            ''
                                                                      ? ' dari harga jual baru'
                                                                      : ' dari harga jual sekarang'
                                                            }
                                                        />
                                                        <p className="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                                            {selected &&
                                                            followsGeneral(
                                                                type.id,
                                                            )
                                                                ? `Kosongkan agar harga ${type.name} tetap ikut harga Umum.`
                                                                : `Kosongkan agar harga ${type.name} tidak berubah.`}
                                                        </p>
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
                                                    <TableHeader className="text-right">
                                                        Harga Jual Baru
                                                    </TableHeader>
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
                                                    {row.quantity}{' '}
                                                    {row.product?.unit}
                                                </TableCell>
                                                {isAdmin && isOpen && (
                                                    <>
                                                        <TableCell className="w-40">
                                                            <PriceInput
                                                                type="number"
                                                                min="0"
                                                                step="any"
                                                                aria-label={`Harga beli ${row.product?.name}`}
                                                                invalid={Boolean(
                                                                    priceErrors[
                                                                        `${row.id}.purchase`
                                                                    ],
                                                                )}
                                                                value={priceValue(
                                                                    row.id,
                                                                    'purchase',
                                                                )}
                                                                onChange={(e) =>
                                                                    setPrice(
                                                                        row.id,
                                                                        'purchase',
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                            />
                                                            <p className="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                                                Terakhir:{' '}
                                                                {row.last_purchase_price !=
                                                                null
                                                                    ? formatRupiah(
                                                                          row.last_purchase_price,
                                                                      )
                                                                    : '-'}
                                                            </p>
                                                            <InputError
                                                                message={
                                                                    priceErrors[
                                                                        `${row.id}.purchase`
                                                                    ]
                                                                }
                                                                className="mt-1"
                                                            />
                                                        </TableCell>
                                                        <TableCell className="w-40">
                                                            <PriceInput
                                                                type="number"
                                                                min="0"
                                                                step="any"
                                                                aria-label={`Harga jual baru ${row.product?.name}`}
                                                                placeholder="Tidak berubah"
                                                                invalid={Boolean(
                                                                    priceErrors[
                                                                        `${row.id}.sell`
                                                                    ],
                                                                )}
                                                                value={priceValue(
                                                                    row.id,
                                                                    'sell',
                                                                )}
                                                                onChange={(e) =>
                                                                    setPrice(
                                                                        row.id,
                                                                        'sell',
                                                                        e.target
                                                                            .value,
                                                                    )
                                                                }
                                                            />
                                                            <p className="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                                                Sekarang:{' '}
                                                                {formatRupiah(
                                                                    row.current_sell_price ??
                                                                        0,
                                                                )}
                                                            </p>
                                                            <InputError
                                                                message={
                                                                    priceErrors[
                                                                        `${row.id}.sell`
                                                                    ]
                                                                }
                                                                className="mt-1"
                                                            />
                                                            {typeSellPriceLabels(
                                                                row,
                                                            ).map((label) => (
                                                                <p
                                                                    key={label}
                                                                    className="mt-1 text-xs font-medium text-zinc-700 dark:text-zinc-300"
                                                                >
                                                                    {label}
                                                                </p>
                                                            ))}
                                                        </TableCell>
                                                        <TableCell className="text-right">
                                                            {formatRupiah(
                                                                row.quantity *
                                                                    Number(
                                                                        priceValue(
                                                                            row.id,
                                                                            'purchase',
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
                                                                ? formatRupiah(
                                                                      row.sell_price,
                                                                  )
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
