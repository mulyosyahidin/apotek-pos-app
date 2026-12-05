import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Button } from '@/Components/Catalyst/button';
import { Heading } from '@/Components/Catalyst/heading';
import { Input } from '@/Components/Catalyst/input';
import { Select } from '@/Components/Catalyst/select';
import { Text } from '@/Components/Catalyst/text';
import {
    Pagination,
    PaginationNext,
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
    EyeIcon,
    MagnifyingGlassIcon,
    PencilSquareIcon,
} from '@heroicons/react/24/outline/index.js';
import { formatDate } from '@/utils.js';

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

// Not completed or cancelled yet: the receipt can still be worked on.
const isOpen = (item) => ['draft', 'waiting_approval'].includes(item.status);

export default function StockEventsIndex({
    items,
    meta,
    types,
    statuses,
    drafts,
    filters,
    success,
}) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [startDate, setStartDate] = useState(filters.start_date ?? '');
    const [endDate, setEndDate] = useState(filters.end_date ?? '');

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
                'stock-events.index',
                Object.fromEntries(
                    Object.entries(params).filter(([, value]) => value),
                ),
            ),
        );
    };

    const pageHref = (page) =>
        route('stock-events.index', {
            page,
            search: filters.search ?? undefined,
            status: filters.status ?? undefined,
            start_date: filters.start_date ?? undefined,
            end_date: filters.end_date ?? undefined,
        });

    const startEvent = (type) =>
        router.post(route('stock-events.store'), { type });

    return (
        <>
            <Head title="Penerimaan Barang" />

            <AdminLayout>
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <Heading>Penerimaan Barang</Heading>
                        <Text className="mt-1">
                            Stok bertambah saat penerimaan diselesaikan, bukan
                            saat draft disimpan.
                        </Text>
                    </div>
                    {Object.entries(types).map(([type, label]) => (
                        <Button
                            key={type}
                            className="cursor-pointer"
                            onClick={() => startEvent(type)}
                        >
                            {drafts[type] === 'waiting_approval'
                                ? `Buka ${label} (Menunggu Persetujuan)`
                                : drafts[type]
                                  ? `Lanjutkan Draft ${label}`
                                  : `Buat ${label}`}
                        </Button>
                    ))}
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
                            Cari penerimaan
                            <Input
                                className="mt-1"
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="Nomor, faktur, no. PO, supplier, produk, batch"
                                value={search}
                            />
                        </label>
                        <Button
                            type="submit"
                            aria-label="Cari penerimaan"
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
                                router.get(route('stock-events.index'))
                            }
                        >
                            Reset
                        </Button>
                    )}
                </form>

                {items.length === 0 ? (
                    <Text className="mt-10">
                        {hasFilters
                            ? 'Tidak ada penerimaan yang cocok dengan pencarian atau filter.'
                            : 'Belum ada penerimaan barang.'}
                    </Text>
                ) : (
                    <>
                        <Table className="mt-8 [--gutter:theme(spacing.6)] lg:[--gutter:theme(spacing.10)]">
                            <TableHead>
                                <TableRow>
                                    <TableHeader>#</TableHeader>
                                    <TableHeader>Nomor</TableHeader>
                                    <TableHeader>Tanggal</TableHeader>
                                    <TableHeader>Jenis</TableHeader>
                                    <TableHeader>Supplier</TableHeader>
                                    <TableHeader>No. Faktur</TableHeader>
                                    <TableHeader className="text-right">
                                        Barang
                                    </TableHeader>
                                    <TableHeader>Petugas</TableHeader>
                                    <TableHeader>Status</TableHeader>
                                    <TableHeader className="w-px text-right">
                                        Aksi
                                    </TableHeader>
                                </TableRow>
                            </TableHead>
                            <TableBody>
                                {items.map((item, index) => (
                                    <TableRow key={item.id}>
                                        <TableCell className="text-zinc-500 dark:text-zinc-400">
                                            {(meta.current_page - 1) *
                                                meta.per_page +
                                                index +
                                                1}
                                        </TableCell>
                                        <TableCell className="font-medium">
                                            {item.number}
                                        </TableCell>
                                        <TableCell>
                                            {formatDate(item.event_date)}
                                        </TableCell>
                                        <TableCell>
                                            {types[item.type] ?? item.type}
                                        </TableCell>
                                        <TableCell>
                                            {item.supplier?.name ?? '-'}
                                            {item.purchase_order && (
                                                <p className="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                                    PO{' '}
                                                    {item.purchase_order
                                                        .number ??
                                                        `#${item.purchase_order.id}`}
                                                </p>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            {item.reference_number ?? '-'}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            {item.items_count}
                                        </TableCell>
                                        <TableCell>{item.user?.name}</TableCell>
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
                                                    'stock-events.show',
                                                    item.id,
                                                )}
                                                className="size-9 shrink-0 cursor-pointer !p-0"
                                                aria-label={`${isOpen(item) ? 'Edit' : 'Lihat'} ${item.number}`}
                                                title={
                                                    isOpen(item)
                                                        ? 'Buka penerimaan'
                                                        : 'Lihat detail'
                                                }
                                            >
                                                {isOpen(item) ? (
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
                                ))}
                            </TableBody>
                        </Table>

                        {meta.total_pages > 1 && (
                            <Pagination className="mt-6">
                                <PaginationPrevious
                                    href={
                                        meta.current_page > 1
                                            ? pageHref(meta.current_page - 1)
                                            : null
                                    }
                                />
                                <PaginationNext
                                    href={
                                        meta.current_page < meta.total_pages
                                            ? pageHref(meta.current_page + 1)
                                            : null
                                    }
                                />
                            </Pagination>
                        )}
                    </>
                )}
            </AdminLayout>
        </>
    );
}
