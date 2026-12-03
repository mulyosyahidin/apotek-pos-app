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
import { formatDate, formatRupiah } from '@/utils.js';
import { badgeClass, statusClass } from './status.js';

// Not completed or cancelled yet: the stock out can still be worked on.
const isOpen = (item) => ['draft', 'waiting_approval'].includes(item.status);

export default function StockOutsIndex({
    items,
    meta,
    isAdmin,
    statuses,
    reasons,
    openStatus,
    filters,
    success,
}) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [startDate, setStartDate] = useState(filters.start_date ?? '');
    const [endDate, setEndDate] = useState(filters.end_date ?? '');

    const hasFilters = Boolean(
        filters.search ||
        filters.status ||
        filters.reason ||
        filters.start_date ||
        filters.end_date,
    );

    // Any filter left empty is dropped from the URL.
    const query = (overrides = {}) =>
        Object.fromEntries(
            Object.entries({
                search: filters.search,
                status: filters.status,
                reason: filters.reason,
                start_date: filters.start_date,
                end_date: filters.end_date,
                ...overrides,
            }).filter(([, value]) => value),
        );

    const performSearch = (overrides = {}) =>
        router.get(
            route(
                'stock-outs.index',
                query({
                    search,
                    start_date: startDate,
                    end_date: endDate,
                    ...overrides,
                }),
            ),
        );

    const pageHref = (page) => route('stock-outs.index', query({ page }));

    return (
        <>
            <Head title="Barang Keluar" />

            <AdminLayout>
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <Heading>Barang Keluar</Heading>
                        <Text className="mt-1">
                            Pengurangan stok selain penjualan: pemusnahan,
                            rusak, hilang, atau pemakaian internal. Stok
                            berkurang saat admin menyelesaikannya.
                        </Text>
                    </div>
                    <Button
                        className="cursor-pointer"
                        onClick={() => router.post(route('stock-outs.store'))}
                    >
                        {openStatus === 'waiting_approval'
                            ? 'Buka Barang Keluar (Menunggu Persetujuan)'
                            : openStatus
                              ? 'Lanjutkan Draft Barang Keluar'
                              : 'Buat Barang Keluar'}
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
                            Cari barang keluar
                            <Input
                                className="mt-1"
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="Nomor, catatan, petugas, produk, batch"
                                value={search}
                            />
                        </label>
                        <Button
                            type="submit"
                            aria-label="Cari barang keluar"
                            className="cursor-pointer"
                        >
                            <MagnifyingGlassIcon className="size-5" />
                        </Button>
                    </div>
                    <label className="text-sm text-zinc-600 dark:text-zinc-300">
                        Alasan
                        <Select
                            className="mt-1"
                            value={filters.reason ?? ''}
                            onChange={(event) =>
                                performSearch({ reason: event.target.value })
                            }
                        >
                            <option value="">Semua alasan</option>
                            {Object.entries(reasons).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </Select>
                    </label>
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
                                router.get(route('stock-outs.index'))
                            }
                        >
                            Reset
                        </Button>
                    )}
                </form>

                {items.length === 0 ? (
                    <Text className="mt-10">
                        {hasFilters
                            ? 'Tidak ada barang keluar yang cocok dengan pencarian atau filter.'
                            : 'Belum ada barang keluar.'}
                    </Text>
                ) : (
                    <>
                        <Table className="mt-8 [--gutter:theme(spacing.6)] lg:[--gutter:theme(spacing.10)]">
                            <TableHead>
                                <TableRow>
                                    <TableHeader>#</TableHeader>
                                    <TableHeader>Nomor</TableHeader>
                                    <TableHeader>Tanggal</TableHeader>
                                    <TableHeader>Alasan</TableHeader>
                                    <TableHeader className="text-right">
                                        Batch
                                    </TableHeader>
                                    <TableHeader className="text-right">
                                        Jumlah
                                    </TableHeader>
                                    {isAdmin && (
                                        <TableHeader className="text-right">
                                            Nilai Kerugian
                                        </TableHeader>
                                    )}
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
                                            {item.reason
                                                ? reasons[item.reason]
                                                : '-'}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            {item.items_count}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            {item.quantity}
                                        </TableCell>
                                        {isAdmin && (
                                            <TableCell className="text-right">
                                                {formatRupiah(item.loss_value)}
                                            </TableCell>
                                        )}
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
                                                    'stock-outs.show',
                                                    item.id,
                                                )}
                                                className="size-9 shrink-0 cursor-pointer !p-0"
                                                aria-label={`${isOpen(item) ? 'Buka' : 'Lihat'} ${item.number}`}
                                                title={
                                                    isOpen(item)
                                                        ? 'Buka barang keluar'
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
