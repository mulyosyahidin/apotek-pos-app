import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import InputError from '@/Components/InputError';
import RequiredMark from '@/Components/RequiredMark';
import TablePagination from '@/Components/TablePagination';
import { Button } from '@/Components/Catalyst/button';
import {
    Dialog,
    DialogActions,
    DialogBody,
    DialogDescription,
    DialogTitle,
} from '@/Components/Catalyst/dialog';
import { Heading } from '@/Components/Catalyst/heading';
import { Input } from '@/Components/Catalyst/input';
import { Select } from '@/Components/Catalyst/select';
import { Text } from '@/Components/Catalyst/text';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/Catalyst/table';
import {
    EyeIcon,
    MagnifyingGlassIcon,
    PencilSquareIcon,
} from '@heroicons/react/24/outline/index.js';
import SupplierSelect from '@/Pages/Products/Components/SupplierSelect';
import { formatDate, formatRupiah } from '@/utils.js';
import { badgeClass, isOpenStatus, statusClass } from './status';

export default function PurchaseOrdersIndex({
    items,
    meta,
    filters,
    statuses,
    isAdmin,
    success,
}) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [startDate, setStartDate] = useState(filters.start_date ?? '');
    const [endDate, setEndDate] = useState(filters.end_date ?? '');
    const [starting, setStarting] = useState(false);

    const start = useForm({ supplier_id: '' });

    const hasFilters = Boolean(
        filters.search ||
        filters.status ||
        filters.start_date ||
        filters.end_date,
    );

    // Any filter left empty is dropped from the URL.
    const performSearch = (overrides = {}) => {
        const params = {
            search,
            status: filters.status,
            start_date: startDate,
            end_date: endDate,
            ...overrides,
        };

        router.get(
            route(
                'purchase-orders.index',
                Object.fromEntries(
                    Object.entries(params).filter(([, value]) => value),
                ),
            ),
        );
    };

    const pageHref = (page) =>
        route('purchase-orders.index', {
            page,
            search: filters.search ?? undefined,
            status: filters.status ?? undefined,
            start_date: filters.start_date ?? undefined,
            end_date: filters.end_date ?? undefined,
        });

    const closeStart = () => {
        setStarting(false);
        start.reset();
        start.clearErrors();
    };

    const submitStart = (e) => {
        e.preventDefault();
        start.post(route('purchase-orders.store'));
    };

    return (
        <>
            <Head title="Pemesanan" />

            <AdminLayout>
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <Heading>Pemesanan</Heading>
                        <Text className="mt-1">
                            Surat pesanan (SP) ke supplier. Pemesanan tidak
                            mengubah stok; stok bertambah lewat Penerimaan
                            Barang.
                        </Text>
                    </div>
                    <Button
                        className="cursor-pointer"
                        onClick={() => setStarting(true)}
                    >
                        Buat Pemesanan
                    </Button>
                </div>

                {success && (
                    <div className="mt-2 text-sm font-medium text-green-600 dark:text-green-400">
                        {success}
                    </div>
                )}

                <form
                    className="mt-5 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end"
                    onSubmit={(event) => {
                        event.preventDefault();
                        performSearch();
                    }}
                >
                    <div className="order-first flex items-end gap-2 sm:order-none sm:min-w-48 sm:flex-1 sm:gap-3">
                        <label className="min-w-0 flex-1 text-sm text-zinc-600 dark:text-zinc-300">
                            Cari pemesanan
                            <Input
                                className="mt-1"
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="Nomor, supplier, produk, catatan"
                                value={search}
                            />
                        </label>
                        <Button
                            type="submit"
                            aria-label="Cari pemesanan"
                            className="cursor-pointer"
                        >
                            <MagnifyingGlassIcon className="size-5" />
                        </Button>
                    </div>
                    <label className="text-sm text-zinc-600 dark:text-zinc-300">
                        Status
                        <Select
                            className="mt-1"
                            value={filters.status ?? ''}
                            onChange={(event) =>
                                performSearch({ status: event.target.value })
                            }
                        >
                            <option value="">Semua status</option>
                            {Object.entries(statuses).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </Select>
                    </label>
                    <label className="text-sm text-zinc-600 dark:text-zinc-300">
                        Dari tanggal
                        <Input
                            className="mt-1"
                            type="date"
                            value={startDate}
                            max={endDate || undefined}
                            onChange={(event) =>
                                setStartDate(event.target.value)
                            }
                        />
                    </label>
                    <label className="text-sm text-zinc-600 dark:text-zinc-300">
                        Sampai tanggal
                        <Input
                            className="mt-1"
                            type="date"
                            value={endDate}
                            min={startDate || undefined}
                            onChange={(event) => setEndDate(event.target.value)}
                        />
                    </label>
                    {hasFilters && (
                        <Button
                            type="button"
                            outline
                            className="cursor-pointer"
                            onClick={() =>
                                router.get(route('purchase-orders.index'))
                            }
                        >
                            Reset
                        </Button>
                    )}
                </form>

                {items.length === 0 ? (
                    <Text className="mt-10">
                        {hasFilters
                            ? 'Tidak ada pemesanan yang cocok dengan pencarian atau filter.'
                            : 'Belum ada pemesanan.'}
                    </Text>
                ) : (
                    <>
                        <Table className="mt-8 [--gutter:theme(spacing.6)] lg:[--gutter:theme(spacing.10)]">
                            <TableHead>
                                <TableRow>
                                    <TableHeader>#</TableHeader>
                                    <TableHeader>Nomor</TableHeader>
                                    <TableHeader>Tanggal</TableHeader>
                                    <TableHeader>Supplier</TableHeader>
                                    <TableHeader className="text-right">
                                        Barang
                                    </TableHeader>
                                    {isAdmin && (
                                        <TableHeader className="text-right">
                                            Perkiraan Total
                                        </TableHeader>
                                    )}
                                    <TableHeader>Dibuat oleh</TableHeader>
                                    <TableHeader>Status</TableHeader>
                                    <TableHeader className="w-px text-right">
                                        Aksi
                                    </TableHeader>
                                </TableRow>
                            </TableHead>
                            <TableBody>
                                {items.map((item, index) => {
                                    const open = isOpenStatus(item.status);

                                    return (
                                        <TableRow key={item.id}>
                                            <TableCell className="text-zinc-500 dark:text-zinc-400">
                                                {(meta.current_page - 1) *
                                                    meta.per_page +
                                                    index +
                                                    1}
                                            </TableCell>
                                            <TableCell
                                                className={
                                                    item.has_number
                                                        ? 'font-medium text-zinc-950 dark:text-white'
                                                        : 'italic text-zinc-500 dark:text-zinc-400'
                                                }
                                            >
                                                {item.number}
                                            </TableCell>
                                            <TableCell>
                                                {formatDate(item.order_date)}
                                            </TableCell>
                                            <TableCell>
                                                {item.supplier ?? '-'}
                                            </TableCell>
                                            <TableCell className="text-right">
                                                {item.items_count}
                                            </TableCell>
                                            {isAdmin && (
                                                <TableCell className="text-right">
                                                    {formatRupiah(
                                                        item.estimated_total,
                                                    )}
                                                </TableCell>
                                            )}
                                            <TableCell>{item.user}</TableCell>
                                            <TableCell>
                                                <span
                                                    className={`${badgeClass} ${statusClass[item.status]}`}
                                                >
                                                    {statuses[item.status]}
                                                </span>
                                            </TableCell>
                                            <TableCell className="w-px text-right align-middle">
                                                <Button
                                                    outline
                                                    href={route(
                                                        'purchase-orders.show',
                                                        item.id,
                                                    )}
                                                    className="size-9 shrink-0 cursor-pointer !p-0"
                                                    aria-label={`${open ? 'Buka' : 'Lihat'} ${item.number}`}
                                                    title={
                                                        open
                                                            ? 'Buka pemesanan'
                                                            : 'Lihat detail'
                                                    }
                                                >
                                                    {open ? (
                                                        <PencilSquareIcon
                                                            aria-hidden="true"
                                                            className="size-4"
                                                        />
                                                    ) : (
                                                        <EyeIcon
                                                            aria-hidden="true"
                                                            className="size-4"
                                                        />
                                                    )}
                                                </Button>
                                            </TableCell>
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>

                        <TablePagination meta={meta} pageHref={pageHref} />
                    </>
                )}
            </AdminLayout>

            <Dialog open={starting} onClose={closeStart}>
                <form onSubmit={submitStart}>
                    <DialogTitle>Buat Pemesanan</DialogTitle>
                    <DialogDescription>
                        Satu supplier hanya punya satu draft pemesanan. Bila
                        draft untuk supplier ini sudah ada, draft itu yang
                        dibuka.
                    </DialogDescription>
                    <DialogBody>
                        <label
                            htmlFor="start_supplier_id"
                            className="mb-2 block text-sm font-medium text-zinc-900 dark:text-zinc-100"
                        >
                            Supplier
                            <RequiredMark />
                        </label>
                        <SupplierSelect
                            id="start_supplier_id"
                            placeholder="Ketik nama supplier"
                            clearOnType
                            onChange={(id) => start.setData('supplier_id', id)}
                        />
                        <InputError
                            message={start.errors.supplier_id}
                            className="mt-2"
                        />
                    </DialogBody>
                    <DialogActions>
                        <Button plain type="button" onClick={closeStart}>
                            Batal
                        </Button>
                        <Button
                            type="submit"
                            className="cursor-pointer"
                            disabled={
                                start.processing ||
                                start.data.supplier_id === ''
                            }
                        >
                            Lanjutkan
                        </Button>
                    </DialogActions>
                </form>
            </Dialog>
        </>
    );
}
