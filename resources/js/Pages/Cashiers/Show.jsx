import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import BackButton from '@/Components/BackButton';
import { Button } from '@/Components/Catalyst/button';
import {
    Dialog,
    DialogActions,
    DialogBody,
    DialogTitle,
} from '@/Components/Catalyst/dialog';
import { Heading } from '@/Components/Catalyst/heading';
import {
    Table,
    TableBody,
    TableCell,
    TableRow,
} from '@/Components/Catalyst/table';
import AdminLayout from '@/Layouts/AdminLayout';
import CashierStatusBadge from './Partials/CashierStatusBadge';

export default function CashiersShow({ cashier, success }) {
    const [isStatusDialogOpen, setIsStatusDialogOpen] = useState(false);
    const [processing, setProcessing] = useState(false);

    const handleToggleStatus = () => {
        const routeName = cashier.is_active
            ? 'cashiers.deactivate'
            : 'cashiers.activate';

        router.patch(
            route(routeName, cashier.id),
            {},
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => {
                    setProcessing(false);
                    setIsStatusDialogOpen(false);
                },
            },
        );
    };

    return (
        <>
            <Head title={cashier.name} />

            <AdminLayout>
                <BackButton link={route('cashiers.index')} />

                <Heading className="mt-8">Detail Kasir</Heading>

                {success && (
                    <div className="mb-4 mt-2 text-sm font-medium text-green-600 dark:text-green-400">
                        {success}
                    </div>
                )}

                <Table className="mt-8 [--gutter:theme(spacing.6)] lg:[--gutter:theme(spacing.10)]">
                    <TableBody>
                        <TableRow>
                            <TableCell>Nama</TableCell>
                            <TableCell>
                                <strong>{cashier.name}</strong>
                            </TableCell>
                        </TableRow>
                        <TableRow>
                            <TableCell>Email</TableCell>
                            <TableCell>
                                <strong>{cashier.email}</strong>
                            </TableCell>
                        </TableRow>
                        <TableRow>
                            <TableCell>Role</TableCell>
                            <TableCell>
                                <span className="inline-flex items-center rounded-md bg-green-50 px-2 py-1 text-xs font-medium text-green-700 ring-1 ring-inset ring-green-600/20 dark:bg-green-500/10 dark:text-green-300 dark:ring-green-500/30">
                                    Kasir
                                </span>
                            </TableCell>
                        </TableRow>
                        <TableRow>
                            <TableCell>Status</TableCell>
                            <TableCell>
                                <CashierStatusBadge
                                    isActive={cashier.is_active}
                                />
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>

                <div className="mt-5 flex justify-end gap-2">
                    <Button
                        outline
                        size="small"
                        className="cursor-pointer"
                        onClick={() => setIsStatusDialogOpen(true)}
                    >
                        {cashier.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                    </Button>
                    <Button
                        href={route('cashiers.edit', cashier.id)}
                        outline
                        size="small"
                        className="cursor-pointer"
                    >
                        Edit
                    </Button>
                </div>
            </AdminLayout>

            <Dialog
                open={isStatusDialogOpen}
                onClose={() => setIsStatusDialogOpen(false)}
            >
                <DialogTitle>
                    {cashier.is_active
                        ? 'Nonaktifkan Kasir?'
                        : 'Aktifkan Kasir?'}
                </DialogTitle>
                <DialogBody>
                    <p className="text-sm text-zinc-600 dark:text-zinc-300">
                        {cashier.is_active ? (
                            <>
                                <b>{cashier.name}</b> tidak akan bisa login lagi
                                dan langsung dikeluarkan jika sedang login.
                                Riwayat transaksinya tetap tersimpan. Anda bisa
                                mengaktifkannya kembali kapan saja.
                            </>
                        ) : (
                            <>
                                <b>{cashier.name}</b> akan bisa login dan
                                melakukan transaksi lagi.
                            </>
                        )}
                    </p>
                </DialogBody>
                <DialogActions>
                    <Button
                        plain
                        className="cursor-pointer"
                        onClick={() => setIsStatusDialogOpen(false)}
                    >
                        Batal
                    </Button>
                    <Button
                        color={cashier.is_active ? 'rose' : 'green'}
                        className="cursor-pointer"
                        disabled={processing}
                        onClick={handleToggleStatus}
                    >
                        {cashier.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                    </Button>
                </DialogActions>
            </Dialog>
        </>
    );
}
