import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import clsx from 'clsx';
import AdminLayout from '@/Layouts/AdminLayout';
import InputError from '@/Components/InputError';
import { Button } from '@/Components/Catalyst/button';
import { Checkbox } from '@/Components/Catalyst/checkbox';
import { Heading } from '@/Components/Catalyst/heading';
import { Input } from '@/Components/Catalyst/input';
import { Select } from '@/Components/Catalyst/select';
import { Text } from '@/Components/Catalyst/text';
import { Textarea } from '@/Components/Catalyst/textarea';
import {
    Dialog,
    DialogActions,
    DialogBody,
    DialogDescription,
    DialogTitle,
} from '@/Components/Catalyst/dialog';
import {
    Pagination,
    PaginationList,
    PaginationNext,
    PaginationPage,
    PaginationPrevious,
} from '@/Components/Catalyst/pagination';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/Catalyst/table';
import {
    ArchiveBoxXMarkIcon,
    MagnifyingGlassIcon,
    PencilSquareIcon,
} from '@heroicons/react/24/outline/index.js';
import SupplierFilter from '@/Pages/Products/Components/SupplierFilter';
import { formatDate, formatRupiah } from '@/utils.js';

const badgeClass =
    'inline-flex items-center rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset';

const groupStyle = {
    return_due: {
        badge: 'bg-orange-50 text-orange-800 ring-orange-600/20 dark:bg-orange-500/10 dark:text-orange-200 dark:ring-orange-500/30',
        count: 'text-orange-700 dark:text-orange-300',
    },
    return_passed: {
        badge: 'bg-yellow-50 text-yellow-800 ring-yellow-600/20 dark:bg-yellow-500/10 dark:text-yellow-200 dark:ring-yellow-500/30',
        count: 'text-yellow-700 dark:text-yellow-300',
    },
    expired: {
        badge: 'bg-red-50 text-red-700 ring-red-600/20 dark:bg-red-500/10 dark:text-red-300 dark:ring-red-500/30',
        count: 'text-red-700 dark:text-red-400',
    },
    upcoming: {
        badge: 'bg-blue-50 text-blue-700 ring-blue-600/20 dark:bg-blue-500/10 dark:text-blue-300 dark:ring-blue-500/30',
        count: 'text-blue-700 dark:text-blue-300',
    },
};

const followUpStyle = {
    submitted:
        'bg-green-50 text-green-700 ring-green-600/20 dark:bg-green-500/10 dark:text-green-300 dark:ring-green-500/30',
    not_returnable:
        'bg-zinc-50 text-zinc-600 ring-zinc-500/20 dark:bg-white/5 dark:text-zinc-300 dark:ring-white/10',
};

const NOT_FOLLOWED_UP = 'Belum ditindak';

// "12 hari lagi" / "Lewat 3 hari"; `today` names day zero.
const relativeDays = (days, today) => {
    if (days === 0) {
        return today;
    }

    return days > 0 ? `${days} hari lagi` : `Lewat ${-days} hari`;
};

export default function ExpiryIndex({
    items,
    meta,
    summary,
    filters,
    groups,
    returnStatuses,
    suppliers,
    undatedCount,
    settings,
    success,
}) {
    const { auth, errors } = usePage().props;
    const isAdmin = auth.user.role === 'admin';
    // Batches to put into a stock out for destruction, waiting for confirmation.
    const [disposing, setDisposing] = useState(null);
    const [disposeProcessing, setDisposeProcessing] = useState(false);

    const dispose = () =>
        router.post(
            route('stock-outs.disposal-batches.store'),
            { batch_ids: disposing.map((row) => row.id) },
            {
                onStart: () => setDisposeProcessing(true),
                onFinish: () => setDisposeProcessing(false),
                onSuccess: () => {
                    setDisposing(null);
                    setSelected([]);
                },
                onError: () => setDisposing(null),
            },
        );
    const disposeError = errors?.batch_ids ?? errors?.event;

    const [search, setSearch] = useState(filters.search ?? '');
    const [selected, setSelected] = useState([]);
    const [editing, setEditing] = useState(null);

    const form = useForm({
        batch_ids: [],
        return_status: '',
        return_note: '',
    });

    const groupHints = {
        return_due: `Batas retur ${settings.return_due_days} hari lagi atau kurang`,
        return_passed: 'Belum kedaluwarsa, tapi batas retur sudah lewat',
        expired: 'Pisahkan dari rak penjualan',
        upcoming: `Batas retur ${settings.return_due_days + 1}–${settings.upcoming_days} hari lagi`,
    };

    const queryParams = Object.fromEntries(
        Object.entries({ ...filters, per_page: meta.per_page }).filter(
            ([, value]) => value,
        ),
    );

    const performSearch = (changes = {}) => {
        const params = {
            ...queryParams,
            search: search || undefined,
            ...changes,
        };

        router.get(
            route(
                'expiry.index',
                Object.fromEntries(
                    Object.entries(params).filter(([, value]) => value),
                ),
            ),
        );
    };

    const pageHref = (page) => route('expiry.index', { ...queryParams, page });

    const pages = useMemo(() => {
        const list = [];
        const from = Math.max(1, meta.current_page - 3);
        const to = Math.min(meta.total_pages, meta.current_page + 3);

        for (let page = from; page <= to; page++) {
            list.push(page);
        }

        return list;
    }, [meta]);

    const pageIds = items.map((item) => item.id);
    const selectedOnPage = pageIds.filter((id) => selected.includes(id));
    const allSelected =
        pageIds.length > 0 && selectedOnPage.length === pageIds.length;

    const toggle = (id, checked) =>
        setSelected((current) =>
            checked
                ? [...current, id]
                : current.filter((value) => value !== id),
        );

    // `row` is set for a single batch (its values are prefilled), else the
    // selected batches are updated together.
    const openFollowUp = (row = null) => {
        form.clearErrors();
        form.setData({
            batch_ids: row ? [row.id] : selectedOnPage,
            return_status: row ? (row.return_status ?? '') : 'submitted',
            return_note: row ? (row.return_note ?? '') : '',
        });
        setEditing({ row, count: row ? 1 : selectedOnPage.length });
    };

    const saveFollowUp = (event) => {
        event.preventDefault();

        form.patch(route('expiry.follow-up'), {
            preserveScroll: true,
            onSuccess: () => {
                setEditing(null);
                setSelected([]);
            },
        });
    };

    const hasFilters = Object.values(filters).some(Boolean);
    const batchErrors = Object.entries(form.errors).find(([key]) =>
        key.startsWith('batch_ids'),
    )?.[1];

    return (
        <>
            <Head title="Pantau Kedaluwarsa" />

            <AdminLayout>
                <Heading>Pantau Kedaluwarsa</Heading>
                <Text className="mt-1">
                    Batch berstok yang sudah kedaluwarsa atau mendekati batas
                    retur ke PBF. Batas retur diatur di data tiap supplier
                    (default {settings.default_return_days} hari sebelum
                    kedaluwarsa). Tindak lanjut tidak mengubah stok; batch yang
                    harus dibuang dimasukkan ke Barang Keluar lewat tombol
                    Musnahkan.
                    {isAdmin && (
                        <>
                            {' '}
                            <Link
                                href={route('settings.expiry.edit')}
                                className="font-medium text-zinc-950 underline dark:text-white"
                            >
                                Ubah default
                            </Link>
                        </>
                    )}
                </Text>

                {success && (
                    <div className="mt-2 text-sm font-medium text-green-600 dark:text-green-400">
                        {success}
                    </div>
                )}

                {disposeError && (
                    <div className="mt-2 text-sm font-medium text-red-600 dark:text-red-400">
                        {disposeError}
                    </div>
                )}

                {undatedCount > 0 && (
                    <div className="mt-4 border-l-4 border-yellow-400 bg-yellow-50 p-3 text-sm text-yellow-700 dark:bg-yellow-950/40 dark:text-yellow-200">
                        {undatedCount} batch berstok belum punya tanggal
                        kedaluwarsa sehingga tidak bisa dipantau.
                    </div>
                )}

                <div className="mt-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
                    {Object.entries(groups).map(([value, label]) => {
                        const current = filters.group === value;

                        return (
                            <button
                                key={value}
                                type="button"
                                aria-pressed={current}
                                onClick={() =>
                                    performSearch({
                                        group: current ? undefined : value,
                                    })
                                }
                                className={clsx(
                                    'flex cursor-pointer flex-col items-start rounded-xl border p-4 text-left',
                                    current
                                        ? 'border-zinc-900 ring-1 ring-zinc-900 dark:border-white dark:ring-white'
                                        : 'border-zinc-950/10 hover:border-zinc-950/30 dark:border-white/10 dark:hover:border-white/30',
                                )}
                            >
                                <span className="text-sm font-medium text-zinc-950 dark:text-white">
                                    {label}
                                </span>
                                <span
                                    className={clsx(
                                        'mt-1 text-2xl font-semibold tabular-nums',
                                        groupStyle[value].count,
                                    )}
                                >
                                    {summary[value].count}
                                    <span className="ml-1 text-sm font-normal">
                                        batch
                                    </span>
                                </span>
                                <span className="text-xs text-zinc-600 dark:text-zinc-300">
                                    {summary[value].open} belum ditindak
                                </span>
                                {isAdmin && (
                                    <span className="text-xs text-zinc-600 dark:text-zinc-300">
                                        Modal{' '}
                                        {formatRupiah(summary[value].value)}
                                    </span>
                                )}
                                <span className="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                                    {groupHints[value]}
                                </span>
                            </button>
                        );
                    })}
                </div>

                <form
                    className="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        performSearch();
                    }}
                >
                    <div className="flex min-w-0 items-end gap-2">
                        <label className="min-w-0 flex-1 text-sm text-zinc-600 dark:text-zinc-300">
                            Produk atau batch
                            <Input
                                className="mt-1"
                                value={search}
                                placeholder="Cari produk"
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                            />
                        </label>
                        <Button
                            type="submit"
                            aria-label="Cari"
                            className="cursor-pointer"
                        >
                            <MagnifyingGlassIcon className="size-5" />
                        </Button>
                    </div>
                    <div className="min-w-0">
                        <SupplierFilter
                            suppliers={suppliers}
                            value={filters.supplier}
                            onChange={(supplier) =>
                                performSearch({
                                    supplier: supplier || undefined,
                                })
                            }
                        />
                    </div>
                    <label className="min-w-0 text-sm text-zinc-600 dark:text-zinc-300">
                        Tindak lanjut
                        <Select
                            className="mt-1"
                            value={filters.follow_up ?? ''}
                            onChange={(event) =>
                                performSearch({
                                    follow_up: event.target.value || undefined,
                                })
                            }
                        >
                            <option value="">Semua</option>
                            <option value="open">{NOT_FOLLOWED_UP}</option>
                            {Object.entries(returnStatuses).map(
                                ([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ),
                            )}
                        </Select>
                    </label>
                    <div className="flex items-end gap-2">
                        <label className="w-28 text-sm text-zinc-600 dark:text-zinc-300">
                            Per halaman
                            <Select
                                className="mt-1"
                                value={meta.per_page}
                                onChange={(event) =>
                                    performSearch({
                                        per_page: event.target.value,
                                    })
                                }
                            >
                                {[...new Set([10, 25, 50, 100, meta.per_page])]
                                    .sort((a, b) => a - b)
                                    .map((size) => (
                                        <option key={size} value={size}>
                                            {size}
                                        </option>
                                    ))}
                            </Select>
                        </label>
                        {hasFilters && (
                            <Button
                                type="button"
                                outline
                                className="cursor-pointer"
                                onClick={() =>
                                    router.get(route('expiry.index'))
                                }
                            >
                                Reset
                            </Button>
                        )}
                    </div>
                </form>

                {isAdmin && selectedOnPage.length > 0 && (
                    <div className="mt-5 flex flex-wrap items-center gap-3">
                        <Text>{selectedOnPage.length} batch dipilih</Text>
                        <Button
                            className="cursor-pointer"
                            onClick={() => openFollowUp()}
                        >
                            Tindak lanjuti
                        </Button>
                        <Button
                            outline
                            className="cursor-pointer"
                            onClick={() =>
                                setDisposing(
                                    items.filter((item) =>
                                        selectedOnPage.includes(item.id),
                                    ),
                                )
                            }
                        >
                            Musnahkan
                        </Button>
                        <Button
                            plain
                            className="cursor-pointer"
                            onClick={() => setSelected([])}
                        >
                            Batal pilih
                        </Button>
                    </div>
                )}

                {items.length === 0 ? (
                    <Text className="mt-10">
                        {hasFilters
                            ? 'Tidak ada batch yang cocok dengan filter atau pencarian.'
                            : 'Tidak ada batch yang kedaluwarsa atau mendekati batas retur.'}
                    </Text>
                ) : (
                    <Table className="mt-6 [--gutter:theme(spacing.6)] lg:[--gutter:theme(spacing.10)]">
                        <TableHead>
                            <TableRow>
                                {isAdmin && (
                                    <TableHeader className="w-px">
                                        <Checkbox
                                            aria-label="Pilih semua di halaman ini"
                                            checked={allSelected}
                                            indeterminate={
                                                !allSelected &&
                                                selectedOnPage.length > 0
                                            }
                                            onChange={(checked) =>
                                                setSelected(
                                                    checked ? pageIds : [],
                                                )
                                            }
                                        />
                                    </TableHeader>
                                )}
                                <TableHeader>Produk</TableHeader>
                                <TableHeader>Kedaluwarsa</TableHeader>
                                <TableHeader>Batas Retur</TableHeader>
                                <TableHeader>PBF / Supplier</TableHeader>
                                <TableHeader className="text-right">
                                    Stok
                                </TableHeader>
                                {isAdmin && (
                                    <TableHeader className="text-right">
                                        Nilai Modal
                                    </TableHeader>
                                )}
                                <TableHeader>Tindak Lanjut</TableHeader>
                                <TableHeader className="w-px text-right">
                                    Aksi
                                </TableHeader>
                            </TableRow>
                        </TableHead>
                        <TableBody>
                            {items.map((item) => (
                                <TableRow key={item.id}>
                                    {isAdmin && (
                                        <TableCell className="w-px">
                                            <Checkbox
                                                aria-label={`Pilih ${item.product_name}`}
                                                checked={selected.includes(
                                                    item.id,
                                                )}
                                                onChange={(checked) =>
                                                    toggle(item.id, checked)
                                                }
                                            />
                                        </TableCell>
                                    )}
                                    <TableCell className="min-w-48 whitespace-normal">
                                        <Link
                                            href={route(
                                                'products.show',
                                                item.product_id,
                                            )}
                                            className="font-medium text-zinc-950 hover:underline dark:text-white"
                                        >
                                            {item.product_name}
                                        </Link>
                                        <div className="text-xs text-zinc-500 dark:text-zinc-400">
                                            Batch {item.batch_number || '-'}
                                        </div>
                                    </TableCell>
                                    <TableCell>
                                        <div>
                                            {formatDate(item.expire_date)}
                                        </div>
                                        <div className="text-xs text-zinc-500 dark:text-zinc-400">
                                            {relativeDays(
                                                item.days_to_expiry,
                                                'Hari ini',
                                            )}
                                        </div>
                                        <span
                                            className={clsx(
                                                badgeClass,
                                                'mt-1',
                                                groupStyle[item.group].badge,
                                            )}
                                        >
                                            {groups[item.group]}
                                        </span>
                                    </TableCell>
                                    <TableCell>
                                        <div>
                                            {formatDate(item.return_deadline)}
                                        </div>
                                        <div className="text-xs text-zinc-500 dark:text-zinc-400">
                                            {relativeDays(
                                                item.days_to_deadline,
                                                'Hari terakhir',
                                            )}
                                        </div>
                                    </TableCell>
                                    <TableCell className="min-w-40 whitespace-normal">
                                        <div>{item.supplier?.name ?? '-'}</div>
                                        {item.supplier?.phone_number && (
                                            <div className="text-xs text-zinc-500 dark:text-zinc-400">
                                                {item.supplier.phone_number}
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {item.stock} {item.unit}
                                    </TableCell>
                                    {isAdmin && (
                                        <TableCell className="text-right tabular-nums">
                                            {formatRupiah(item.value)}
                                        </TableCell>
                                    )}
                                    <TableCell className="min-w-40 whitespace-normal">
                                        {item.return_status ? (
                                            <span
                                                className={clsx(
                                                    badgeClass,
                                                    followUpStyle[
                                                        item.return_status
                                                    ],
                                                )}
                                            >
                                                {
                                                    returnStatuses[
                                                        item.return_status
                                                    ]
                                                }
                                            </span>
                                        ) : (
                                            <span className="text-zinc-500 dark:text-zinc-400">
                                                {NOT_FOLLOWED_UP}
                                            </span>
                                        )}
                                        {item.return_note && (
                                            <div className="mt-1 break-words text-xs text-zinc-500 dark:text-zinc-400">
                                                {item.return_note}
                                            </div>
                                        )}
                                        {item.return_updated_at && (
                                            <div className="mt-1 text-xs text-zinc-400 dark:text-zinc-500">
                                                Diperbarui{' '}
                                                {formatDate(
                                                    item.return_updated_at,
                                                )}
                                            </div>
                                        )}
                                        {item.stock_out && (
                                            <div className="mt-1 text-xs font-medium text-red-700 dark:text-red-300">
                                                Akan keluar lewat{' '}
                                                {item.stock_out.can_open ? (
                                                    <Link
                                                        href={route(
                                                            'stock-outs.show',
                                                            item.stock_out.id,
                                                        )}
                                                        className="underline"
                                                    >
                                                        {item.stock_out.number}
                                                    </Link>
                                                ) : (
                                                    item.stock_out.number
                                                )}
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell className="w-px text-right">
                                        <div className="inline-flex items-center gap-2">
                                            {isAdmin && (
                                                <Button
                                                    outline
                                                    className="size-9 shrink-0 cursor-pointer !p-0"
                                                    aria-label={`Tindak lanjuti ${item.product_name}`}
                                                    title="Tindak lanjuti"
                                                    onClick={() =>
                                                        openFollowUp(item)
                                                    }
                                                >
                                                    <PencilSquareIcon
                                                        aria-hidden="true"
                                                        className="size-4"
                                                    />
                                                </Button>
                                            )}
                                            <Button
                                                outline
                                                disabled={Boolean(
                                                    item.stock_out,
                                                )}
                                                className={clsx(
                                                    'size-9 shrink-0 !p-0 text-red-600',
                                                    item.stock_out
                                                        ? 'cursor-not-allowed'
                                                        : 'cursor-pointer',
                                                )}
                                                aria-label={`Musnahkan ${item.product_name}`}
                                                title={
                                                    item.stock_out
                                                        ? `Sudah ada di ${item.stock_out.number}`
                                                        : 'Musnahkan (masukkan ke Barang Keluar)'
                                                }
                                                onClick={() =>
                                                    setDisposing([item])
                                                }
                                            >
                                                <ArchiveBoxXMarkIcon
                                                    aria-hidden="true"
                                                    className="size-4"
                                                />
                                            </Button>
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}

                {meta.total_pages > 1 && (
                    <Pagination className="mt-6">
                        <PaginationPrevious
                            href={
                                meta.current_page > 1
                                    ? pageHref(meta.current_page - 1)
                                    : null
                            }
                        />
                        <PaginationList>
                            {pages.map((page) => (
                                <PaginationPage
                                    key={page}
                                    href={pageHref(page)}
                                    current={page === meta.current_page}
                                >
                                    {page}
                                </PaginationPage>
                            ))}
                        </PaginationList>
                        <PaginationNext
                            href={
                                meta.current_page < meta.total_pages
                                    ? pageHref(meta.current_page + 1)
                                    : null
                            }
                        />
                    </Pagination>
                )}
            </AdminLayout>

            <Dialog
                open={disposing !== null}
                onClose={() => setDisposing(null)}
            >
                <DialogTitle>Musnahkan Batch?</DialogTitle>
                <DialogDescription>
                    {disposing?.length === 1
                        ? `${disposing[0].product_name}, batch ${disposing[0].batch_number || '-'} (${disposing[0].stock} ${disposing[0].unit ?? ''})`
                        : `${disposing?.length ?? 0} batch dipilih.`}
                </DialogDescription>
                <DialogBody>
                    <p className="text-sm text-zinc-600 dark:text-zinc-300">
                        Seluruh stok batch dimasukkan ke Barang Keluar Anda
                        dengan alasan Pemusnahan (draft baru dibuat bila belum
                        ada). Stok baru berkurang setelah Barang Keluar
                        diselesaikan admin.
                    </p>
                    {disposing?.some((row) => row.stock_out) && (
                        <p className="mt-2 text-sm text-zinc-600 dark:text-zinc-300">
                            Batch yang sudah ada di Barang Keluar lain dilewati.
                        </p>
                    )}
                </DialogBody>
                <DialogActions>
                    <Button
                        plain
                        type="button"
                        className="cursor-pointer"
                        onClick={() => setDisposing(null)}
                    >
                        Batal
                    </Button>
                    <Button
                        className="cursor-pointer"
                        disabled={disposeProcessing}
                        onClick={dispose}
                    >
                        {disposeProcessing ? 'Memproses…' : 'Ya, Musnahkan'}
                    </Button>
                </DialogActions>
            </Dialog>

            <Dialog open={editing !== null} onClose={() => setEditing(null)}>
                <form onSubmit={saveFollowUp}>
                    <DialogTitle>Tindak Lanjut Retur</DialogTitle>
                    <DialogDescription>
                        {editing?.row
                            ? `${editing.row.product_name}, batch ${editing.row.batch_number || '-'}`
                            : `${editing?.count ?? 0} batch dipilih. Catatan yang dikosongkan tidak menghapus catatan lama.`}
                    </DialogDescription>
                    <DialogBody className="space-y-4">
                        <label className="block text-sm text-zinc-600 dark:text-zinc-300">
                            Status
                            <Select
                                className="mt-1"
                                value={form.data.return_status}
                                onChange={(event) =>
                                    form.setData(
                                        'return_status',
                                        event.target.value,
                                    )
                                }
                            >
                                <option value="">{NOT_FOLLOWED_UP}</option>
                                {Object.entries(returnStatuses).map(
                                    ([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ),
                                )}
                            </Select>
                            <InputError
                                message={form.errors.return_status}
                                className="mt-2"
                            />
                        </label>
                        <label className="block text-sm text-zinc-600 dark:text-zinc-300">
                            Catatan
                            <Textarea
                                className="mt-1"
                                rows={3}
                                maxLength={255}
                                placeholder="Mis. nomor surat retur atau nama sales yang dihubungi"
                                value={form.data.return_note}
                                onChange={(event) =>
                                    form.setData(
                                        'return_note',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={form.errors.return_note}
                                className="mt-2"
                            />
                        </label>
                        <InputError message={batchErrors} />
                    </DialogBody>
                    <DialogActions>
                        <Button
                            plain
                            type="button"
                            className="cursor-pointer"
                            onClick={() => setEditing(null)}
                        >
                            Batal
                        </Button>
                        <Button
                            type="submit"
                            className="cursor-pointer"
                            disabled={form.processing}
                        >
                            {form.processing ? 'Menyimpan…' : 'Simpan'}
                        </Button>
                    </DialogActions>
                </form>
            </Dialog>
        </>
    );
}
