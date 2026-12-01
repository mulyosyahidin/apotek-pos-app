import { useState } from 'react';
import { Subheading } from '@/Components/Catalyst/heading';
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

function TopProducts({ products }) {
    const [selectedId, setSelectedId] = useState(undefined);
    const selected =
        products.find((product) => product.id === selectedId) ?? products[0];

    return (
        <section className="min-w-0 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <Subheading>10 Produk Terlaris</Subheading>
            <p className="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                Berdasarkan jumlah unit terjual
            </p>
            {selected ? (
                <>
                    <p
                        className="mt-4 break-words text-sm text-zinc-600 dark:text-zinc-300"
                        aria-live="polite"
                    >
                        {selected.name} ·{' '}
                        <strong>{formatRupiah(selected.sales)}</strong>
                    </p>
                    <ol className="mt-3 space-y-1">
                        {products.map((product) => {
                            const active = product.id === selected.id;
                            const quantity = number.format(product.quantity);
                            const detail = `${product.name}, ${quantity} unit, ${formatRupiah(product.sales)}`;

                            return (
                                <li key={product.id ?? 'unknown'}>
                                    <button
                                        type="button"
                                        title={detail}
                                        aria-label={detail}
                                        aria-pressed={active}
                                        onClick={() =>
                                            setSelectedId(product.id)
                                        }
                                        className="group w-full rounded-sm px-1 py-1 text-left text-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-teal-600"
                                    >
                                        <span className="mb-1 flex items-start justify-between gap-3 text-zinc-700 dark:text-zinc-300">
                                            <span className="min-w-0 break-words">
                                                {product.name}
                                            </span>
                                            <span className="shrink-0 tabular-nums">
                                                {quantity} unit
                                            </span>
                                        </span>
                                        <span
                                            aria-hidden="true"
                                            className="block h-2 rounded-full bg-zinc-100 dark:bg-zinc-800"
                                        >
                                            <span
                                                className={`block h-full rounded-full group-hover:bg-teal-600 dark:group-hover:bg-teal-400 ${active ? 'bg-teal-700 dark:bg-teal-400' : 'bg-teal-300 dark:bg-teal-700'}`}
                                                style={{
                                                    width: `${(product.quantity / products[0].quantity) * 100}%`,
                                                }}
                                            />
                                        </span>
                                    </button>
                                </li>
                            );
                        })}
                    </ol>
                </>
            ) : (
                <p className="mt-4 text-sm text-zinc-500 dark:text-zinc-400">
                    Belum ada produk terjual pada periode ini.
                </p>
            )}
        </section>
    );
}

export default function SalesCharts({ salesTrend, topProducts }) {
    return (
        <div className="mb-8 grid items-start gap-5 xl:grid-cols-[3fr_2fr]">
            <SalesTrend {...salesTrend} />
            <TopProducts products={topProducts} />
        </div>
    );
}
