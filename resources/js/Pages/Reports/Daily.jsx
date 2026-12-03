import { Link } from '@inertiajs/react';
import { useState } from 'react';
import { ExclamationTriangleIcon } from '@heroicons/react/24/outline';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/Catalyst/table';
import { formatRupiah } from '@/utils.js';
import ReportLayout from './ReportLayout';
import ReportPagination from './ReportPagination';

const number = new Intl.NumberFormat('id-ID');
const dayFormat = new Intl.DateTimeFormat('id-ID', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});

// "2026-12-02" as a local date (new Date('2026-12-02') would be UTC midnight).
function dayLabel(date) {
    const [year, month, day] = date.split('-').map(Number);

    return dayFormat.format(new Date(year, month - 1, day));
}

const numberCell = 'text-right tabular-nums';

// The extra columns: sales per customer type or per payment method.
const breakdowns = [
    { key: 'types', label: 'Tipe Pembeli' },
    { key: 'methods', label: 'Metode Bayar' },
];

export default function ReportDaily({
    period,
    timeAsText,
    types,
    methods,
    rows,
    totals,
    meta,
}) {
    const [breakdown, setBreakdown] = useState('types');
    const groups = breakdown === 'methods' ? methods : types;

    return (
        <ReportLayout period={period} routeName="reports.daily">
            <p className="mt-6 text-sm text-zinc-600 dark:text-zinc-400">
                {timeAsText} · {number.format(meta.total_items)} hari ·{' '}
                {number.format(totals.transactions)} transaksi · Omzet{' '}
                {formatRupiah(totals.sales)}
            </p>

            {rows.length > 0 && (
                <div
                    role="group"
                    aria-label="Rincian omzet per"
                    className="mt-4 flex flex-wrap items-center gap-2 text-sm"
                >
                    <span className="text-zinc-500 dark:text-zinc-400">
                        Rincian omzet per:
                    </span>
                    {breakdowns.map((item) => (
                        <button
                            key={item.key}
                            type="button"
                            aria-pressed={breakdown === item.key}
                            onClick={() => setBreakdown(item.key)}
                            className={`cursor-pointer rounded-md px-2.5 py-1 font-medium ring-1 ring-inset ${
                                breakdown === item.key
                                    ? 'bg-zinc-900 text-white ring-zinc-900 dark:bg-white dark:text-zinc-900 dark:ring-white'
                                    : 'text-zinc-700 ring-zinc-300 hover:bg-zinc-50 dark:text-zinc-300 dark:ring-white/15 dark:hover:bg-white/5'
                            }`}
                        >
                            {item.label}
                        </button>
                    ))}
                </div>
            )}

            {rows.length > 0 ? (
                <>
                    <Table className="mt-6 [--gutter:theme(spacing.6)] lg:[--gutter:theme(spacing.10)]">
                        <TableHead>
                            <TableRow>
                                <TableHeader>Tanggal</TableHeader>
                                <TableHeader className="text-right">
                                    Transaksi
                                </TableHeader>
                                <TableHeader className="text-right">
                                    Unit
                                </TableHeader>
                                <TableHeader className="text-right">
                                    Omzet
                                </TableHeader>
                                <TableHeader className="text-right">
                                    Rata-rata
                                </TableHeader>
                                {groups.map((group) => (
                                    <TableHeader
                                        key={group.id}
                                        className="text-right"
                                    >
                                        {group.name}
                                    </TableHeader>
                                ))}
                            </TableRow>
                        </TableHead>
                        <TableBody>
                            {rows.map((row) => {
                                const empty = row.transactions === 0;

                                return (
                                    <TableRow
                                        key={row.date}
                                        className={
                                            empty
                                                ? 'text-zinc-400 dark:text-zinc-500'
                                                : undefined
                                        }
                                    >
                                        <TableCell>
                                            {empty ? (
                                                dayLabel(row.date)
                                            ) : (
                                                <Link
                                                    href={route(
                                                        'reports.transactions',
                                                        {
                                                            time: '6',
                                                            start_date:
                                                                row.date,
                                                            end_date: row.date,
                                                        },
                                                    )}
                                                    title="Lihat transaksi tanggal ini"
                                                    className="font-medium text-zinc-950 hover:underline dark:text-white"
                                                >
                                                    {dayLabel(row.date)}
                                                </Link>
                                            )}
                                        </TableCell>
                                        <TableCell className={numberCell}>
                                            {number.format(row.transactions)}
                                        </TableCell>
                                        <TableCell className={numberCell}>
                                            {number.format(row.units)}
                                        </TableCell>
                                        <TableCell
                                            className={`${numberCell} font-medium`}
                                        >
                                            {formatRupiah(row.sales)}
                                        </TableCell>
                                        <TableCell className={numberCell}>
                                            {formatRupiah(
                                                Math.round(row.average),
                                            )}
                                        </TableCell>
                                        {groups.map((group) => (
                                            <TableCell
                                                key={group.id}
                                                className={numberCell}
                                            >
                                                {formatRupiah(
                                                    row[breakdown][group.id] ??
                                                        0,
                                                )}
                                            </TableCell>
                                        ))}
                                    </TableRow>
                                );
                            })}
                            <TableRow className="font-semibold">
                                <TableCell>
                                    Total periode
                                    {meta.total_pages > 1 && (
                                        <span className="block text-xs font-normal text-zinc-500 dark:text-zinc-400">
                                            semua halaman
                                        </span>
                                    )}
                                </TableCell>
                                <TableCell className={numberCell}>
                                    {number.format(totals.transactions)}
                                </TableCell>
                                <TableCell className={numberCell}>
                                    {number.format(totals.units)}
                                </TableCell>
                                <TableCell className={numberCell}>
                                    {formatRupiah(totals.sales)}
                                </TableCell>
                                <TableCell className={numberCell}>
                                    {formatRupiah(Math.round(totals.average))}
                                </TableCell>
                                {groups.map((group) => (
                                    <TableCell
                                        key={group.id}
                                        className={numberCell}
                                    >
                                        {formatRupiah(
                                            totals[breakdown][group.id] ?? 0,
                                        )}
                                    </TableCell>
                                ))}
                            </TableRow>
                        </TableBody>
                    </Table>

                    <ReportPagination
                        meta={meta}
                        href={(page) =>
                            route('reports.daily', { ...period, page })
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
                            Belum ada penjualan pada periode ini.
                        </p>
                    </div>
                </div>
            )}
        </ReportLayout>
    );
}
