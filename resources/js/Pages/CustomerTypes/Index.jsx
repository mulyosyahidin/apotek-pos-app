import { Head, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Button } from '@/Components/Catalyst/button';
import { Heading } from '@/Components/Catalyst/heading';
import { Text } from '@/Components/Catalyst/text';
import {
    PencilSquareIcon,
    TrashIcon,
} from '@heroicons/react/24/outline/index.js';
import { useState } from 'react';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/Catalyst/table';
import {
    Dialog,
    DialogActions,
    DialogBody,
    DialogTitle,
} from '@/Components/Catalyst/dialog';

const badgeClass =
    'inline-flex items-center rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset';

export default function CustomerTypesIndex({ items, success }) {
    const [deleteItem, setDeleteItem] = useState(null);
    const [deleteError, setDeleteError] = useState(null);

    const closeDeleteDialog = () => {
        setDeleteItem(null);
        setDeleteError(null);
    };

    const handleDelete = () => {
        router.delete(route('customer-types.destroy', deleteItem.id), {
            preserveScroll: true,
            onSuccess: closeDeleteDialog,
            onError: (errors) => setDeleteError(errors.delete),
        });
    };

    // A type that is the default or already used can only be deactivated.
    const canDelete = (item) =>
        !item.is_default &&
        item.transactions_count === 0 &&
        item.product_prices_count === 0 &&
        item.product_unit_prices_count === 0;

    return (
        <>
            <Head title="Tipe Pembeli" />

            <AdminLayout>
                <div className="flex items-center justify-between">
                    <div>
                        <Heading>Kelola Tipe Pembeli</Heading>
                        <Text className="mt-1">
                            Harga tipe default menjadi harga dasar. Tipe lain
                            memakai harganya sendiri per produk, atau ikut harga
                            dasar jika belum diisi.
                        </Text>
                    </div>
                    <Button
                        href={route('customer-types.create')}
                        className="cursor-pointer"
                    >
                        Tambah
                    </Button>
                </div>

                {success && (
                    <div className="mt-2 text-sm font-medium text-green-600 dark:text-green-400">
                        {success}
                    </div>
                )}

                <Table className="mt-8 [--gutter:theme(spacing.6)] lg:[--gutter:theme(spacing.10)]">
                    <TableHead>
                        <TableRow>
                            <TableHeader>Urutan</TableHeader>
                            <TableHeader>Nama</TableHeader>
                            <TableHeader>Status</TableHeader>
                            <TableHeader className="text-right">
                                Produk berharga khusus
                            </TableHeader>
                            <TableHeader className="text-right">
                                Transaksi
                            </TableHeader>
                            <TableHeader className="w-px text-right">
                                Aksi
                            </TableHeader>
                        </TableRow>
                    </TableHead>
                    <TableBody>
                        {items.map((item) => (
                            <TableRow key={item.id}>
                                <TableCell className="text-zinc-500 dark:text-zinc-400">
                                    {item.sort_order}
                                </TableCell>
                                <TableCell>
                                    <span className="font-medium">
                                        {item.name}
                                    </span>
                                    {item.is_default && (
                                        <span
                                            className={`${badgeClass} ml-2 bg-blue-50 text-blue-700 ring-blue-600/20 dark:bg-blue-500/10 dark:text-blue-300 dark:ring-blue-500/30`}
                                        >
                                            Default
                                        </span>
                                    )}
                                </TableCell>
                                <TableCell>
                                    {item.is_active ? (
                                        <span
                                            className={`${badgeClass} bg-green-50 text-green-700 ring-green-600/20 dark:bg-green-500/10 dark:text-green-300 dark:ring-green-500/30`}
                                        >
                                            Aktif
                                        </span>
                                    ) : (
                                        <span
                                            className={`${badgeClass} bg-yellow-50 text-yellow-800 ring-yellow-600/20 dark:bg-yellow-500/10 dark:text-yellow-200 dark:ring-yellow-500/30`}
                                        >
                                            Tidak Aktif
                                        </span>
                                    )}
                                </TableCell>
                                <TableCell className="text-right text-zinc-500 dark:text-zinc-400">
                                    {item.is_default
                                        ? 'Harga dasar'
                                        : item.product_prices_count.toLocaleString(
                                              'id-ID',
                                          )}
                                </TableCell>
                                <TableCell className="text-right text-zinc-500 dark:text-zinc-400">
                                    {item.transactions_count.toLocaleString(
                                        'id-ID',
                                    )}
                                </TableCell>
                                <TableCell className="w-px text-right align-middle">
                                    <div className="inline-flex items-center gap-2">
                                        <Button
                                            outline
                                            href={route(
                                                'customer-types.edit',
                                                item.id,
                                            )}
                                            className="size-9 shrink-0 cursor-pointer !p-0"
                                            aria-label={`Edit ${item.name}`}
                                            title="Edit tipe pembeli"
                                        >
                                            <PencilSquareIcon
                                                aria-hidden="true"
                                                className="size-4"
                                            />
                                        </Button>
                                        <Button
                                            outline
                                            disabled={!canDelete(item)}
                                            className={`size-9 shrink-0 !p-0 text-red-500 ${canDelete(item) ? 'cursor-pointer' : 'cursor-not-allowed'}`}
                                            aria-label={`Hapus ${item.name}`}
                                            title={
                                                canDelete(item)
                                                    ? 'Hapus tipe pembeli'
                                                    : 'Sudah dipakai atau default: nonaktifkan lewat Edit'
                                            }
                                            onClick={() => setDeleteItem(item)}
                                        >
                                            <TrashIcon
                                                aria-hidden="true"
                                                className="size-4"
                                            />
                                        </Button>
                                    </div>
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </AdminLayout>

            <Dialog open={deleteItem !== null} onClose={closeDeleteDialog}>
                <DialogTitle>Hapus Tipe Pembeli?</DialogTitle>
                <DialogBody>
                    <p className="text-sm text-zinc-600 dark:text-zinc-300">
                        Yakin ingin menghapus tipe pembeli{' '}
                        <b>{deleteItem?.name}</b>? Tindakan ini tidak dapat
                        dibatalkan.
                    </p>
                    {deleteError && (
                        <p className="mt-3 text-sm font-medium text-red-600 dark:text-red-400">
                            {deleteError}
                        </p>
                    )}
                </DialogBody>
                <DialogActions>
                    <Button
                        plain
                        className="cursor-pointer"
                        onClick={closeDeleteDialog}
                    >
                        Batal
                    </Button>
                    <Button
                        color={'rose'}
                        className="cursor-pointer text-red-500"
                        onClick={handleDelete}
                    >
                        Hapus
                    </Button>
                </DialogActions>
            </Dialog>
        </>
    );
}
