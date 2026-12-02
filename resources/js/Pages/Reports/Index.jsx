import { formatRupiah } from '@/utils.js';
import { useEffect, useState } from 'react';
import ReportLayout from './ReportLayout';
import SalesCharts from './SalesCharts';

export default function ReportsIndex({
    period,
    timeAsText,
    totalSales,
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
    totalSales = current?.totalSales ?? totalSales;
    salesTrend = current?.salesTrend ?? salesTrend;
    topProducts = current?.topProducts ?? topProducts;
    topProductsBySales = current?.topProductsBySales ?? topProductsBySales;
    topProductsTotal = current?.topProductsTotal ?? topProductsTotal;

    return (
        <ReportLayout period={period} routeName="reports.index">
            <div className="mb-8 mt-8 flow-root">
                <div className="-mx-4 -my-2 overflow-x-auto sm:-mx-6 lg:-mx-8">
                    <div className="inline-block min-w-full py-2 align-middle sm:px-6 lg:px-8">
                        <div className="overflow-hidden shadow ring-1 ring-black ring-opacity-5 dark:ring-white/10 sm:rounded-lg">
                            <table className="min-w-full divide-y divide-gray-300 dark:divide-white/10">
                                <tbody className="divide-y divide-gray-200 bg-white dark:divide-white/10 dark:bg-zinc-900">
                                    <tr key="1">
                                        <td className="whitespace-nowrap py-4 pl-4 pr-3 text-sm font-medium text-gray-900 dark:text-white sm:pl-6">
                                            Waktu
                                        </td>
                                        <td className="whitespace-nowrap py-4 pl-4 pr-3 text-sm font-bold text-gray-900 dark:text-white sm:pl-6">
                                            {timeAsText}
                                        </td>
                                    </tr>
                                    <tr key="2">
                                        <td className="whitespace-nowrap py-4 pl-4 pr-3 text-sm font-medium text-gray-900 dark:text-white sm:pl-6">
                                            Total Penjualan
                                        </td>
                                        <td className="whitespace-nowrap py-4 pl-4 pr-3 text-sm font-bold text-gray-900 dark:text-white sm:pl-6">
                                            {formatRupiah(totalSales)}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <SalesCharts
                key={`${period.time}-${period.start_date}-${period.end_date}`}
                salesTrend={salesTrend}
                topProducts={topProducts}
                topProductsBySales={topProductsBySales}
                topProductsTotal={topProductsTotal}
                period={period}
            />
        </ReportLayout>
    );
}
