import { Link } from '@inertiajs/react';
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

export default function ReportDaily({
    period,
    timeAsText,
    types,
    rows,
    totals,
    meta,
}) {
    return (
        <ReportLayout period={period} routeName="reports.daily">
            <p className="mt-6 text-sm text-zinc-600 dark:text-zinc-400">
                {timeAsText} · {number.format(meta.total_items)} hari ·{' '}
                {number.format(totals.transactions)} transaksi · Omzet{' '}
                {formatRupiah(totals.sales)}
            </p>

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
                                {types.map((type) => (
                                    <TableHeader
                                        key={type.id}
                                        className="text-right"
                                    >
                                        {type.name}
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
                                        {types.map((type) => (
                                            <TableCell
                                                key={type.id}
                                                className={numberCell}
                                            >
                                                {formatRupiah(
                                                    row.types[type.id] ?? 0,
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
                                {types.map((type) => (
                                    <TableCell
                                        key={type.id}
                                        className={numberCell}
                                    >
                                        {formatRupiah(
                                            totals.types[type.id] ?? 0,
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
