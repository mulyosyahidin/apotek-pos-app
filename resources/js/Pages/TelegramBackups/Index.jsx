import { Head } from '@inertiajs/react';
import {
    ArrowDownTrayIcon,
    ExclamationTriangleIcon,
} from '@heroicons/react/24/outline';
import { Button } from '@/Components/Catalyst/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/Catalyst/table';
import BackupShell from '@/Components/Backups/BackupShell';
import { formatDateWithTime } from '@/utils.js';

// "unconfirmed": uploaded, but Telegram did not answer in time; the file is
// often in the channel anyway (the row's tooltip says so).
const statusStyles = {
    sent: {
        label: 'Terkirim',
        className: 'text-green-600 dark:text-green-400',
    },
    unconfirmed: {
        label: 'Belum terkonfirmasi',
        className: 'text-amber-600 dark:text-amber-400',
    },
    failed: { label: 'Gagal', className: 'text-red-600 dark:text-red-400' },
};

export default function TelegramBackupsIndex({ items, success, error }) {
    return (
        <>
            <Head title="Riwayat Backup Telegram" />

            <BackupShell success={success} error={error}>
                <p className="text-sm text-zinc-500 dark:text-zinc-400">
                    Database dibackup otomatis setiap hari pukul 00:00 dan
                    dikirim ke Telegram. 60 backup terakhir yang dicatat
                    aplikasi. Backup yang terkirim sebelum fitur ini ada tidak
                    tercatat.
                </p>

                {items.length > 0 ? (
                    <Table className="mt-4 [--gutter:theme(spacing.6)] lg:[--gutter:theme(spacing.10)]">
                        <TableHead>
                            <TableRow>
                                <TableHeader>Tanggal</TableHeader>
                                <TableHeader>Nama File</TableHeader>
                                <TableHeader>Ukuran</TableHeader>
                                <TableHeader>Status</TableHeader>
                                <TableHeader className="text-right">
                                    Download
                                </TableHeader>
                            </TableRow>
                        </TableHead>
                        <TableBody>
                            {items.map((item) => (
                                <TableRow key={item.id}>
                                    <TableCell className="text-zinc-500 dark:text-zinc-400">
                                        {formatDateWithTime(item.created_at)}
                                    </TableCell>
                                    <TableCell className="text-zinc-500 dark:text-zinc-400">
                                        {item.filename}
                                    </TableCell>
                                    <TableCell className="text-zinc-500 dark:text-zinc-400">
                                        {item.file_size_label ?? '-'}
                                    </TableCell>
                                    <TableCell
                                        className={
                                            statusStyles[item.status]
                                                ?.className ??
                                            statusStyles.failed.className
                                        }
                                        title={item.error_message ?? undefined}
                                    >
                                        {statusStyles[item.status]?.label ??
                                            statusStyles.failed.label}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {item.can_download ? (
                                            <Button
                                                outline
                                                className="cursor-pointer"
                                                onClick={() => {
                                                    window.location.href =
                                                        route(
                                                            'telegram-backups.download',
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
                ) : (
                    <div className="mt-4 border-l-4 border-yellow-400 bg-yellow-50 p-4 dark:bg-yellow-950/40">
                        <div className="flex">
                            <ExclamationTriangleIcon
                                aria-hidden="true"
                                className="h-5 w-5 flex-shrink-0 text-yellow-400"
                            />
                            <p className="ml-3 text-sm text-yellow-700 dark:text-yellow-200">
                                Belum ada backup Telegram yang tercatat. Backup
                                otomatis berikutnya akan muncul di sini.
                            </p>
                        </div>
                    </div>
                )}
            </BackupShell>
        </>
    );
}
