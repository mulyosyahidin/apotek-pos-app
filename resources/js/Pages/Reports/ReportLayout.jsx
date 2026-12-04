import RequiredMark from '@/Components/RequiredMark';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ArrowDownTrayIcon, FunnelIcon } from '@heroicons/react/24/outline';
import { Button } from '@/Components/Catalyst/button';
import {
    Dialog,
    DialogActions,
    DialogBody,
    DialogTitle,
} from '@/Components/Catalyst/dialog';
import { Heading, Subheading } from '@/Components/Catalyst/heading';
import AdminLayout from '@/Layouts/AdminLayout';
import ExportDialog from './ExportDialog';

// Each tab exports its own sheets (see SalesReportExporter::export).
const tabs = [
    { label: 'Overview', routeName: 'reports.index', exportTab: 'overview' },
    { label: 'Rekap Harian', routeName: 'reports.daily', exportTab: 'daily' },
    {
        label: 'Penjualan Obat',
        routeName: 'reports.products',
        exportTab: 'products',
    },
    {
        label: 'Transaksi',
        routeName: 'reports.transactions',
        exportTab: 'transactions',
    },
];

export default function ReportLayout({
    period,
    routeName,
    // Query kept when the period changes (search, per page, ...).
    transactionFilters,
    // The filters of the current tab sent with the Excel export.
    exportFilters,
    // The cashier's own list: no export and no report tabs.
    cashier = false,
    children,
}) {
    const currentTab = tabs.find((tab) => tab.routeName === routeName);
    const { timeAsText } = usePage().props;

    const [isExportDialogOpen, setIsExportDialogOpen] = useState(false);

    const [isFilterDialogOpen, setIsFilterDialogOpen] = useState(false);
    const [selectedTime, setSelectedTime] = useState(period.time);
    const [startDate, setStartDate] = useState(period.start_date);
    const [endDate, setEndDate] = useState(period.end_date);

    const openFilter = () => {
        setSelectedTime(period.time);
        setStartDate(period.start_date);
        setEndDate(period.end_date);
        setIsFilterDialogOpen(true);
    };

    const handleFilterSubmit = () => {
        if (selectedTime === '6' && (!startDate || !endDate)) {
            alert('Mohon pilih rentang tanggal dengan benar');

            return;
        }

        if (selectedTime === '6' && startDate > endDate) {
            alert('Tanggal mulai tidak boleh lebih besar dari tanggal akhir');

            return;
        }

        const query = { ...transactionFilters, time: selectedTime };

        if (selectedTime === '6') {
            query.start_date = startDate;
            query.end_date = endDate;
        }

        router.get(route(routeName, query));
        setIsFilterDialogOpen(false);
    };

    return (
        <>
            <Head title={cashier ? 'Transaksi Saya' : 'Laporan Penjualan'} />
            <AdminLayout>
                <div className="flex justify-between">
                    <Heading>
                        {cashier ? 'Transaksi Saya' : 'Laporan Penjualan'}
                    </Heading>
                    <div className="flex items-center gap-3">
                        {!cashier && (
                            <button
                                type="button"
                                onClick={() => setIsExportDialogOpen(true)}
                                title="Export Excel"
                                aria-label="Export Excel"
                                className="inline-flex"
                            >
                                <ArrowDownTrayIcon className="h-6 w-6 text-gray-500 dark:text-zinc-400" />
                            </button>
                        )}
                        <button
                            type="button"
                            onClick={openFilter}
                            title="Filter"
                            aria-label="Filter laporan"
                            className="inline-flex"
                        >
                            <FunnelIcon className="h-6 w-6 text-gray-500 dark:text-zinc-400" />
                        </button>
                    </div>
                </div>
                {!cashier && (
                    <nav
                        aria-label="Halaman laporan"
                        className="mt-6 flex gap-6 overflow-x-auto border-b border-zinc-950/10 dark:border-white/10"
                    >
                        {tabs.map((tab) => {
                            const isCurrent = tab.routeName === routeName;

                            return (
                                <Link
                                    key={tab.routeName}
                                    href={route(tab.routeName, period)}
                                    aria-current={
                                        isCurrent ? 'page' : undefined
                                    }
                                    className={`whitespace-nowrap border-b-2 pb-3 text-sm font-medium ${
                                        isCurrent
                                            ? 'border-zinc-950 text-zinc-950 dark:border-white dark:text-white'
                                            : 'border-transparent text-zinc-500 hover:border-zinc-300 hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-200'
                                    }`}
                                >
                                    {tab.label}
                                </Link>
                            );
                        })}
                    </nav>
                )}
                {children}
            </AdminLayout>

            {!cashier && (
                <ExportDialog
                    open={isExportDialogOpen}
                    onClose={() => setIsExportDialogOpen(false)}
                    tabLabel={currentTab?.label ?? 'Transaksi'}
                    periodText={timeAsText}
                    params={{
                        ...period,
                        ...exportFilters,
                        tab: currentTab?.exportTab,
                    }}
                />
            )}

            <Dialog
                open={isFilterDialogOpen}
                onClose={() => setIsFilterDialogOpen(false)}
            >
                <DialogTitle>Filter Laporan</DialogTitle>
                <DialogBody>
                    <p className="mb-5 text-gray-700 dark:text-zinc-300">
                        Tanggal Hari Ini: {new Date().toLocaleDateString()}
                    </p>
                    <div>
                        <Subheading className="mb-2">Waktu Laporan</Subheading>
                        <select
                            name="time"
                            className="mt-1 block w-full rounded-md border border-gray-300 bg-white text-gray-900 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-white/10 dark:bg-white/5 dark:text-white dark:*:bg-zinc-800 dark:*:text-white sm:text-sm"
                            value={selectedTime}
                            onChange={(event) =>
                                setSelectedTime(event.target.value)
                            }
                        >
                            <option value="">Pilih Waktu</option>
                            <option value="1">Hari Ini</option>
                            <option value="7">Kemarin</option>
                            <option value="2">Minggu Ini</option>
                            <option value="3">Bulan Ini</option>
                            <option value="4">Tahun Ini</option>
                            <option value="5">Semua</option>
                            <option value="6">Rentang Tanggal Khusus</option>
                        </select>
                    </div>

                    {selectedTime === '6' && (
                        <div className="mt-4">
                            <Subheading className="mb-2">
                                Rentang Tanggal
                            </Subheading>
                            <div className="flex space-x-4">
                                <div className="w-full">
                                    <label
                                        htmlFor="startDate"
                                        className="block text-sm font-medium text-gray-700 dark:text-zinc-300"
                                    >
                                        Tanggal Mulai
                                        <RequiredMark />
                                    </label>
                                    <input
                                        type="date"
                                        id="startDate"
                                        name="startDate"
                                        value={startDate ?? ''}
                                        onChange={(event) =>
                                            setStartDate(event.target.value)
                                        }
                                        className="mt-1 block w-full rounded-md border-gray-300 bg-white text-gray-900 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-white/10 dark:bg-white/5 dark:text-white dark:[color-scheme:dark] sm:text-sm"
                                    />
                                </div>
                                <div className="w-full">
                                    <label
                                        htmlFor="endDate"
                                        className="block text-sm font-medium text-gray-700 dark:text-zinc-300"
                                    >
                                        Tanggal Akhir
                                        <RequiredMark />
                                    </label>
                                    <input
                                        type="date"
                                        id="endDate"
                                        name="endDate"
                                        value={endDate ?? ''}
                                        onChange={(event) =>
                                            setEndDate(event.target.value)
                                        }
                                        className="mt-1 block w-full rounded-md border-gray-300 bg-white text-gray-900 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-white/10 dark:bg-white/5 dark:text-white dark:[color-scheme:dark] sm:text-sm"
                                    />
                                </div>
                            </div>
                        </div>
                    )}
                </DialogBody>
                <DialogActions>
                    <Button
                        plain
                        className="cursor-pointer"
                        onClick={() => setIsFilterDialogOpen(false)}
                    >
                        Batal
                    </Button>
                    <Button
                        color={'blue'}
                        className="cursor-pointer"
                        onClick={handleFilterSubmit}
                        disabled={!selectedTime}
                    >
                        Tampilkan
                    </Button>
                </DialogActions>
            </Dialog>
        </>
    );
}
