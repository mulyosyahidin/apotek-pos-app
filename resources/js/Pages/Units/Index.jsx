import { Head, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import TablePagination from '@/Components/TablePagination';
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

export default function UnitsIndex({ items, meta, success }) {
    const [deleteItem, setDeleteItem] = useState(null);
    const [deleteError, setDeleteError] = useState(null);

    const closeDeleteDialog = () => {
        setDeleteItem(null);
        setDeleteError(null);
    };

    const handleDelete = () => {
        router.delete(route('units.destroy', deleteItem.id), {
            preserveScroll: true,
            onSuccess: closeDeleteDialog,
            onError: (errors) => setDeleteError(errors.delete),
        });
    };

    // A unit used by any product (deleted ones too) can only be deactivated.
    const canDelete = (item) =>
        item.used_count === 0 && item.packages_count === 0;

    return (
        <>
            <Head title="Satuan" />

            <AdminLayout>
                <div className="flex items-center justify-between">
                    <div>
                        <Heading>Kelola Satuan</Heading>
                        <Text className="mt-1">
                            Satuan dipilih di form produk. Transaksi yang sudah
                            terjadi tetap mencatat nama satuan saat dijual,
                            walaupun namanya diubah di sini.
                        </Text>
                    </div>
                    <Button
                        href={route('units.create')}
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
                                Produk
                            </TableHeader>
                            <TableHeader className="w-px text-right">
                                Aksi
                            </TableHeader>
                        </TableRow>
                    </TableHead>
                    <TableBody>
                        {items.length === 0 && (
                            <TableRow>
                                <TableCell
                                    colSpan={5}
                                    className="text-center text-zinc-500 dark:text-zinc-400"
                                >
                                    Belum ada satuan.
                                </TableCell>
                            </TableRow>
                        )}
                        {items.map((item) => (
                            <TableRow key={item.id}>
                                <TableCell className="text-zinc-500 dark:text-zinc-400">
                                    {item.sort_order}
                                </TableCell>
                                <TableCell className="font-medium">
                                    {item.name}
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
                                <TableCell className="text-right">
                                    {item.products_count.toLocaleString(
                                        'id-ID',
                                    )}
                                </TableCell>
                                <TableCell className="w-px text-right align-middle">
                                    <div className="inline-flex items-center gap-2">
                                        <Button
                                            outline
                                            href={route('units.edit', item.id)}
                                            className="size-9 shrink-0 cursor-pointer !p-0"
                                            aria-label={`Edit ${item.name}`}
                                            title="Edit satuan"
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
                                                    ? 'Hapus satuan'
                                                    : 'Sudah dipakai produk atau kemasan: nonaktifkan lewat Edit'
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

                <TablePagination
                    meta={meta}
                    pageHref={(page) => route('units.index', { page })}
                />
            </AdminLayout>

            <Dialog open={deleteItem !== null} onClose={closeDeleteDialog}>
                <DialogTitle>Hapus Satuan?</DialogTitle>
                <DialogBody>
                    <p className="text-sm text-zinc-600 dark:text-zinc-300">
                        Yakin ingin menghapus satuan <b>{deleteItem?.name}</b>?
                        Tindakan ini tidak dapat dibatalkan.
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
