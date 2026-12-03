import { useCallback, useEffect, useState } from 'react';
import { ArrowDownTrayIcon } from '@heroicons/react/24/outline';
import { Button } from '@/Components/Catalyst/button';
import {
    Dialog,
    DialogActions,
    DialogBody,
    DialogDescription,
    DialogTitle,
} from '@/Components/Catalyst/dialog';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/Catalyst/table';
import { formatDateWithTime } from '@/utils.js';

const POLL_INTERVAL = 3000;

const fetchHistory = () =>
    window.axios
        .get(route('reports.exports.index'))
        .then((response) => response.data);

const statusClassName = (status) => {
    switch (status) {
        case 'completed':
            return 'text-green-600 dark:text-green-400';
        case 'failed':
            return 'text-red-600 dark:text-red-400';
        case 'processing':
            return 'text-blue-600 dark:text-blue-400';
        default:
            return 'text-amber-600 dark:text-amber-400';
    }
};

/**
 * Export dialog of the report pages: queues an Excel export of the current
 * tab (ReportExportController) and lists the export history, refreshed while
 * an export is still being made.
 */
export default function ExportDialog({
    open,
    onClose,
    tabLabel,
    periodText,
    params,
}) {
    const [items, setItems] = useState(null);
    const [hasInProgress, setHasInProgress] = useState(false);
    const [loadFailed, setLoadFailed] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [message, setMessage] = useState(null);

    const applyHistory = useCallback((data) => {
        setItems(data.items);
        setHasInProgress(data.hasInProgress);
        setLoadFailed(false);
    }, []);

    const load = useCallback(
        () =>
            fetchHistory()
                .then(applyHistory)
                .catch(() => setLoadFailed(true)),
        [applyHistory],
    );

    useEffect(() => {
        if (!open) {
            return;
        }

        fetchHistory()
            .then(applyHistory)
            .catch(() => setLoadFailed(true));
    }, [open, applyHistory]);

    useEffect(() => {
        if (!open || !hasInProgress) {
            return undefined;
        }

        const intervalId = setInterval(load, POLL_INTERVAL);

        return () => clearInterval(intervalId);
    }, [open, hasInProgress, load]);

    const startExport = async () => {
        setSubmitting(true);
        setMessage(null);

        try {
            const { data } = await window.axios.post(
                route('reports.exports.store'),
                params,
            );
            setMessage({ type: 'success', text: data.message });
            await load();
        } catch (error) {
            setMessage({
                type: 'error',
                text:
                    error.response?.data?.message ??
                    'Export gagal dimulai. Coba lagi.',
            });
        } finally {
            setSubmitting(false);
        }
    };

    const close = () => {
        setMessage(null);
        onClose();
    };

    return (
        <Dialog open={open} onClose={close} size="5xl">
            <DialogTitle>Export Laporan</DialogTitle>
            <DialogDescription>
                File Excel dibuat di latar belakang, jadi halaman bisa ditutup
                selama proses berjalan. Unduh file dari riwayat di bawah setelah
                statusnya Selesai.
            </DialogDescription>
            <DialogBody>
                <div className="flex flex-col gap-4 rounded-lg border border-zinc-950/10 p-4 dark:border-white/10 sm:flex-row sm:items-center sm:justify-between">
                    <div className="text-sm">
                        <div className="font-medium text-zinc-950 dark:text-white">
                            {tabLabel}
                        </div>
                        <div className="text-zinc-500 dark:text-zinc-400">
                            Periode: {periodText}
                        </div>
                    </div>
                    <Button
                        color="blue"
                        className="cursor-pointer"
                        onClick={startExport}
                        disabled={submitting}
                    >
                        <ArrowDownTrayIcon />
                        {submitting ? 'Memulai...' : 'Export Excel'}
                    </Button>
                </div>

                {message && (
                    <p
                        className={`mt-3 text-sm font-medium ${
                            message.type === 'success'
                                ? 'text-green-600 dark:text-green-400'
                                : 'text-red-600 dark:text-red-400'
                        }`}
                    >
                        {message.text}
                    </p>
                )}

                <h3 className="mt-6 text-sm font-semibold text-zinc-950 dark:text-white">
                    Riwayat Export
                </h3>

                {loadFailed && (
                    <p className="mt-3 text-sm text-red-600 dark:text-red-400">
                        Riwayat export gagal dimuat.
                    </p>
                )}

                {!loadFailed && items === null && (
                    <p className="mt-3 text-sm text-zinc-500 dark:text-zinc-400">
                        Memuat riwayat...
                    </p>
                )}

                {!loadFailed && items?.length === 0 && (
                    <p className="mt-3 text-sm text-zinc-500 dark:text-zinc-400">
                        Belum ada export.
                    </p>
                )}

                {items?.length > 0 && (
                    <Table dense className="mt-2 [--gutter:theme(spacing.1)]">
                        <TableHead>
                            <TableRow>
                                <TableHeader>Tanggal</TableHeader>
                                <TableHeader>Laporan</TableHeader>
                                <TableHeader>Dibuat Oleh</TableHeader>
                                <TableHeader>Ukuran</TableHeader>
                                <TableHeader>Durasi</TableHeader>
                                <TableHeader>Status</TableHeader>
                                <TableHeader className="text-right">
                                    Download
                                </TableHeader>
                            </TableRow>
                        </TableHead>
                        <TableBody>
                            {items.map((item) => (
                                <TableRow key={item.id}>
                                    <TableCell className="whitespace-nowrap text-zinc-500 dark:text-zinc-400">
                                        {formatDateWithTime(item.created_at)}
                                    </TableCell>
                                    <TableCell className="whitespace-normal">
                                        <div className="font-medium">
                                            {item.tab_label}
                                        </div>
                                        <div className="text-xs text-zinc-500 dark:text-zinc-400">
                                            {item.period_text}
                                        </div>
                                        {item.details && (
                                            <div className="text-xs text-zinc-500 dark:text-zinc-400">
                                                {item.details}
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-zinc-500 dark:text-zinc-400">
                                        {item.user_name ?? '-'}
                                    </TableCell>
                                    <TableCell className="whitespace-nowrap text-zinc-500 dark:text-zinc-400">
                                        {item.file_size_label ?? '-'}
                                    </TableCell>
                                    <TableCell className="whitespace-nowrap text-zinc-500 dark:text-zinc-400">
                                        {item.duration_label ?? '-'}
                                    </TableCell>
                                    <TableCell
                                        className={statusClassName(item.status)}
                                    >
                                        <span
                                            title={
                                                item.error_message ?? undefined
                                            }
                                        >
                                            {item.status_label}
                                        </span>
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {item.can_download ? (
                                            <Button
                                                outline
                                                className="cursor-pointer"
                                                title={item.filename}
                                                onClick={() => {
                                                    window.location.href =
                                                        route(
                                                            'reports.exports.download',
                                                            item.id,
                                                        );
                                                }}
                                            >
                                                <ArrowDownTrayIcon />
                                                Download
                                            </Button>
                                        ) : (
                                            <span className="text-sm text-zinc-400 dark:text-zinc-500">
                                                -
                                            </span>
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </DialogBody>
            <DialogActions>
                <Button plain className="cursor-pointer" onClick={close}>
                    Tutup
                </Button>
            </DialogActions>
        </Dialog>
    );
}
