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
import { formatDate, formatRupiah } from '@/utils.js';

const badgeClass =
    'inline-flex items-center rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset';

const statusClass = {
    draft: 'bg-yellow-50 text-yellow-800 ring-yellow-600/20 dark:bg-yellow-500/10 dark:text-yellow-200 dark:ring-yellow-500/30',
    completed:
        'bg-green-50 text-green-700 ring-green-600/20 dark:bg-green-500/10 dark:text-green-300 dark:ring-green-500/30',
    cancelled:
        'bg-zinc-50 text-zinc-600 ring-zinc-500/20 dark:bg-white/5 dark:text-zinc-300 dark:ring-white/10',
};

function Field({ label, htmlFor, error, children }) {
    return (
        <div className="min-w-0">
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

function Section({ title, children }) {
    return (
        <section className="rounded-xl border border-zinc-950/10 p-4 dark:border-white/10 sm:p-5">
            <Subheading className="mb-4">{title}</Subheading>
            {children}
        </section>
    );
}

export default function StockEventShow({
    event,
    typeLabel,
    statuses,
    success,
}) {
    const isDraft = event.status === 'draft';
    const [confirm, setConfirm] = useState(null); // 'complete' | 'cancel'
    const [selected, setSelected] = useState(null);
    const [editing, setEditing] = useState(null);
    const productSelectRef = useRef(null);
    const [actionError, setActionError] = useState(null);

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
            purchase_price: row.purchase_price,
            sell_price: row.sell_price ?? '',
        });
        setEditing(row);
        setSelected(row.product ?? null);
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
        const name = confirm === 'complete' ? 'complete' : 'cancel';

        const post = () =>
            router.post(
                route(`stock-events.${name}`, event.id),
                {},
                {
                    preserveScroll: true,
                    onSuccess: () => setConfirm(null),
                    onError: (errors) => {
                        setActionError(
                            errors.event ?? 'Gagal memproses event.',
                        );
                    },
                },
            );

        // Unsaved changes to the receipt data are saved first, so completing
        // never drops a supplier or invoice number typed in but not saved.
        if (name === 'complete' && header.isDirty) {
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

    const total = event.items.reduce(
        (sum, row) => sum + row.quantity * Number(row.purchase_price),
        0,
    );

    // Margin on the purchase price, using the new sell price when one is
    // typed, else the product's current one.
    const sellForMargin =
        item.data.sell_price !== ''
            ? Number(item.data.sell_price)
            : selected
              ? Number(selected.general_sell_price)
              : null;
    const buy = Number(item.data.purchase_price);
    const margin =
        sellForMargin !== null && buy > 0 ? sellForMargin - buy : null;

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

                    <div className="mt-6 space-y-5">
                        {isDraft ? (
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

                        {isDraft && (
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
                                                        includeInactive
                                                        onChange={(product) => {
                                                            setSelected(
                                                                product || null,
                                                            );
                                                            item.setData(
                                                                'product_id',
                                                                product?.id ??
                                                                    '',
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
                                        <Field
                                            label="Harga Beli (per satuan)"
                                            htmlFor="purchase_price"
                                            error={item.errors.purchase_price}
                                        >
                                            <PriceInput
                                                id="purchase_price"
                                                type="number"
                                                min="0"
                                                step="any"
                                                value={item.data.purchase_price}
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
                                            label="Harga Jual Baru (opsional)"
                                            htmlFor="sell_price"
                                            error={item.errors.sell_price}
                                        >
                                            <PriceInput
                                                id="sell_price"
                                                type="number"
                                                min="0"
                                                step="any"
                                                value={item.data.sell_price}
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
                                            {margin !== null && (
                                                <p className="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                                                    Margin{' '}
                                                    {formatRupiah(margin)} (
                                                    {(
                                                        (margin / buy) *
                                                        100
                                                    ).toFixed(1)}
                                                    %)
                                                    {item.data.sell_price === ''
                                                        ? ' dari harga jual sekarang'
                                                        : ''}
                                                </p>
                                            )}
                                            <p className="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                                Kosongkan agar harga jual tidak
                                                berubah.
                                            </p>
                                        </Field>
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
                                            <TableHeader className="text-right">
                                                Harga Beli
                                            </TableHeader>
                                            <TableHeader className="text-right">
                                                Harga Jual Baru
                                            </TableHeader>
                                            <TableHeader className="text-right">
                                                Subtotal
                                            </TableHeader>
                                            {isDraft && (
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
                                                <TableCell className="text-right">
                                                    {formatRupiah(
                                                        row.purchase_price,
                                                    )}
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    {row.sell_price !== null
                                                        ? formatRupiah(
                                                              row.sell_price,
                                                          )
                                                        : '-'}
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    {formatRupiah(
                                                        row.quantity *
                                                            row.purchase_price,
                                                    )}
                                                </TableCell>
                                                {isDraft && (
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
                            <p className="mt-4 text-right text-sm font-semibold">
                                Total nilai: {formatRupiah(total)}
                            </p>
                        </Section>

                        {isDraft && (
                            <div className="flex flex-wrap justify-end gap-3">
                                <Button
                                    outline
                                    className="cursor-pointer text-red-600"
                                    onClick={() => setConfirm('cancel')}
                                >
                                    Batalkan Draft
                                </Button>
                                <Button
                                    className="cursor-pointer"
                                    disabled={event.items.length === 0}
                                    onClick={() => setConfirm('complete')}
                                >
                                    Selesaikan Penerimaan
                                </Button>
                            </div>
                        )}
                    </div>
                </div>
            </AdminLayout>

            <Dialog open={confirm !== null} onClose={closeConfirm}>
                <DialogTitle>
                    {confirm === 'complete'
                        ? 'Selesaikan Penerimaan?'
                        : 'Batalkan Draft?'}
                </DialogTitle>
                <DialogBody>
                    <p className="text-sm text-zinc-600 dark:text-zinc-300">
                        {confirm === 'complete'
                            ? `Stok ${event.items.length} barang akan bertambah sekarang dan penerimaan tidak bisa diubah lagi.${header.isDirty ? ' Perubahan di Data Penerimaan yang belum disimpan akan disimpan dulu.' : ''}`
                            : 'Draft dibatalkan dan tidak mengubah stok. Draft yang dibatalkan tidak bisa dibuka lagi.'}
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
                            ? 'Ya, Selesaikan'
                            : 'Ya, Batalkan'}
                    </Button>
                </DialogActions>
            </Dialog>
        </>
    );
}
