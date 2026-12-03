import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { ArrowDownTrayIcon, PrinterIcon } from '@heroicons/react/24/outline';
import AdminLayout from '@/Layouts/AdminLayout';
import BackButton from '@/Components/BackButton';
import { Heading, Subheading } from '@/Components/Catalyst/heading';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/Catalyst/table';
import {
    formatDateWithTime,
    formatRupiah,
    printReceipt,
    transactionPaymentType,
} from '@/utils.js';

const paymentBadges = {
    'paid-off':
        'bg-green-50 text-green-700 ring-green-600/20 dark:bg-green-500/10 dark:text-green-300 dark:ring-green-500/30',
    debt: 'bg-amber-50 text-amber-800 ring-amber-600/20 dark:bg-amber-500/10 dark:text-amber-200 dark:ring-amber-500/30',
};
const neutralBadge =
    'bg-zinc-100 text-zinc-600 ring-zinc-500/20 dark:bg-white/5 dark:text-zinc-400 dark:ring-white/10';

function DetailValue({ label, children }) {
    return (
        <div className="min-w-0">
            <dt className="text-sm text-zinc-500 dark:text-zinc-400">
                {label}
            </dt>
            <dd className="mt-1 break-words text-sm font-medium text-zinc-950 dark:text-white">
                {children}
            </dd>
        </div>
    );
}

/**
 * The sale's online receipt link (printed at the bottom of the receipt):
 * open, copy, or turn off/on, e.g. when it reached the wrong person.
 */
function PublicLinkCard({ transactionId, publicLink, success }) {
    const [copied, setCopied] = useState(false);
    const [saving, setSaving] = useState(false);

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(publicLink.url);
            setCopied(true);
            setTimeout(() => setCopied(false), 2000);
        } catch {
            setCopied(false);
        }
    };

    const setActive = (active) =>
        router.patch(
            route('reports.public-link', transactionId),
            { active },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            },
        );

    return (
        <section className="mt-4 rounded-xl border border-zinc-950/10 p-4 dark:border-white/10 sm:p-5">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <Subheading>Nota Online</Subheading>
                <span
                    className={`rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset ${publicLink.active ? paymentBadges['paid-off'] : neutralBadge}`}
                >
                    {publicLink.active ? 'Aktif' : 'Nonaktif'}
                </span>
            </div>

            {publicLink.active ? (
                <a
                    href={publicLink.url}
                    target="_blank"
                    rel="noreferrer"
                    className="mt-3 block break-all text-sm font-medium text-indigo-600 hover:underline dark:text-indigo-400"
                >
                    {publicLink.url}
                </a>
            ) : (
                <p className="mt-3 text-sm text-zinc-500 dark:text-zinc-400">
                    Link dengan kode{' '}
                    <code className="font-medium text-zinc-950 dark:text-white">
                        {publicLink.code}
                    </code>{' '}
                    tidak bisa dibuka dan tidak dicetak di nota.
                </p>
            )}

            <div className="mt-3 flex flex-wrap gap-2">
                {publicLink.active && (
                    <button
                        type="button"
                        onClick={copy}
                        className={actionClass}
                    >
                        {copied ? 'Tersalin' : 'Salin Link'}
                    </button>
                )}
                <button
                    type="button"
                    disabled={saving}
                    onClick={() => setActive(!publicLink.active)}
                    className={actionClass}
                >
                    {publicLink.active ? 'Nonaktifkan' : 'Aktifkan Lagi'}
                </button>
            </div>

            {success && (
                <p className="mt-2 text-sm text-green-600 dark:text-green-400">
                    {success}
                </p>
            )}
        </section>
    );
}

const actionClass =
    'inline-flex cursor-pointer items-center gap-2 rounded-lg border border-zinc-950/10 px-3 py-2 text-sm font-medium text-zinc-950 hover:bg-zinc-950/5 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-500 disabled:cursor-not-allowed disabled:opacity-50 dark:border-white/15 dark:text-white dark:hover:bg-white/5';

export default function TransactionShow({
    transaction,
    publicLink,
    success,
    backUrl,
}) {
    const paymentType = transaction.payment_type;
    const title = `Transaksi ${transaction.invoice_number}`;
    const [printing, setPrinting] = useState(false);
    const [printError, setPrintError] = useState(null);

    const print = async () => {
        setPrinting(true);
        setPrintError(null);

        try {
            await printReceipt(transaction.id);
        } catch {
            setPrintError(
                'Nota tidak dapat dimuat. Muat ulang halaman lalu coba lagi.',
            );
        } finally {
            setPrinting(false);
        }
    };

    return (
        <>
            <Head title={title} />
            <AdminLayout>
                <div className="mx-auto max-w-5xl">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <BackButton
                            link={backUrl}
                            text="Kembali ke Transaksi"
                        />
                        <div className="flex flex-wrap gap-2">
                            <button
                                type="button"
                                onClick={print}
                                disabled={printing}
                                className={actionClass}
                            >
                                <PrinterIcon
                                    aria-hidden="true"
                                    className="size-4"
                                />
                                {printing ? 'Menyiapkan...' : 'Cetak Nota'}
                            </button>
                            <a
                                href={route(
                                    'receipts.download',
                                    transaction.id,
                                )}
                                className={actionClass}
                            >
                                <ArrowDownTrayIcon
                                    aria-hidden="true"
                                    className="size-4"
                                />
                                Unduh Nota PDF
                            </a>
                        </div>
                    </div>
                    {printError && (
                        <p className="mt-2 text-right text-sm text-red-600 dark:text-red-400">
                            {printError}
                        </p>
                    )}

                    <header className="mt-5">
                        <div className="flex flex-wrap items-center gap-2">
                            <Heading>{title}</Heading>
                            <span
                                className={`rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset ${paymentBadges[paymentType] ?? neutralBadge}`}
                            >
                                {paymentType === 'debt'
                                    ? 'Utang'
                                    : transactionPaymentType(paymentType)}
                            </span>
                        </div>
                        <p className="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                            {formatDateWithTime(transaction.date)}
                        </p>
                    </header>

                    <dl
                        className="mt-6 grid gap-4 sm:grid-cols-2"
                        aria-label="Ringkasan transaksi"
                    >
                        <div className="min-w-0 rounded-xl border border-zinc-950/10 p-4 dark:border-white/10 sm:p-5">
                            <dt className="text-sm text-zinc-500 dark:text-zinc-400">
                                Total Transaksi
                            </dt>
                            <dd className="mt-1 break-words text-2xl font-semibold tabular-nums text-zinc-950 dark:text-white">
                                {formatRupiah(transaction.total_price)}
                            </dd>
                        </div>
                        <div className="min-w-0 rounded-xl border border-zinc-950/10 p-4 dark:border-white/10 sm:p-5">
                            <dt className="text-sm text-zinc-500 dark:text-zinc-400">
                                Total Unit
                            </dt>
                            <dd className="mt-1 text-2xl font-semibold tabular-nums text-zinc-950 dark:text-white">
                                {transaction.total_items}
                            </dd>
                        </div>
                        {/* Recorded only for sales made after the receipt feature. */}
                        {(transaction.paid_amount ?? null) !== null && (
                            <>
                                <div className="min-w-0 rounded-xl border border-zinc-950/10 p-4 dark:border-white/10 sm:p-5">
                                    <dt className="text-sm text-zinc-500 dark:text-zinc-400">
                                        {transaction.payment_method_name ||
                                            'Tunai'}
                                    </dt>
                                    <dd className="mt-1 break-words text-2xl font-semibold tabular-nums text-zinc-950 dark:text-white">
                                        {formatRupiah(transaction.paid_amount)}
                                    </dd>
                                </div>
                                {/* QRIS, transfer and cards are paid exactly: no change. */}
                                {(Number(transaction.change_amount) > 0 ||
                                    (transaction.payment_method?.gives_change ??
                                        true)) && (
                                    <div className="min-w-0 rounded-xl border border-zinc-950/10 p-4 dark:border-white/10 sm:p-5">
                                        <dt className="text-sm text-zinc-500 dark:text-zinc-400">
                                            Kembali
                                        </dt>
                                        <dd className="mt-1 break-words text-2xl font-semibold tabular-nums text-zinc-950 dark:text-white">
                                            {formatRupiah(
                                                transaction.change_amount,
                                            )}
                                        </dd>
                                    </div>
                                )}
                            </>
                        )}
                    </dl>

                    <section className="mt-4 rounded-xl border border-zinc-950/10 p-4 dark:border-white/10 sm:p-5">
                        <Subheading>Pelanggan dan Kasir</Subheading>
                        <dl className="mt-4 grid gap-x-6 gap-y-4 sm:grid-cols-2">
                            <DetailValue label="Nama Pelanggan">
                                {transaction.customer_name || '—'}
                            </DetailValue>
                            <DetailValue label="No. HP Pelanggan">
                                {transaction.customer_phone_number || '—'}
                            </DetailValue>
                            <DetailValue label="Tipe Pembeli">
                                {/* The name at the time of the sale. */}
                                {transaction.customer_type_name || '—'}
                            </DetailValue>
                            <DetailValue label="Metode Pembayaran">
                                {/* The name at the time of the sale. */}
                                {transaction.payment_method_name || '—'}
                            </DetailValue>
                            <DetailValue label="Kasir">
                                {transaction.cashier?.name || '—'}
                            </DetailValue>
                        </dl>
                    </section>

                    <PublicLinkCard
                        transactionId={transaction.id}
                        publicLink={publicLink}
                        success={success}
                    />

                    <section className="mt-6 min-w-0 rounded-xl border border-zinc-950/10 p-4 dark:border-white/10 sm:p-5">
                        <Subheading>Produk Terjual</Subheading>
                        {transaction.items.length > 0 ? (
                            <Table className="mt-3 [--gutter:0px]" dense>
                                <TableHead>
                                    <TableRow>
                                        <TableHeader>Produk</TableHeader>
                                        <TableHeader className="text-right">
                                            Harga Satuan
                                        </TableHeader>
                                        <TableHeader className="text-right">
                                            Jumlah
                                        </TableHeader>
                                        <TableHeader className="text-right">
                                            Subtotal
                                        </TableHeader>
                                    </TableRow>
                                </TableHead>
                                <TableBody>
                                    {transaction.items.map((item) => (
                                        <TableRow key={item.id}>
                                            <TableCell className="whitespace-normal">
                                                {item.product?.name || '—'}
                                                {item.product?.deleted_at && (
                                                    <span
                                                        className={`ml-2 inline-flex items-center rounded-md px-1.5 py-0.5 text-xs font-medium ring-1 ring-inset ${neutralBadge}`}
                                                    >
                                                        Produk dihapus
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {formatRupiah(item.price)}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {item.quantity} {item.unit}
                                            </TableCell>
                                            <TableCell className="text-right font-medium tabular-nums">
                                                {formatRupiah(
                                                    item.price * item.quantity,
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        ) : (
                            <p className="mt-3 text-sm text-zinc-500 dark:text-zinc-400">
                                Tidak ada rincian produk pada transaksi ini.
                            </p>
                        )}
                    </section>
                </div>
            </AdminLayout>
        </>
    );
}
