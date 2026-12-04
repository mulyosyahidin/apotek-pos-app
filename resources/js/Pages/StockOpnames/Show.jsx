import RequiredMark from '@/Components/RequiredMark';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useMemo, useRef, useState } from 'react';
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
    CheckCircleIcon,
    TrashIcon,
} from '@heroicons/react/24/outline/index.js';
import PriceInput from '@/Pages/Products/Components/PriceInput';
import SupplierSelect from '@/Pages/Products/Components/SupplierSelect';
import ProductSelect from '@/Pages/Pos/Components/ProductSelect';
import {
    formatDate,
    formatDateWithTime,
    formatRupiah,
    isExpired,
    formatStockBreakdown,
} from '@/utils.js';
import { ArrowDownTrayIcon, PrinterIcon } from '@heroicons/react/16/solid';

const badgeClass =
    'inline-flex items-center rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset';

const statusClass = {
    draft: 'bg-yellow-50 text-yellow-800 ring-yellow-600/20 dark:bg-yellow-500/10 dark:text-yellow-200 dark:ring-yellow-500/30',
    in_review:
        'bg-blue-50 text-blue-700 ring-blue-600/20 dark:bg-blue-500/10 dark:text-blue-300 dark:ring-blue-500/30',
    completed:
        'bg-green-50 text-green-700 ring-green-600/20 dark:bg-green-500/10 dark:text-green-300 dark:ring-green-500/30',
    cancelled:
        'bg-zinc-50 text-zinc-600 ring-zinc-500/20 dark:bg-white/5 dark:text-zinc-300 dark:ring-white/10',
};

// Partial reloads after a count, so only the list and the numbers come back.
const RELOAD = ['items', 'progress', 'summary', 'errors', 'success'];

function Section({ title, children, actions }) {
    return (
        <section className="rounded-xl border border-zinc-950/10 p-4 dark:border-white/10 sm:p-5">
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <Subheading>{title}</Subheading>
                {actions}
            </div>
            {children}
        </section>
    );
}

function Field({ label, htmlFor, required = false, error, children }) {
    return (
        <div className="min-w-0">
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

function Stat({ label, value, sub, tone }) {
    const toneClass =
        tone === 'over'
            ? 'text-blue-700 dark:text-blue-300'
            : tone === 'short'
              ? 'text-red-700 dark:text-red-400'
              : 'text-zinc-950 dark:text-white';

    return (
        <div className="min-w-0 rounded-lg bg-zinc-50 p-3 dark:bg-white/5">
            <p className="text-xs text-zinc-500 dark:text-zinc-400">{label}</p>
            <p
                className={`mt-1 text-lg font-semibold tabular-nums ${toneClass}`}
            >
                {value}
            </p>
            {sub && (
                <p className="text-xs text-zinc-500 dark:text-zinc-400">
                    {sub}
                </p>
            )}
        </div>
    );
}

function Difference({ value }) {
    if (value === null || value === undefined) {
        return <span className="text-zinc-400">—</span>;
    }

    if (value === 0) {
        return (
            <span className="text-green-700 dark:text-green-400">Cocok</span>
        );
    }

    return (
        <span
            className={`font-semibold tabular-nums ${value > 0 ? 'text-blue-700 dark:text-blue-300' : 'text-red-700 dark:text-red-400'}`}
        >
            {value > 0 ? `+${value}` : value}
        </span>
    );
}

// A count in the base unit spelled out in the product's packages.
function Breakdown({ item, quantity }) {
    const text =
        quantity === '' || quantity === null || quantity === undefined
            ? null
            : formatStockBreakdown(quantity, item.unit, item.packages);

    return text ? (
        <span className="mt-1 block text-xs font-normal text-zinc-500 dark:text-zinc-400">
            = {text}
        </span>
    ) : null;
}

/**
 * One batch to count. Saves on Enter (then moves to the next row) or when the
 * field loses focus with a changed value.
 */
function CountRow({ event, item, index, isAdmin, isDraft, onRemove }) {
    const [counted, setCounted] = useState(item.counted_stock ?? '');
    const [note, setNote] = useState(item.note ?? '');
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState(null);
    const expired = isExpired(item.expire_date);
    const changed =
        String(counted) !== String(item.counted_stock ?? '') ||
        note !== (item.note ?? '');

    const save = (focusNext = false) => {
        if (counted === '' || (!changed && !focusNext)) {
            return;
        }

        const next = () => {
            if (!focusNext) {
                return;
            }

            const inputs = document.querySelectorAll('[data-count-input]');
            inputs[index + 1]?.focus();
            inputs[index + 1]?.select();
        };

        if (!changed) {
            next();

            return;
        }

        setSaving(true);
        setError(null);
        router.patch(
            route('stock-opnames.items.count', [event.id, item.id]),
            { counted_stock: counted, note: note || null },
            {
                preserveScroll: true,
                preserveState: true,
                only: RELOAD,
                onSuccess: next,
                onError: (errors) =>
                    setError(
                        errors.counted_stock ??
                            errors.note ??
                            errors.event ??
                            'Gagal menyimpan.',
                    ),
                onFinish: () => setSaving(false),
            },
        );
    };

    const shownSystem =
        item.counted_stock === null ? item.current_stock : item.system_stock;

    return (
        <TableRow>
            <TableCell className="pl-6">
                <span className="font-medium">{item.batch_number || '—'}</span>
                {item.is_new_batch && (
                    <span
                        className={`${badgeClass} ml-2 bg-blue-50 text-blue-700 ring-blue-600/20 dark:bg-blue-500/10 dark:text-blue-300 dark:ring-blue-500/30`}
                    >
                        Batch baru
                    </span>
                )}
            </TableCell>
            <TableCell
                className={
                    expired ? 'font-medium text-red-700 dark:text-red-400' : ''
                }
            >
                {item.expire_date ? formatDate(item.expire_date) : '—'}
                {expired && ' (kedaluwarsa)'}
            </TableCell>
            {isAdmin && (
                <TableCell className="text-right tabular-nums">
                    {shownSystem ?? '—'}
                    <Breakdown item={item} quantity={shownSystem} />
                </TableCell>
            )}
            <TableCell className="w-32">
                {isDraft ? (
                    <Input
                        data-count-input
                        type="number"
                        min="0"
                        inputMode="numeric"
                        aria-label={`Jumlah fisik ${item.product_name} batch ${item.batch_number}`}
                        value={counted}
                        invalid={Boolean(error)}
                        onChange={(e) => setCounted(e.target.value)}
                        onBlur={() => save()}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter') {
                                e.preventDefault();
                                save(true);
                            }
                        }}
                    />
                ) : (
                    <span className="tabular-nums">
                        {item.counted_stock ?? '—'}
                    </span>
                )}
                <Breakdown item={item} quantity={counted} />
            </TableCell>
            <TableCell className="min-w-40">
                {isDraft ? (
                    <Input
                        aria-label={`Catatan ${item.product_name} batch ${item.batch_number}`}
                        placeholder="Catatan (opsional)"
                        value={note}
                        onChange={(e) => setNote(e.target.value)}
                        onBlur={() => save()}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter') {
                                e.preventDefault();
                                save(true);
                            }
                        }}
                    />
                ) : (
                    <span className="text-zinc-500 dark:text-zinc-400">
                        {item.note || '—'}
                    </span>
                )}
                {error && (
                    <p className="mt-1 text-xs text-red-600 dark:text-red-400">
                        {error}
                    </p>
                )}
            </TableCell>
            {isAdmin && (
                <>
                    <TableCell className="text-right">
                        <Difference value={item.difference} />
                    </TableCell>
                    <TableCell className="text-right tabular-nums">
                        {item.difference_value
                            ? formatRupiah(item.difference_value)
                            : '—'}
                    </TableCell>
                </>
            )}
            <TableCell className="whitespace-nowrap text-xs text-zinc-500 dark:text-zinc-400">
                {saving ? (
                    'Menyimpan…'
                ) : item.counted_stock !== null ? (
                    <span className="inline-flex items-center gap-1">
                        <CheckCircleIcon className="size-4 text-green-600 dark:text-green-400" />
                        {item.counter}
                    </span>
                ) : (
                    'Belum dihitung'
                )}
            </TableCell>
            {isDraft && (
                <TableCell className="w-px">
                    {item.is_new_batch && (
                        <Button
                            plain
                            className="cursor-pointer text-red-600"
                            aria-label={`Hapus batch baru ${item.batch_number}`}
                            title="Hapus batch baru"
                            onClick={() => onRemove(item)}
                        >
                            <TrashIcon className="size-4" />
                        </Button>
                    )}
                </TableCell>
            )}
        </TableRow>
    );
}

export default function StockOpnameShow({
    event,
    items,
    progress,
    summary,
    isAdmin,
    salesBlock,
    statuses,
    success,
}) {
    const { errors } = usePage().props;
    const isDraft = event.status === 'draft';
    const isInReview = event.status === 'in_review';
    const isOpen = isDraft || isInReview;
    // In review the counters are done; only an admin may still change it.
    const canEdit = isDraft || (isInReview && isAdmin);
    const [returnNote, setReturnNote] = useState('');
    const [scope, setScope] = useState('product');
    const [search, setSearch] = useState('');
    const [filter, setFilter] = useState('all');
    // Count sheet: every batch, or only those not counted yet.
    const [sheetUncounted, setSheetUncounted] = useState(false);
    const sheetParams = (name) =>
        route(name, {
            stockEvent: event.id,
            ...(sheetUncounted ? { belum: 1 } : {}),
        });
    const [confirm, setConfirm] = useState(null); // 'all' | 'complete' | 'cancel' | {product}
    const [actionError, setActionError] = useState(null);
    const [processing, setProcessing] = useState(false);
    const productSelectRef = useRef(null);
    const supplierSelectRef = useRef(null);
    const newBatchProductRef = useRef(null);

    const header = useForm({
        event_date: event.event_date,
        note: event.note ?? '',
    });

    const add = useForm({ scope: 'product', product_id: '', supplier_id: '' });

    const newBatch = useForm({
        product_id: '',
        batch_number: '',
        expire_date: '',
        counted_stock: '',
        purchase_price: '',
        note: '',
    });

    const saveHeader = (e) => {
        e.preventDefault();
        header.patch(route('stock-opnames.update', event.id), {
            preserveScroll: true,
            onSuccess: () => header.setDefaults(),
        });
    };

    const addProducts = (chosenScope) => {
        add.transform((data) => ({ ...data, scope: chosenScope }));
        add.post(route('stock-opnames.products.store', event.id), {
            preserveScroll: true,
            onSuccess: () => {
                add.reset();
                productSelectRef.current?.reset();
                supplierSelectRef.current?.reset();
                setConfirm(null);
            },
        });
    };

    const submitNewBatch = (e) => {
        e.preventDefault();
        newBatch.transform((data) =>
            isAdmin ? data : { ...data, purchase_price: undefined },
        );
        newBatch.post(route('stock-opnames.new-batches.store', event.id), {
            preserveScroll: true,
            onSuccess: () => {
                newBatch.reset();
                newBatchProductRef.current?.reset();
            },
        });
    };

    const removeNewBatch = (item) =>
        router.delete(
            route('stock-opnames.items.destroy', [event.id, item.id]),
            { preserveScroll: true },
        );

    const runConfirm = () => {
        setActionError(null);
        setProcessing(true);

        const options = {
            preserveScroll: true,
            onSuccess: () => setConfirm(null),
            onError: (errs) =>
                setActionError(errs.event ?? 'Gagal memproses stok opname.'),
            onFinish: () => setProcessing(false),
        };

        if (confirm === 'all') {
            setProcessing(false);
            addProducts('all');
        } else if (confirm === 'complete') {
            router.post(route('stock-opnames.complete', event.id), {}, options);
        } else if (confirm === 'cancel') {
            router.post(route('stock-opnames.cancel', event.id), {}, options);
        } else if (confirm === 'review') {
            router.post(
                route('stock-opnames.request-review', event.id),
                {},
                options,
            );
        } else if (confirm === 'return') {
            router.post(
                route('stock-opnames.return', event.id),
                { review_note: returnNote || null },
                {
                    ...options,
                    onSuccess: () => {
                        setConfirm(null);
                        setReturnNote('');
                    },
                },
            );
        } else if (confirm?.product) {
            router.delete(
                route('stock-opnames.products.destroy', [
                    event.id,
                    confirm.product.id,
                ]),
                options,
            );
        }
    };

    const matchSystem = () =>
        router.post(
            route('stock-opnames.match-system', event.id),
            {},
            { preserveScroll: true },
        );

    // Filter, then group the rows by product (the server sends them sorted).
    const groups = useMemo(() => {
        const query = search.trim().toLowerCase();
        const visible = items.filter((item) => {
            if (
                query &&
                !`${item.product_name} ${item.batch_number ?? ''}`
                    .toLowerCase()
                    .includes(query)
            ) {
                return false;
            }

            switch (filter) {
                case 'uncounted':
                    return item.counted_stock === null;
                case 'counted':
                    return item.counted_stock !== null;
                case 'difference':
                    return item.difference !== null && item.difference !== 0;
                case 'matched':
                    return item.difference === 0;
                default:
                    return true;
            }
        });

        const byProduct = [];
        visible.forEach((item) => {
            const last = byProduct[byProduct.length - 1];

            if (last && last.product.id === item.product_id) {
                last.items.push(item);
            } else {
                byProduct.push({
                    product: {
                        id: item.product_id,
                        name: item.product_name,
                        unit: item.unit,
                        packages: item.packages,
                        status: item.product_status,
                    },
                    items: [item],
                });
            }
        });

        return byProduct;
    }, [items, search, filter]);

    const percent = progress.lines
        ? Math.round((progress.counted / progress.lines) * 100)
        : 0;
    const columns = 5 + (isAdmin ? 3 : 0) + (canEdit ? 1 : 0);
    const allCounted =
        progress.lines > 0 && progress.counted === progress.lines;
    let rowIndex = -1;

    return (
        <>
            <Head title={`Stok Opname ${event.number}`} />

            <AdminLayout>
                <div className="mx-auto max-w-6xl">
                    <BackButton link={route('stock-opnames.index')} />

                    <div className="mt-5 flex flex-wrap items-center gap-3">
                        <Heading>Stok Opname {event.number}</Heading>
                        <span
                            className={`${badgeClass} ${statusClass[event.status]}`}
                        >
                            {statuses[event.status]}
                        </span>
                    </div>

                    {isInReview && (
                        <div
                            className="mt-3 border-l-4 border-blue-500 bg-blue-50 p-3 text-sm text-blue-900 dark:bg-blue-950/40 dark:text-blue-200"
                            role="status"
                        >
                            <p className="font-semibold">
                                Menunggu review admin
                            </p>
                            <p className="mt-1">
                                Diajukan oleh {event.review_requester ?? '-'}
                                {event.review_requested_at &&
                                    ` pada ${formatDateWithTime(event.review_requested_at)}`}
                                .{' '}
                                {isAdmin
                                    ? 'Periksa selisihnya, lalu selesaikan atau kembalikan ke kasir untuk dihitung ulang.'
                                    : 'Hitungan tidak bisa diubah lagi kecuali admin mengembalikannya.'}
                            </p>
                        </div>
                    )}

                    {isDraft && event.review_note && (
                        <div
                            className="mt-3 border-l-4 border-yellow-400 bg-yellow-50 p-3 text-sm text-yellow-900 dark:bg-yellow-950/40 dark:text-yellow-200"
                            role="status"
                        >
                            <p className="font-semibold">
                                Dikembalikan admin untuk dihitung ulang
                            </p>
                            <p className="mt-1 whitespace-pre-line">
                                {event.review_note}
                            </p>
                        </div>
                    )}

                    {!isAdmin && isDraft && (
                        <p className="mt-2 text-sm text-zinc-600 dark:text-zinc-400">
                            Hitung jumlah fisik setiap batch di rak. Stok sistem
                            tidak ditampilkan; admin akan meninjau dan
                            menyelesaikan stok opname ini.
                        </p>
                    )}

                    {salesBlock && (
                        <p className="mt-3 rounded-lg bg-zinc-50 px-3 py-2 text-sm text-zinc-700 dark:bg-white/5 dark:text-zinc-300">
                            Penjualan selama stok opname:{' '}
                            <span className="font-medium">
                                {salesBlock.label}
                            </span>
                            .
                            {isAdmin && (
                                <>
                                    {' '}
                                    <a
                                        href={route(
                                            'settings.stock-opname.edit',
                                        )}
                                        className="underline"
                                    >
                                        Ubah di Pengaturan
                                    </a>
                                </>
                            )}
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
                    <InputError message={errors.event} className="mt-3" />

                    <div className="mt-6 space-y-5">
                        <Section title="Data Stok Opname">
                            {canEdit ? (
                                <form onSubmit={saveHeader}>
                                    <div className="grid gap-x-5 gap-y-4 sm:grid-cols-2">
                                        <Field
                                            label="Tanggal"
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
                                        <div className="hidden sm:block" />
                                        <div className="sm:col-span-2">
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
                            ) : (
                                <dl className="grid gap-x-5 gap-y-3 text-sm sm:grid-cols-2">
                                    {[
                                        [
                                            'Tanggal',
                                            formatDate(event.event_date),
                                        ],
                                        ['Dibuat oleh', event.user?.name],
                                        ['Catatan', event.note, true],
                                    ].map(([label, value, wide]) => (
                                        <div
                                            key={label}
                                            className={
                                                wide ? 'sm:col-span-2' : ''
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
                            )}
                        </Section>

                        {canEdit && (
                            <Section title="Tambah ke Daftar Hitung">
                                <div className="flex flex-wrap gap-2">
                                    {[
                                        ['product', 'Per produk'],
                                        ['supplier', 'Per supplier'],
                                        ['all', 'Semua produk aktif'],
                                    ].map(([value, label]) => (
                                        <Button
                                            key={value}
                                            type="button"
                                            {...(scope === value
                                                ? {}
                                                : { outline: true })}
                                            className="cursor-pointer"
                                            onClick={() => setScope(value)}
                                        >
                                            {label}
                                        </Button>
                                    ))}
                                </div>

                                <div className="mt-4">
                                    {scope === 'product' && (
                                        <div className="flex flex-col gap-3 sm:flex-row sm:items-start">
                                            <div className="min-w-0 flex-1">
                                                <ProductSelect
                                                    ref={productSelectRef}
                                                    includeInactive={isAdmin}
                                                    hideStock={!isAdmin}
                                                    onChange={(product) =>
                                                        add.setData(
                                                            'product_id',
                                                            product?.id ?? '',
                                                        )
                                                    }
                                                />
                                                <InputError
                                                    message={
                                                        add.errors.product_id
                                                    }
                                                    className="mt-2"
                                                />
                                            </div>
                                            <Button
                                                className="cursor-pointer"
                                                disabled={
                                                    add.processing ||
                                                    !add.data.product_id
                                                }
                                                onClick={() =>
                                                    addProducts('product')
                                                }
                                            >
                                                Tambah produk
                                            </Button>
                                        </div>
                                    )}
                                    {scope === 'supplier' && (
                                        <div className="flex flex-col gap-3 sm:flex-row sm:items-start">
                                            <div className="min-w-0 flex-1">
                                                <SupplierSelect
                                                    ref={supplierSelectRef}
                                                    placeholder="Ketik nama supplier"
                                                    clearOnType
                                                    onChange={(id) =>
                                                        add.setData(
                                                            'supplier_id',
                                                            id,
                                                        )
                                                    }
                                                />
                                                <InputError
                                                    message={
                                                        add.errors.supplier_id
                                                    }
                                                    className="mt-2"
                                                />
                                            </div>
                                            <Button
                                                className="cursor-pointer"
                                                disabled={
                                                    add.processing ||
                                                    !add.data.supplier_id
                                                }
                                                onClick={() =>
                                                    addProducts('supplier')
                                                }
                                            >
                                                Tambah produk supplier
                                            </Button>
                                        </div>
                                    )}
                                    {scope === 'all' && (
                                        <div className="flex flex-wrap items-center justify-between gap-3">
                                            <p className="text-sm text-zinc-600 dark:text-zinc-400">
                                                Menambahkan semua produk aktif
                                                (stok opname menyeluruh). Produk
                                                yang sudah ada di daftar
                                                dilewati.
                                            </p>
                                            <Button
                                                className="cursor-pointer"
                                                disabled={add.processing}
                                                onClick={() =>
                                                    setConfirm('all')
                                                }
                                            >
                                                Tambah semua produk aktif
                                            </Button>
                                        </div>
                                    )}
                                    <p className="mt-3 text-xs text-zinc-500 dark:text-zinc-400">
                                        Setiap produk masuk dengan semua batch
                                        yang masih berstok. Supplier mencakup
                                        produk dengan supplier utama itu atau
                                        yang pernah diterima darinya.
                                    </p>
                                </div>
                            </Section>
                        )}

                        {canEdit && (
                            <Section title="Batch Baru (ditemukan di rak, belum ada di sistem)">
                                <form onSubmit={submitNewBatch}>
                                    <div className="grid gap-x-5 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
                                        <div className="sm:col-span-2 lg:col-span-3">
                                            <Field
                                                label="Produk"
                                                htmlFor="new_batch_product"
                                                required
                                                error={
                                                    newBatch.errors.product_id
                                                }
                                            >
                                                <ProductSelect
                                                    ref={newBatchProductRef}
                                                    includeInactive={isAdmin}
                                                    hideStock={!isAdmin}
                                                    onChange={(product) =>
                                                        newBatch.setData(
                                                            'product_id',
                                                            product?.id ?? '',
                                                        )
                                                    }
                                                />
                                            </Field>
                                        </div>
                                        <Field
                                            label="Nomor Batch"
                                            htmlFor="new_batch_number"
                                            required
                                            error={newBatch.errors.batch_number}
                                        >
                                            <Input
                                                id="new_batch_number"
                                                value={
                                                    newBatch.data.batch_number
                                                }
                                                onChange={(e) =>
                                                    newBatch.setData(
                                                        'batch_number',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                        <Field
                                            label="Tanggal Kedaluwarsa"
                                            htmlFor="new_batch_expire"
                                            error={newBatch.errors.expire_date}
                                        >
                                            <Input
                                                id="new_batch_expire"
                                                type="date"
                                                value={
                                                    newBatch.data.expire_date
                                                }
                                                onChange={(e) =>
                                                    newBatch.setData(
                                                        'expire_date',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                        <Field
                                            label="Jumlah Fisik"
                                            htmlFor="new_batch_counted"
                                            required
                                            error={
                                                newBatch.errors.counted_stock
                                            }
                                        >
                                            <Input
                                                id="new_batch_counted"
                                                type="number"
                                                min="0"
                                                value={
                                                    newBatch.data.counted_stock
                                                }
                                                onChange={(e) =>
                                                    newBatch.setData(
                                                        'counted_stock',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Field>
                                        {isAdmin && (
                                            <Field
                                                label="Harga Beli (per satuan)"
                                                htmlFor="new_batch_price"
                                                required
                                                error={
                                                    newBatch.errors
                                                        .purchase_price
                                                }
                                            >
                                                <PriceInput
                                                    id="new_batch_price"
                                                    type="number"
                                                    min="0"
                                                    step="any"
                                                    value={
                                                        newBatch.data
                                                            .purchase_price
                                                    }
                                                    onChange={(e) =>
                                                        newBatch.setData(
                                                            'purchase_price',
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                            </Field>
                                        )}
                                        <div
                                            className={
                                                isAdmin
                                                    ? 'sm:col-span-2'
                                                    : 'sm:col-span-2 lg:col-span-3'
                                            }
                                        >
                                            <Field
                                                label="Catatan"
                                                htmlFor="new_batch_note"
                                                error={newBatch.errors.note}
                                            >
                                                <Input
                                                    id="new_batch_note"
                                                    value={newBatch.data.note}
                                                    onChange={(e) =>
                                                        newBatch.setData(
                                                            'note',
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                            </Field>
                                        </div>
                                    </div>
                                    {!isAdmin && (
                                        <p className="mt-3 text-xs text-zinc-500 dark:text-zinc-400">
                                            Harga beli batch baru memakai harga
                                            beli terakhir produk; admin dapat
                                            memeriksanya saat meninjau.
                                        </p>
                                    )}
                                    <Button
                                        type="submit"
                                        className="mt-4 cursor-pointer"
                                        disabled={newBatch.processing}
                                    >
                                        Tambah batch baru
                                    </Button>
                                </form>
                            </Section>
                        )}

                        {isAdmin && summary && (
                            <Section
                                title="Tinjauan Admin"
                                actions={
                                    canEdit && summary.uncounted > 0 ? (
                                        <Button
                                            outline
                                            className="cursor-pointer"
                                            onClick={matchSystem}
                                        >
                                            Sama dengan sistem (
                                            {summary.uncounted} belum dihitung)
                                        </Button>
                                    ) : null
                                }
                            >
                                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                                    <Stat
                                        label="Dihitung"
                                        value={`${summary.counted} / ${summary.lines}`}
                                        sub={`${summary.uncounted} belum dihitung`}
                                    />
                                    <Stat
                                        label="Cocok"
                                        value={summary.matched}
                                        sub="batch"
                                    />
                                    <Stat
                                        label="Lebih"
                                        tone="over"
                                        value={
                                            summary.over_quantity
                                                ? `+${summary.over_quantity}`
                                                : '0'
                                        }
                                        sub={`${summary.over} batch · ${formatRupiah(summary.over_value)}`}
                                    />
                                    <Stat
                                        label="Kurang"
                                        tone="short"
                                        value={
                                            summary.short_quantity
                                                ? `-${summary.short_quantity}`
                                                : '0'
                                        }
                                        sub={`${summary.short} batch · ${formatRupiah(summary.short_value)}`}
                                    />
                                </div>
                                <p className="mt-3 text-xs text-zinc-500 dark:text-zinc-400">
                                    Selisih = jumlah fisik − stok sistem saat
                                    baris dihitung. Saat diselesaikan, selisih
                                    itu ditambahkan ke stok batch saat ini, jadi
                                    penjualan setelah dihitung tidak tertimpa.
                                    Nilai memakai harga beli batch.
                                </p>
                            </Section>
                        )}

                        <Section
                            title={`Daftar Hitung (${progress.counted}/${progress.lines} batch)`}
                            actions={
                                progress.lines > 0 ? (
                                    <div className="flex flex-wrap items-center gap-2">
                                        <label className="flex items-center gap-2 text-sm text-zinc-600 dark:text-zinc-400">
                                            <input
                                                type="checkbox"
                                                className="rounded border-zinc-300 dark:border-zinc-600 dark:bg-zinc-800"
                                                checked={sheetUncounted}
                                                onChange={(e) =>
                                                    setSheetUncounted(
                                                        e.target.checked,
                                                    )
                                                }
                                            />
                                            Hanya yang belum dihitung
                                        </label>
                                        <Button
                                            outline
                                            className="cursor-pointer"
                                            // A plain page in a new tab that opens the print dialog.
                                            onClick={() =>
                                                window.open(
                                                    sheetParams(
                                                        'stock-opnames.sheet',
                                                    ),
                                                    '_blank',
                                                    'noopener',
                                                )
                                            }
                                        >
                                            <PrinterIcon />
                                            Cetak lembar hitung
                                        </Button>
                                        <Button
                                            plain
                                            className="cursor-pointer"
                                            // An attachment: the browser downloads it and stays here.
                                            onClick={() =>
                                                window.location.assign(
                                                    sheetParams(
                                                        'stock-opnames.sheet.pdf',
                                                    ),
                                                )
                                            }
                                        >
                                            <ArrowDownTrayIcon />
                                            PDF
                                        </Button>
                                    </div>
                                ) : null
                            }
                        >
                            <div
                                className="h-2 w-full overflow-hidden rounded-full bg-zinc-100 dark:bg-white/10"
                                role="progressbar"
                                aria-valuenow={percent}
                                aria-valuemin={0}
                                aria-valuemax={100}
                                aria-label="Progres hitung"
                            >
                                <div
                                    className="h-full bg-green-600 transition-all dark:bg-green-500"
                                    style={{ width: `${percent}%` }}
                                />
                            </div>

                            <div className="mt-4 flex flex-col gap-3 sm:flex-row">
                                <Input
                                    className="sm:flex-1"
                                    placeholder="Cari produk atau batch di daftar"
                                    aria-label="Cari di daftar hitung"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                />
                                {/* A fixed width, so the search field takes the rest of the row. */}
                                <Select
                                    className="sm:w-56 sm:flex-none"
                                    aria-label="Saring daftar hitung"
                                    value={filter}
                                    onChange={(e) => setFilter(e.target.value)}
                                >
                                    <option value="all">Semua</option>
                                    <option value="uncounted">
                                        Belum dihitung
                                    </option>
                                    <option value="counted">
                                        Sudah dihitung
                                    </option>
                                    {isAdmin && (
                                        <>
                                            <option value="difference">
                                                Ada selisih
                                            </option>
                                            <option value="matched">
                                                Cocok
                                            </option>
                                        </>
                                    )}
                                </Select>
                            </div>

                            {items.length === 0 ? (
                                <p className="mt-6 text-sm text-zinc-500 dark:text-zinc-400">
                                    Belum ada produk di daftar hitung.
                                </p>
                            ) : groups.length === 0 ? (
                                <p className="mt-6 text-sm text-zinc-500 dark:text-zinc-400">
                                    Tidak ada baris yang cocok dengan pencarian
                                    atau saringan.
                                </p>
                            ) : (
                                <Table className="mt-4 [--gutter:theme(spacing.4)]">
                                    <TableHead>
                                        <TableRow>
                                            <TableHeader className="pl-6">
                                                Batch
                                            </TableHeader>
                                            <TableHeader>
                                                Kedaluwarsa
                                            </TableHeader>
                                            {isAdmin && (
                                                <TableHeader className="text-right">
                                                    Stok Sistem
                                                </TableHeader>
                                            )}
                                            <TableHeader>
                                                Jumlah Fisik
                                            </TableHeader>
                                            <TableHeader>Catatan</TableHeader>
                                            {isAdmin && (
                                                <>
                                                    <TableHeader className="text-right">
                                                        Selisih
                                                    </TableHeader>
                                                    <TableHeader className="text-right">
                                                        Nilai
                                                    </TableHeader>
                                                </>
                                            )}
                                            <TableHeader>Status</TableHeader>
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
                                        {groups.map((group) => (
                                            <FragmentGroup
                                                key={group.product.id}
                                                group={group}
                                                columns={columns}
                                                isDraft={canEdit}
                                                onRemoveProduct={(product) =>
                                                    setConfirm({ product })
                                                }
                                            >
                                                {group.items.map((item) => {
                                                    rowIndex += 1;

                                                    return (
                                                        <CountRow
                                                            key={`${item.id}-${item.counted_stock}-${item.note}`}
                                                            event={event}
                                                            item={item}
                                                            index={rowIndex}
                                                            isAdmin={isAdmin}
                                                            isDraft={canEdit}
                                                            onRemove={
                                                                removeNewBatch
                                                            }
                                                        />
                                                    );
                                                })}
                                            </FragmentGroup>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </Section>

                        {isDraft && !isAdmin && (
                            <div className="flex flex-wrap items-center justify-end gap-3">
                                {!allCounted && progress.lines > 0 && (
                                    <p className="text-sm text-zinc-500 dark:text-zinc-400">
                                        {progress.lines - progress.counted}{' '}
                                        batch belum dihitung.
                                    </p>
                                )}
                                <Button
                                    className="cursor-pointer"
                                    disabled={!allCounted}
                                    onClick={() => setConfirm('review')}
                                >
                                    Selesai menghitung, minta review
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
                                    Batalkan Stok Opname
                                </Button>
                                {isInReview && (
                                    <Button
                                        outline
                                        className="cursor-pointer"
                                        onClick={() => setConfirm('return')}
                                    >
                                        Kembalikan ke kasir
                                    </Button>
                                )}
                                <Button
                                    className="cursor-pointer"
                                    disabled={progress.lines === 0}
                                    onClick={() => setConfirm('complete')}
                                >
                                    Selesaikan Stok Opname
                                </Button>
                            </div>
                        )}
                    </div>
                </div>
            </AdminLayout>

            <Dialog
                open={confirm !== null}
                onClose={() => {
                    setConfirm(null);
                    setActionError(null);
                }}
            >
                <DialogTitle>
                    {confirm === 'all'
                        ? 'Tambah semua produk aktif?'
                        : confirm === 'complete'
                          ? 'Selesaikan stok opname?'
                          : confirm === 'cancel'
                            ? 'Batalkan stok opname?'
                            : confirm === 'review'
                              ? 'Minta review admin?'
                              : confirm === 'return'
                                ? 'Kembalikan ke kasir?'
                                : `Hapus ${confirm?.product?.name} dari stok opname?`}
                </DialogTitle>
                <DialogBody>
                    <p className="text-sm text-zinc-600 dark:text-zinc-300">
                        {confirm === 'all' &&
                            'Semua produk aktif beserta batch berstoknya masuk ke daftar hitung. Ini bisa ratusan baris.'}
                        {confirm === 'complete' &&
                            summary &&
                            (summary.over === 0 && summary.short === 0
                                ? `Semua ${summary.lines} batch cocok dengan stok sistem, jadi stok tidak berubah. Stok opname tidak bisa diubah lagi.`
                                : `Stok disesuaikan sekarang: ${summary.over} batch lebih (+${summary.over_quantity}, ${formatRupiah(summary.over_value)}) dan ${summary.short} batch kurang (-${summary.short_quantity}, ${formatRupiah(summary.short_value)}). Stok opname tidak bisa diubah lagi.`)}
                        {confirm === 'cancel' &&
                            'Stok opname dibatalkan dan stok tidak berubah. Hitungan yang sudah diisi tidak dipakai.'}
                        {confirm?.product &&
                            'Semua batch produk ini dihapus dari daftar hitung, termasuk hitungan yang sudah diisi.'}
                        {confirm === 'review' &&
                            'Semua batch sudah dihitung. Setelah diajukan, hitungan tidak bisa diubah lagi kecuali admin mengembalikannya untuk dihitung ulang.'}
                        {confirm === 'return' &&
                            'Status kembali menjadi Draft dan kasir bisa mengubah hitungan lagi. Tulis apa yang perlu dihitung ulang.'}
                    </p>
                    {confirm === 'return' && (
                        <Textarea
                            className="mt-3"
                            rows={3}
                            maxLength={255}
                            resizable={false}
                            placeholder="Contoh: hitung ulang rak B, selisih Amoxan terlalu besar"
                            aria-label="Catatan untuk kasir"
                            value={returnNote}
                            onChange={(e) => setReturnNote(e.target.value)}
                        />
                    )}
                    {confirm === 'complete' && summary?.uncounted > 0 && (
                        <p className="mt-3 text-sm font-medium text-yellow-700 dark:text-yellow-300">
                            Masih ada {summary.uncounted} batch belum dihitung.
                            Isi dulu atau gunakan &quot;Sama dengan
                            sistem&quot;.
                        </p>
                    )}
                    {actionError && (
                        <p className="mt-3 text-sm font-medium text-red-600 dark:text-red-400">
                            {actionError}
                        </p>
                    )}
                </DialogBody>
                <DialogActions>
                    <Button
                        plain
                        onClick={() => {
                            setConfirm(null);
                            setActionError(null);
                        }}
                    >
                        Kembali
                    </Button>
                    <Button
                        className="cursor-pointer"
                        disabled={processing || add.processing}
                        onClick={runConfirm}
                    >
                        Ya, lanjutkan
                    </Button>
                </DialogActions>
            </Dialog>
        </>
    );
}

/**
 * A product heading row followed by its batch rows.
 */
function FragmentGroup({ group, columns, isDraft, onRemoveProduct, children }) {
    return (
        <>
            <TableRow>
                <TableCell
                    colSpan={columns}
                    className="bg-zinc-50 dark:bg-white/5"
                >
                    <div className="flex items-center justify-between gap-3">
                        <span className="font-semibold">
                            {group.product.name}
                            <span className="ml-2 text-xs font-normal text-zinc-500 dark:text-zinc-400">
                                {group.product.unit}
                                {group.product.packages?.length > 0 &&
                                    ` · hitung dalam ${group.product.unit}; ${group.product.packages
                                        .map(
                                            (pkg) =>
                                                `1 ${pkg.unit} = ${pkg.factor.toLocaleString('id-ID')} ${group.product.unit}`,
                                        )
                                        .join(', ')}`}
                            </span>
                            {group.product.status === 'inactive' && (
                                <span className="ml-2 text-xs font-medium text-yellow-700 dark:text-yellow-300">
                                    (nonaktif)
                                </span>
                            )}
                        </span>
                        {isDraft && (
                            <Button
                                plain
                                className="cursor-pointer text-xs text-red-600"
                                onClick={() => onRemoveProduct(group.product)}
                            >
                                Hapus produk
                            </Button>
                        )}
                    </div>
                </TableCell>
            </TableRow>
            {children}
        </>
    );
}
