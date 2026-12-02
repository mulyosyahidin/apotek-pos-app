import { Link, router } from '@inertiajs/react';
import {
    ExclamationTriangleIcon,
    MagnifyingGlassIcon,
} from '@heroicons/react/24/outline';
import { useState } from 'react';
import { Button } from '@/Components/Catalyst/button';
import { Input } from '@/Components/Catalyst/input';
import { Select } from '@/Components/Catalyst/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/Catalyst/table';
import { formatRupiah } from '@/utils.js';
import FilterCombobox from './FilterCombobox';
import ReportLayout from './ReportLayout';
import ReportPagination from './ReportPagination';

const number = new Intl.NumberFormat('id-ID');
const numberCell = 'text-right tabular-nums';
const typeLabels = { obat: 'Obat', bhp: 'BHP' };
const badge =
    'ml-2 inline-flex items-center rounded-md bg-zinc-100 px-1.5 py-0.5 text-xs font-medium text-zinc-600 ring-1 ring-inset ring-zinc-500/20 dark:bg-white/5 dark:text-zinc-400 dark:ring-white/10';

export default function ReportProducts({
    period,
    timeAsText,
    filters,
    totals,
    items,
    meta,
    productTypes,
    sorts,
    productGroups,
    customerTypes,
}) {
    const [search, setSearch] = useState(filters.search ?? '');
    // The query of this page besides the period (kept when it changes).
    const query = {
        type: filters.type,
        group: filters.group ?? undefined,
        customer_type: filters.customer_type ?? undefined,
        search: filters.search ?? undefined,
        sort: filters.sort,
        per_page: meta.per_page,
    };

    const show = (changes) =>
        router.get(
            route('reports.products', { ...period, ...query, ...changes }),
        );

    const groupOptions = [
        { id: '', name: 'Semua grup' },
        ...productGroups.map((group) => ({
            id: String(group.id),
            name: group.name,
        })),
    ];

    return (
        <ReportLayout
            period={period}
            routeName="reports.products"
            transactionFilters={query}
            exportFilters={{ ...query, per_page: undefined }}
        >
            <p className="mt-6 text-sm text-zinc-600 dark:text-zinc-400">
                {timeAsText} · {number.format(totals.rows)} produk · Omzet{' '}
                {formatRupiah(totals.sales)}
            </p>

            <form
                className="mt-4 flex flex-col gap-3"
                onSubmit={(event) => {
                    event.preventDefault();
                    show({ search: search.trim() || undefined });
                }}
            >
                <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
                    <label className="min-w-0 text-sm text-zinc-600 dark:text-zinc-300">
                        Jenis
                        <Select
                            className="mt-1"
                            value={filters.type}
                            onChange={(event) =>
                                show({ type: event.target.value })
                            }
                        >
                            {Object.entries(productTypes).map(
                                ([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ),
                            )}
                        </Select>
                    </label>
                    <label className="min-w-0 text-sm text-zinc-600 dark:text-zinc-300">
                        Tipe Pembeli
                        <Select
                            className="mt-1"
                            value={filters.customer_type ?? ''}
                            onChange={(event) =>
                                show({
                                    customer_type:
                                        event.target.value || undefined,
                                })
                            }
                        >
                            <option value="">Semua tipe</option>
                            {customerTypes.map((type) => (
                                <option key={type.id} value={type.id}>
                                    {type.name}
                                </option>
                            ))}
                        </Select>
                    </label>
                    <div className="col-span-2 min-w-0 sm:col-span-1">
                        <FilterCombobox
                            id="group-filter"
                            label="Grup Produk"
                            options={groupOptions}
                            value={filters.group ? String(filters.group) : ''}
                            onChange={(group) =>
                                show({ group: group || undefined })
                            }
                            placeholder="Ketik nama grup"
                            emptyText="Grup tidak ditemukan"
                        />
                    </div>
                    <label className="col-span-2 min-w-0 text-sm text-zinc-600 dark:text-zinc-300 sm:col-span-1">
                        Urutkan
                        <Select
                            className="mt-1"
                            value={filters.sort}
                            onChange={(event) =>
                                show({ sort: event.target.value })
                            }
                        >
                            {Object.entries(sorts).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </Select>
                    </label>
                </div>
                <div className="flex items-end gap-2 sm:gap-3">
                    <label className="w-20 shrink-0 text-sm text-zinc-600 dark:text-zinc-300 sm:w-24">
                        Per halaman
                        <Select
                            className="mt-1"
                            value={meta.per_page}
                            onChange={(event) =>
                                show({ per_page: event.target.value })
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
                    <label className="min-w-0 flex-1 text-sm text-zinc-600 dark:text-zinc-300">
                        Nama Produk
                        <Input
                            className="mt-1"
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Cari produk"
                            value={search}
                        />
                    </label>
                    <Button
                        type="submit"
                        aria-label="Cari"
                        className="h-10 shrink-0 cursor-pointer"
                    >
                        <MagnifyingGlassIcon className="h-5 w-5" />
                    </Button>
                </div>
            </form>

            {items.length > 0 ? (
                <>
                    <Table className="mt-8 [--gutter:theme(spacing.6)] lg:[--gutter:theme(spacing.10)]">
                        <TableHead>
                            <TableRow>
                                <TableHeader>#</TableHeader>
                                <TableHeader>Produk</TableHeader>
                                <TableHeader>Jenis</TableHeader>
                                <TableHeader className="text-right">
                                    Terjual
                                </TableHeader>
                                <TableHeader className="text-right">
                                    Transaksi
                                </TableHeader>
                                <TableHeader className="text-right">
                                    Omzet
                                </TableHeader>
                                <TableHeader className="text-right">
                                    Harga Rata-rata
                                </TableHeader>
                                <TableHeader className="text-right">
                                    Sisa Stok
                                </TableHeader>
                            </TableRow>
                        </TableHead>
                        <TableBody>
                            {items.map((item, index) => (
                                <TableRow key={`${item.id}-${item.unit}`}>
                                    <TableCell className="tabular-nums text-zinc-500">
                                        {(meta.current_page - 1) *
                                            meta.per_page +
                                            index +
                                            1}
                                    </TableCell>
                                    <TableCell className="min-w-48 whitespace-normal break-words">
                                        {item.id && !item.deleted ? (
                                            <Link
                                                href={route(
                                                    'products.show',
                                                    item.id,
                                                )}
                                                className="font-medium text-zinc-950 hover:underline dark:text-white"
                                            >
                                                {item.name}
                                            </Link>
                                        ) : (
                                            <span className="font-medium">
                                                {item.name}
                                            </span>
                                        )}
                                        {item.deleted && (
                                            <span className={badge}>
                                                Produk dihapus
                                            </span>
                                        )}
                                        {item.group && (
                                            <span className="block text-xs text-zinc-500 dark:text-zinc-400">
                                                {item.group}
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-zinc-500 dark:text-zinc-400">
                                        {typeLabels[item.type] ?? '—'}
                                    </TableCell>
                                    <TableCell className={numberCell}>
                                        {number.format(item.quantity)}{' '}
                                        {item.unit}
                                    </TableCell>
                                    <TableCell className={numberCell}>
                                        {number.format(item.transactions)}
                                    </TableCell>
                                    <TableCell
                                        className={`${numberCell} font-medium`}
                                    >
                                        {formatRupiah(item.sales)}
                                    </TableCell>
                                    <TableCell className={numberCell}>
                                        {formatRupiah(Math.round(item.average))}
                                    </TableCell>
                                    <TableCell className={numberCell}>
                                        {item.stock === null
                                            ? '—'
                                            : `${number.format(item.stock)} ${item.stock_unit ?? ''}`}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>

                    <ReportPagination
                        meta={meta}
                        href={(page) =>
                            route('reports.products', {
                                ...period,
                                ...query,
                                page,
                            })
                        }
                    />
                </>
            ) : (
                <div className="mt-10 border-l-4 border-yellow-400 bg-yellow-50 p-4 dark:bg-yellow-950/40">
                    <div className="flex">
                        <div className="flex-shrink-0">
                            <ExclamationTriangleIcon
                                aria-hidden="true"
                                className="h-5 w-5 text-yellow-400"
                            />
                        </div>
                        <p className="ml-3 text-sm text-yellow-700 dark:text-yellow-200">
                            Tidak ada produk terjual yang cocok dengan filter
                            pada periode ini.
                        </p>
                    </div>
                </div>
            )}
        </ReportLayout>
    );
}
