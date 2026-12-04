import { formatRupiah } from '@/utils.js';
import { useEffect, useState } from 'react';
import ReportLayout from './ReportLayout';
import SalesCharts from './SalesCharts';

const number = new Intl.NumberFormat('id-ID');
const percent = new Intl.NumberFormat('id-ID', {
    style: 'percent',
    maximumFractionDigits: 1,
});

const cards = [
    { key: 'sales', label: 'Omzet', format: (value) => formatRupiah(value) },
    {
        key: 'transactions',
        label: 'Jumlah Transaksi',
        format: (value) => number.format(value),
    },
    {
        key: 'average',
        label: 'Rata-rata per Transaksi',
        format: (value) => formatRupiah(Math.round(value)),
    },
    {
        key: 'units',
        label: 'Unit Terjual',
        // Lines sold in a package count per package, as on the receipt.
        hint: 'Per satuan jual di nota: 1 Box dihitung 1.',
        format: (value) => number.format(value),
    },
];

// Up or down against the period compared with; "—" when it had nothing.
function Change({ current, previous }) {
    if (previous <= 0) {
        return <span className="text-zinc-500 dark:text-zinc-400">—</span>;
    }

    const change = (current - previous) / previous;

    if (change === 0) {
        return <span className="text-zinc-500 dark:text-zinc-400">0%</span>;
    }

    return (
        <span
            className={
                change > 0
                    ? 'font-medium text-green-700 dark:text-green-400'
                    : 'font-medium text-red-700 dark:text-red-400'
            }
        >
            <span aria-hidden="true">{change > 0 ? '▲' : '▼'}</span>{' '}
            <span className="sr-only">{change > 0 ? 'naik' : 'turun'} </span>
            {percent.format(Math.abs(change))}
        </span>
    );
}

function SummaryCards({ summary, comparison }) {
    return (
        <section aria-label="Ringkasan penjualan" className="mt-4">
            <dl className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                {cards.map((card) => (
                    <div
                        key={card.key}
                        className="min-w-0 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700"
                    >
                        <dt
                            className="text-sm text-zinc-500 dark:text-zinc-400"
                            title={card.hint}
                        >
                            {card.label}
                            {card.hint && (
                                <span className="block text-xs">
                                    {card.hint}
                                </span>
                            )}
                        </dt>
                        <dd className="mt-1 break-words text-xl font-semibold tabular-nums text-zinc-950 dark:text-white sm:text-2xl">
                            {card.format(summary[card.key])}
                        </dd>
                        {comparison && (
                            <dd className="mt-1 flex flex-wrap gap-x-2 text-xs tabular-nums text-zinc-500 dark:text-zinc-400">
                                <Change
                                    current={summary[card.key]}
                                    previous={comparison.summary[card.key]}
                                />
                                <span>
                                    vs{' '}
                                    {card.format(comparison.summary[card.key])}
                                </span>
                            </dd>
                        )}
                    </div>
                ))}
            </dl>
            <p className="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                {comparison
                    ? `Dibandingkan dengan ${comparison.text}.`
                    : 'Tidak ada pembanding untuk semua waktu.'}
            </p>
        </section>
    );
}

// What each payment method brought in: what should be in the cash drawer,
// on the QRIS account, and so on.
function PaymentMethodSales({ methods, totalSales }) {
    if (methods.length === 0) {
        return null;
    }

    return (
        <section aria-label="Penjualan per metode pembayaran" className="mt-6">
            <h2 className="text-sm font-medium text-zinc-700 dark:text-zinc-300">
                Per Metode Pembayaran
            </h2>
            <dl className="mt-2 grid grid-cols-2 gap-3 lg:grid-cols-4">
                {methods.map((method) => (
                    <div
                        key={method.id}
                        className="min-w-0 rounded-xl border border-zinc-200 p-4 dark:border-zinc-700"
                    >
                        <dt className="truncate text-sm text-zinc-500 dark:text-zinc-400">
                            {method.name}
                        </dt>
                        <dd className="mt-1 break-words text-lg font-semibold tabular-nums text-zinc-950 dark:text-white">
                            {formatRupiah(method.sales)}
                        </dd>
                        <dd className="mt-1 text-xs tabular-nums text-zinc-500 dark:text-zinc-400">
                            {number.format(method.transactions)} transaksi
                            {totalSales > 0 &&
                                ` · ${percent.format(method.sales / totalSales)}`}
                        </dd>
                    </div>
                ))}
            </dl>
        </section>
    );
}

export default function ReportsIndex({
    period,
    timeAsText,
    summary,
    comparison,
    paymentMethods,
    salesTrend,
    topProducts,
    topProductsBySales,
    topProductsTotal,
}) {
    const [live, setLive] = useState(null);

    // Live updates (SSE): the server pushes a new summary when sales change.
    const periodKey = `${period.time}|${period.start_date}|${period.end_date}`;

    useEffect(() => {
        const [time, startDate, endDate] = periodKey.split('|');
        const params = new URLSearchParams();
        [
            ['time', time],
            ['start_date', startDate],
            ['end_date', endDate],
        ].forEach(([key, value]) => {
            if (value && value !== 'null' && value !== 'undefined') {
                params.set(key, value);
            }
        });
        const source = new EventSource(`${route('reports.stream')}?${params}`);
        source.addEventListener('summary', (e) =>
            setLive({ key: periodKey, ...JSON.parse(e.data) }),
        );

        return () => source.close();
    }, [periodKey]);

    // Ignore pushed data that belongs to a previous period.
    const current = live?.key === periodKey ? live : null;
    timeAsText = current?.timeAsText ?? timeAsText;
    summary = current?.summary ?? summary;
    comparison = current ? current.comparison : comparison;
    paymentMethods = current?.paymentMethods ?? paymentMethods;
    salesTrend = current?.salesTrend ?? salesTrend;
    topProducts = current?.topProducts ?? topProducts;
    topProductsBySales = current?.topProductsBySales ?? topProductsBySales;
    topProductsTotal = current?.topProductsTotal ?? topProductsTotal;

    return (
        <ReportLayout period={period} routeName="reports.index">
            <p className="mt-6 text-sm font-medium text-zinc-700 dark:text-zinc-300">
                {timeAsText}
            </p>

            <SummaryCards summary={summary} comparison={comparison} />

            <PaymentMethodSales
                methods={paymentMethods}
                totalSales={summary.sales}
            />

            <div className="mt-8">
                <SalesCharts
                    key={`${period.time}-${period.start_date}-${period.end_date}`}
                    salesTrend={salesTrend}
                    topProducts={topProducts}
                    topProductsBySales={topProductsBySales}
                    topProductsTotal={topProductsTotal}
                    period={period}
                />
            </div>
        </ReportLayout>
    );
}
