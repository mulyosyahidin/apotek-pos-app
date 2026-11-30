import { formatRupiah } from '@/utils.js';
import ReportLayout from './ReportLayout';
import SalesCharts from './SalesCharts';

export default function ReportsIndex({
    period,
    timeAsText,
    totalSales,
    salesTrend,
    topProducts,
}) {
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
            />
        </ReportLayout>
    );
}
