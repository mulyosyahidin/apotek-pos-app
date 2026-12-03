import { router } from '@inertiajs/react';
import {
    ExclamationTriangleIcon,
    EyeIcon,
    MagnifyingGlassIcon,
} from '@heroicons/react/24/outline';
import { useState } from 'react';
import ReportLayout from './ReportLayout';
import { Button } from '@/Components/Catalyst/button';
import {
    formatRupiah,
    formatDateWithTime,
    transactionPaymentType,
} from '@/utils.js';
import { Input } from '@/Components/Catalyst/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/Catalyst/table';
import {
    Pagination,
    PaginationList,
    PaginationNext,
    PaginationPage,
    PaginationPrevious,
} from '@/Components/Catalyst/pagination';

export default function ReportTransactions({
    period,
    timeAsText,
    searchQuery,
    summary,
    items,
    meta,
}) {
    const [search, setSearch] = useState(searchQuery ?? '');
    const {
        current_page: currentPage,
        total_pages: totalPages,
        per_page: perPage,
    } = meta;
    const queryParams = { ...period, search: searchQuery, per_page: perPage };

    const performSearch = (event) => {
        event.preventDefault();
        router.get(
            route('reports.transactions', {
                ...queryParams,
                search: search || undefined,
            }),
        );
    };

    const paginationPages = [];

    for (
        let page = Math.max(1, currentPage - 3);
        page <= Math.min(totalPages, currentPage + 3);
        page++
    ) {
        paginationPages.push({
            page: page - 1,
            isCurrent: currentPage === page,
        });
    }

    const paginationHref = (page) =>
        route('reports.transactions', { ...queryParams, page });

    return (
        <ReportLayout
            period={period}
            routeName="reports.transactions"
            transactionFilters={{ search: searchQuery, per_page: perPage }}
            exportFilters={{ search: searchQuery }}
        >
            <p className="mt-6 text-sm text-zinc-600 dark:text-zinc-400">
                {timeAsText} ·{' '}
                {new Intl.NumberFormat('id-ID').format(summary.transactions)}{' '}
                transaksi · Total {formatRupiah(summary.sales)}
                {searchQuery && ' (sesuai pencarian)'}
            </p>

            <form
                onSubmit={performSearch}
                className="mt-4 flex items-center gap-2"
            >
                <select
                    aria-label="Transaksi per halaman"
                    value={perPage}
                    onChange={(event) =>
                        router.get(
                            route('reports.transactions', {
                                ...queryParams,
                                per_page: event.target.value,
                            }),
                        )
                    }
                    className="h-10 w-20 rounded-md border border-gray-300 bg-white p-2 text-gray-900 dark:border-white/10 dark:bg-white/5 dark:text-white dark:*:bg-zinc-800 dark:*:text-white"
                >
                    {[...new Set([10, 25, 50, 100, perPage])]
                        .sort((a, b) => a - b)
                        .map((size) => (
                            <option key={size} value={size}>
                                {size}
                            </option>
                        ))}
                </select>
                <Input
                    aria-label="Cari penjualan"
                    onChange={(event) => setSearch(event.target.value)}
                    placeholder="Cari nama, telepon, atau no. nota"
                    value={search}
                />
                <Button
                    type="submit"
                    aria-label="Cari"
                    className="h-10 cursor-pointer"
                >
                    <MagnifyingGlassIcon className="h-5 w-5" />
                </Button>
            </form>

            {items.length > 0 && (
                <>
                    <Table className="mt-8 [--gutter:theme(spacing.6)] lg:[--gutter:theme(spacing.10)]">
                        <TableHead>
                            <TableRow>
                                <TableHeader>#</TableHeader>
                                <TableHeader>Customer</TableHeader>
                                <TableHeader>Tipe Pembeli</TableHeader>
                                <TableHeader>Total</TableHeader>
                                <TableHeader>Tanggal</TableHeader>
                                <TableHeader>Kasir</TableHeader>
                                <TableHeader>Metode Bayar</TableHeader>
                                <TableHeader>Status Bayar</TableHeader>
                                <TableHeader></TableHeader>
                            </TableRow>
                        </TableHead>
                        <TableBody>
                            {items.map((item, index) => {
                                const itemsPerPage = meta.per_page;
                                const startIndex =
                                    (meta.current_page - 1) * itemsPerPage;

                                return (
                                    <TableRow key={item.id}>
                                        <TableCell>
                                            {startIndex + index + 1}
                                        </TableCell>
                                        <TableCell className="text-zinc-500 dark:text-zinc-400">
                                            {item.customer_name}
                                        </TableCell>
                                        <TableCell className="text-zinc-500 dark:text-zinc-400">
                                            {item.customer_type_name || '—'}
                                        </TableCell>
                                        <TableCell className="text-zinc-500 dark:text-zinc-400">
                                            {formatRupiah(item.total_price)}
                                        </TableCell>
                                        <TableCell className="text-zinc-500 dark:text-zinc-400">
                                            {formatDateWithTime(item.date)}
                                        </TableCell>
                                        <TableCell className="text-zinc-500 dark:text-zinc-400">
                                            {item.cashier.name}
                                        </TableCell>
                                        <TableCell className="text-zinc-500 dark:text-zinc-400">
                                            {item.payment_method_name || '—'}
                                        </TableCell>
                                        <TableCell className="text-zinc-500 dark:text-zinc-400">
                                            {transactionPaymentType(
                                                item.payment_type,
                                            )}
                                        </TableCell>
                                        <TableCell className="flex justify-end gap-1">
                                            <Button
                                                outline={true}
                                                href={route('reports.show', {
                                                    transaction: item.id,
                                                    ...queryParams,
                                                    page: meta.current_page,
                                                })}
                                                size="small"
                                                className="cursor-pointer"
                                            >
                                                <EyeIcon />
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                );
                            })}
                        </TableBody>
                    </Table>

                    {meta.total_items > meta.per_page && (
                        <Pagination className="mt-6">
                            <PaginationPrevious
                                href={
                                    meta.current_page > 1
                                        ? paginationHref(meta.current_page - 1)
                                        : null
                                }
                            />
                            <PaginationList>
                                {paginationPages.map(({ page, isCurrent }) => (
                                    <PaginationPage
                                        key={page}
                                        href={paginationHref(page + 1)}
                                        current={isCurrent}
                                    >
                                        {page + 1}
                                    </PaginationPage>
                                ))}
                            </PaginationList>
                            <PaginationNext
                                href={
                                    meta.current_page < meta.total_pages
                                        ? paginationHref(meta.current_page + 1)
                                        : null
                                }
                            />
                        </Pagination>
                    )}
                </>
            )}

            {items.length === 0 && (
                <div className="mt-10 border-l-4 border-yellow-400 bg-yellow-50 p-4 dark:bg-yellow-950/40">
                    <div className="flex">
                        <div className="flex-shrink-0">
                            <ExclamationTriangleIcon
                                aria-hidden="true"
                                className="h-5 w-5 text-yellow-400"
                            />
                        </div>
                        <div className="ml-3">
                            <p className="text-sm text-yellow-700 dark:text-yellow-200">
                                <strong>Belum ada data.</strong>
                                <br />
                                Belum ada data penjualan sampai saat ini.
                            </p>
                        </div>
                    </div>
                </div>
            )}
        </ReportLayout>
    );
}
