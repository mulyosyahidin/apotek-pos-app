import { useEffect, useState } from 'react';
import { Button } from '@/Components/Catalyst/button';
import {
    Dialog,
    DialogActions,
    DialogBody,
    DialogDescription,
    DialogTitle,
} from '@/Components/Catalyst/dialog';
import { Subheading } from '@/Components/Catalyst/heading';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/Catalyst/table';
import { formatRupiah } from '@/utils.js';

const number = new Intl.NumberFormat('id-ID');
const compactNumber = new Intl.NumberFormat('id-ID', {
    notation: 'compact',
    maximumFractionDigits: 1,
});

const periodLabels = {
    hour: 'jam',
    day: 'hari',
    month: 'bulan',
};
const shortDate = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
});
const fullDate = new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
});
const month = new Intl.DateTimeFormat('id-ID', {
    month: 'short',
    year: 'numeric',
});

function periodLabel(period, interval, short = false) {
    if (interval === 'hour') {
        return period.slice(11, 16);
    }

    if (interval === 'month') {
        return month.format(new Date(period));
    }

    return (short ? shortDate : fullDate).format(new Date(period));
}

function SalesTrend({ interval, points }) {
    const [selectedPeriod, setSelectedPeriod] = useState(null);
    const peak = points.reduce(
        (highest, point) => (point.sales > highest.sales ? point : highest),
        points[0],
    );
    const selected =
        points.find((point) => point.period === selectedPeriod) ?? peak;

    return (
        <section className="min-w-0 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <Subheading>Tren Penjualan</Subheading>
            <p className="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                Omzet (Rp) per {periodLabels[interval]}
            </p>
            {selected ? (
                <>
                    <p
                        className="mt-4 text-sm text-zinc-600 dark:text-zinc-300"
                        aria-live="polite"
                    >
                        {periodLabel(selected.period, interval)} ·{' '}
                        <strong>{formatRupiah(selected.sales)}</strong> ·{' '}
                        {number.format(selected.transactions)} transaksi
                    </p>
                    <div className="mt-4 flex gap-2">
                        <div
                            aria-hidden="true"
                            className="relative h-36 w-12 shrink-0 text-right text-xs text-zinc-500 dark:text-zinc-400"
                        >
                            <span className="absolute right-0 top-0">
                                {compactNumber.format(peak.sales)}
                            </span>
                            <span className="absolute right-0 top-1/2 -translate-y-1/2">
                                {compactNumber.format(peak.sales / 2)}
                            </span>
                            <span className="absolute bottom-0 right-0">0</span>
                        </div>
                        <div className="min-w-0 flex-1 overflow-x-auto pb-2">
                            <div
                                className="relative grid"
                                style={{
                                    gridTemplateColumns: `repeat(${points.length}, minmax(${interval === 'hour' ? 1.15 : 3.75}rem, 1fr))`,
                                }}
                            >
                                <div
                                    aria-hidden="true"
                                    className="pointer-events-none absolute inset-x-0 top-0 col-span-full h-36 border-y border-zinc-200 dark:border-zinc-700"
                                >
                                    <div className="absolute inset-x-0 top-1/2 border-t border-dashed border-zinc-200 dark:border-zinc-700" />
                                </div>
                                {points.map((point, index) => {
                                    const label = periodLabel(
                                        point.period,
                                        interval,
                                        true,
                                    );
                                    const active =
                                        point.period === selected.period;
                                    const detail = `${periodLabel(point.period, interval)}, ${formatRupiah(point.sales)}, ${number.format(point.transactions)} transaksi`;

                                    return (
                                        <button
                                            key={point.period}
                                            type="button"
                                            title={detail}
                                            aria-label={detail}
                                            aria-pressed={active}
                                            onClick={() =>
                                                setSelectedPeriod(point.period)
                                            }
                                            className="group relative min-w-0 rounded-sm px-1 text-xs text-zinc-500 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-teal-600 dark:text-zinc-400"
                                        >
                                            <span
                                                aria-hidden="true"
                                                className="flex h-36 items-end justify-center"
                                            >
                                                <span
                                                    className={`w-full max-w-10 rounded-t-sm group-hover:bg-teal-600 dark:group-hover:bg-teal-400 ${active ? 'bg-teal-700 dark:bg-teal-400' : 'bg-teal-300 dark:bg-teal-700'}`}
                                                    style={{
                                                        height: `${peak.sales > 0 ? (point.sales / peak.sales) * 100 : 0}%`,
                                                    }}
                                                />
                                            </span>
                                            <span
                                                aria-hidden="true"
                                                className="flex min-h-10 items-start justify-center pt-2"
                                            >
                                                {interval === 'hour'
                                                    ? index % 3 === 0 &&
                                                      label.slice(0, 2)
                                                    : label}
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                    </div>
                </>
            ) : (
                <p className="mt-4 text-sm text-zinc-500 dark:text-zinc-400">
                    Belum ada penjualan pada periode ini.
                </p>
            )}
        </section>
    );
}

const sortOptions = [
    { value: 'quantity', label: 'Unit' },
    { value: 'sales', label: 'Penjualan' },
];

const sortDescriptions = {
    quantity: 'Berdasarkan jumlah terjual',
    sales: 'Berdasarkan total penjualan',
};

// A product sold in two units over time has a row per unit.
const productKey = (product) => `${product.id ?? 'unknown'}-${product.unit}`;

const soldText = (product) =>
    `${number.format(product.quantity)} ${product.unit ?? 'unit'}`;

// The product group tells apart products with the same name.
function ProductName({ product }) {
    return (
        <>
            {product.name}
            {product.group && (
                <span className="block text-xs text-zinc-500 dark:text-zinc-400">
                    {product.group}
                </span>
            )}
        </>
    );
}

// How best sellers are ranked: units sold (default) or sales total.
function SortToggle({ value, onChange }) {
    return (
        <div
            role="group"
            aria-label="Urutkan produk terlaris"
            className="inline-flex shrink-0 rounded-lg bg-zinc-100 p-0.5 text-sm dark:bg-zinc-800"
        >
            {sortOptions.map((option) => (
                <button
                    key={option.value}
                    type="button"
                    aria-pressed={value === option.value}
                    onClick={() => onChange(option.value)}
                    className={`rounded-md px-2.5 py-1 font-medium focus-visible:outline focus-visible:outline-2 focus-visible:outline-teal-600 ${value === option.value ? 'bg-white text-zinc-900 shadow-sm dark:bg-zinc-700 dark:text-white' : 'text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-200'}`}
                >
                    {option.label}
                </button>
            ))}
        </div>
    );
}

// Every product sold in the period, best sellers first, a page at a time.
function TopProductsDialog({ open, onClose, period, sort, onSortChange }) {
    const [page, setPage] = useState(1);
    const [result, setResult] = useState(null);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        if (!open) {
            return;
        }

        const controller = new AbortController();
        const params = Object.fromEntries(
            Object.entries({
                time: period.time,
                start_date: period.start_date,
                end_date: period.end_date,
                sort,
                page,
            }).filter(([, value]) => value),
        );

        fetch(route('reports.top-products', params), {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        })
            .then((response) => {
                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }

                return response.json();
            })
            .then((data) => {
                setResult({ ...data, sort });
                setFailed(false);
            })
            .catch((error) => {
                if (error.name !== 'AbortError') {
                    setFailed(true);
                }
            });

        return () => controller.abort();
    }, [open, page, sort, period.time, period.start_date, period.end_date]);

    const close = () => {
        onClose();
        setPage(1);
        setResult(null);
        setFailed(false);
    };

    const changeSort = (value) => {
        onSortChange(value);
        setPage(1);
    };

    const meta = result?.meta;
    // The page shown is still loading (first open, another page or sort).
    const loading =
        !failed &&
        (!meta || meta.current_page !== page || result.sort !== sort);

    return (
        <Dialog open={open} onClose={close} size="2xl">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <DialogTitle>Produk Terlaris</DialogTitle>
                <SortToggle value={sort} onChange={changeSort} />
            </div>
            <DialogDescription>
                Semua produk terjual pada periode ini. {sortDescriptions[sort]}.
            </DialogDescription>
            <DialogBody>
                {failed ? (
                    <p className="text-sm text-red-600 dark:text-red-400">
                        Gagal memuat data. Coba lagi.
                    </p>
                ) : !result ? (
                    <p className="text-sm text-zinc-500 dark:text-zinc-400">
                        Memuat...
                    </p>
                ) : (
                    <div
                        className={loading ? 'opacity-50' : undefined}
                        aria-busy={loading}
                    >
                        <Table dense>
                            <TableHead>
                                <TableRow>
                                    <TableHeader className="w-12">
                                        #
                                    </TableHeader>
                                    <TableHeader>Produk</TableHeader>
                                    <TableHeader className="text-right">
                                        Terjual
                                    </TableHeader>
                                    <TableHeader className="text-right">
                                        Penjualan
                                    </TableHeader>
                                </TableRow>
                            </TableHead>
                            <TableBody>
                                {result.items.map((product) => (
                                    <TableRow key={product.rank}>
                                        <TableCell className="tabular-nums text-zinc-500">
                                            {product.rank}
                                        </TableCell>
                                        <TableCell className="whitespace-normal break-words">
                                            <ProductName product={product} />
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {soldText(product)}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {formatRupiah(product.sales)}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </DialogBody>
            <DialogActions className="!justify-between">
                {meta && meta.total_pages > 1 ? (
                    <div className="flex items-center gap-2">
                        <Button
                            plain
                            className="cursor-pointer"
                            disabled={page <= 1}
                            onClick={() => setPage(page - 1)}
                        >
                            Sebelumnya
                        </Button>
                        <span className="text-sm tabular-nums text-zinc-500 dark:text-zinc-400">
                            {page} / {meta.total_pages}
                        </span>
                        <Button
                            plain
                            className="cursor-pointer"
                            disabled={page >= meta.total_pages}
                            onClick={() => setPage(page + 1)}
                        >
                            Berikutnya
                        </Button>
                    </div>
                ) : (
                    <span />
                )}
                <Button className="cursor-pointer" onClick={close}>
                    Tutup
                </Button>
            </DialogActions>
        </Dialog>
    );
}

function TopProducts({ byQuantity, bySales, total, period }) {
    const [showAll, setShowAll] = useState(false);
    const [sort, setSort] = useState('quantity');
    const [selectedKey, setSelectedKey] = useState(undefined);
    const bySalesTotal = sort === 'sales';
    const products = bySalesTotal ? bySales : byQuantity;
    const selected =
        products.find((product) => productKey(product) === selectedKey) ??
        products[0];
    // The value the list is ranked by (bar length and right-hand figure).
    const metric = (product) =>
        bySalesTotal ? product.sales : product.quantity;

    return (
        <section className="min-w-0 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <Subheading>Produk Terlaris</Subheading>
                <SortToggle value={sort} onChange={setSort} />
            </div>
            <p className="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                {sortDescriptions[sort]}
            </p>
            {selected ? (
                <>
                    <p
                        className="mt-4 break-words text-sm text-zinc-600 dark:text-zinc-300"
                        aria-live="polite"
                    >
                        {selected.name} ·{' '}
                        <strong>
                            {bySalesTotal
                                ? soldText(selected)
                                : formatRupiah(selected.sales)}
                        </strong>
                    </p>
                    <ol className="mt-3 space-y-1">
                        {products.map((product) => {
                            const key = productKey(product);
                            const active = key === productKey(selected);
                            const detail = `${product.name}${product.group ? ` (${product.group})` : ''}, ${soldText(product)}, ${formatRupiah(product.sales)}`;

                            return (
                                <li key={key}>
                                    <button
                                        type="button"
                                        title={detail}
                                        aria-label={detail}
                                        aria-pressed={active}
                                        onClick={() => setSelectedKey(key)}
                                        className="group w-full rounded-sm px-1 py-1 text-left text-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-teal-600"
                                    >
                                        <span className="mb-1 flex items-start justify-between gap-3 text-zinc-700 dark:text-zinc-300">
                                            <span className="min-w-0 break-words">
                                                <ProductName
                                                    product={product}
                                                />
                                            </span>
                                            <span className="shrink-0 tabular-nums">
                                                {bySalesTotal
                                                    ? formatRupiah(
                                                          product.sales,
                                                      )
                                                    : soldText(product)}
                                            </span>
                                        </span>
                                        <span
                                            aria-hidden="true"
                                            className="block h-2 rounded-full bg-zinc-100 dark:bg-zinc-800"
                                        >
                                            <span
                                                className={`block h-full rounded-full group-hover:bg-teal-600 dark:group-hover:bg-teal-400 ${active ? 'bg-teal-700 dark:bg-teal-400' : 'bg-teal-300 dark:bg-teal-700'}`}
                                                style={{
                                                    width: `${metric(products[0]) > 0 ? (metric(product) / metric(products[0])) * 100 : 0}%`,
                                                }}
                                            />
                                        </span>
                                    </button>
                                </li>
                            );
                        })}
                    </ol>
                    {total > products.length && (
                        <div className="mt-3 flex justify-end">
                            <Button
                                plain
                                className="cursor-pointer"
                                onClick={() => setShowAll(true)}
                            >
                                Selengkapnya
                            </Button>
                        </div>
                    )}
                </>
            ) : (
                <p className="mt-4 text-sm text-zinc-500 dark:text-zinc-400">
                    Belum ada produk terjual pada periode ini.
                </p>
            )}
            <TopProductsDialog
                open={showAll}
                onClose={() => setShowAll(false)}
                period={period}
                sort={sort}
                onSortChange={setSort}
            />
        </section>
    );
}

export default function SalesCharts({
    salesTrend,
    topProducts,
    topProductsBySales,
    topProductsTotal,
    period,
}) {
    return (
        <div className="mb-8 grid items-start gap-5 xl:grid-cols-[3fr_2fr]">
            <SalesTrend {...salesTrend} />
            <TopProducts
                byQuantity={topProducts}
                bySales={topProductsBySales}
                total={topProductsTotal}
                period={period}
            />
        </div>
    );
}
