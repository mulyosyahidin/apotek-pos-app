import { CheckCircleIcon } from '@heroicons/react/24/outline';
import { ArrowDownTrayIcon, PrinterIcon } from '@heroicons/react/16/solid';
import { Button } from '@/Components/Catalyst/button';
import {
    Dialog,
    DialogActions,
    DialogBody,
    DialogTitle,
} from '@/Components/Catalyst/dialog';
import { formatRupiah } from '@/utils.js';

/**
 * Shown right after a sale is saved (when "Dialog Cetak Nota" is on in
 * Pengaturan). The cart is already cleared behind it, so closing it (Esc or
 * "Transaksi Baru") goes straight to the next sale. "Cetak Nota" has focus,
 * so Enter prints.
 */
export default function SaleSuccessDialog({
    sale,
    open,
    onClose,
    onPrint,
    onDownload,
    printing,
}) {
    if (!sale) {
        return null;
    }

    return (
        <Dialog open={open} onClose={onClose} size="md">
            <div className="flex items-center gap-3">
                <CheckCircleIcon
                    aria-hidden="true"
                    className="size-8 shrink-0 text-green-600 dark:text-green-400"
                />
                <div>
                    <DialogTitle>Transaksi Berhasil</DialogTitle>
                    <p className="text-sm text-zinc-500 dark:text-zinc-400">
                        {sale.invoice_number}
                    </p>
                </div>
            </div>

            <DialogBody>
                <dl className="divide-y divide-zinc-950/5 text-sm dark:divide-white/5">
                    <div className="flex justify-between py-2">
                        <dt className="text-zinc-500 dark:text-zinc-400">
                            Total
                        </dt>
                        <dd className="font-medium text-zinc-950 dark:text-white">
                            {formatRupiah(sale.total)}
                        </dd>
                    </div>
                    {sale.paid !== null && (
                        <div className="flex justify-between py-2">
                            <dt className="text-zinc-500 dark:text-zinc-400">
                                {sale.payment_label}
                            </dt>
                            <dd className="font-medium text-zinc-950 dark:text-white">
                                {formatRupiah(sale.paid)}
                            </dd>
                        </div>
                    )}
                    {sale.change !== null && sale.shows_change && (
                        <div className="flex items-baseline justify-between py-3">
                            <dt className="text-base font-semibold text-zinc-950 dark:text-white">
                                Kembali
                            </dt>
                            <dd className="text-3xl font-bold text-green-700 dark:text-green-400">
                                {formatRupiah(sale.change)}
                            </dd>
                        </div>
                    )}
                </dl>
            </DialogBody>

            <DialogActions>
                <Button plain className="cursor-pointer" onClick={onClose}>
                    Transaksi Baru
                </Button>
                <Button outline className="cursor-pointer" onClick={onDownload}>
                    <ArrowDownTrayIcon />
                    Unduh PDF
                </Button>
                <Button
                    autoFocus
                    className="cursor-pointer"
                    disabled={printing}
                    onClick={onPrint}
                >
                    <PrinterIcon />
                    {printing ? 'Menyiapkan...' : 'Cetak Nota'}
                </Button>
            </DialogActions>
        </Dialog>
    );
}
