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
import { formatDate } from '@/utils.js';

const badgeClass =
    'inline-flex items-center rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset';

const licenseBadges = {
    expired: {
        label: 'Kedaluwarsa',
        className:
            'bg-red-50 text-red-700 ring-red-600/20 dark:bg-red-500/10 dark:text-red-300 dark:ring-red-500/30',
    },
    expiring: {
        label: 'Segera habis',
        className:
            'bg-yellow-50 text-yellow-800 ring-yellow-600/20 dark:bg-yellow-500/10 dark:text-yellow-200 dark:ring-yellow-500/30',
    },
};

export default function PharmacistsIndex({ items, warningDays, success }) {
    const [deleteItem, setDeleteItem] = useState(null);

    const handleDelete = () => {
        router.delete(route('pharmacists.destroy', deleteItem.id), {
            preserveScroll: true,
            onSuccess: () => setDeleteItem(null),
        });
    };

    return (
        <>
            <Head title="Apoteker" />

            <AdminLayout>
                <div className="flex items-center justify-between">
                    <div>
                        <Heading>Kelola Apoteker</Heading>
                        <Text className="mt-1">
                            Data apoteker dan SIPA-nya. SIPA yang habis dalam{' '}
                            {warningDays} hari ditandai.
                        </Text>
                    </div>
                    <Button
                        href={route('pharmacists.create')}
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
                            <TableHeader>Nama</TableHeader>
                            <TableHeader>Nomor SIPA</TableHeader>
                            <TableHeader>SIPA Berlaku Sampai</TableHeader>
                            <TableHeader>Telepon</TableHeader>
                            <TableHeader>Status</TableHeader>
                            <TableHeader className="w-px text-right">
                                Aksi
                            </TableHeader>
                        </TableRow>
                    </TableHead>
                    <TableBody>
                        {items.length === 0 && (
                            <TableRow>
                                <TableCell
                                    colSpan={6}
                                    className="text-center text-zinc-500 dark:text-zinc-400"
                                >
                                    Belum ada apoteker.
                                </TableCell>
                            </TableRow>
                        )}
                        {items.map((item) => {
                            const licenseBadge =
                                licenseBadges[item.license_status];

                            return (
                                <TableRow key={item.id}>
                                    <TableCell>
                                        <span className="font-medium">
                                            {item.name}
                                        </span>
                                        {item.is_responsible && (
                                            <span
                                                className={`${badgeClass} ml-2 bg-blue-50 text-blue-700 ring-blue-600/20 dark:bg-blue-500/10 dark:text-blue-300 dark:ring-blue-500/30`}
                                            >
                                                Penanggung Jawab
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-zinc-500 dark:text-zinc-400">
                                        {item.license_number}
                                    </TableCell>
                                    <TableCell>
                                        {item.license_expires_at
                                            ? formatDate(
                                                  item.license_expires_at,
                                              )
                                            : '—'}
                                        {licenseBadge && (
                                            <span
                                                className={`${badgeClass} ml-2 ${licenseBadge.className}`}
                                            >
                                                {licenseBadge.label}
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-zinc-500 dark:text-zinc-400">
                                        {item.phone_number || '—'}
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
                                    <TableCell className="w-px text-right align-middle">
                                        <div className="inline-flex items-center gap-2">
                                            <Button
                                                outline
                                                href={route(
                                                    'pharmacists.edit',
                                                    item.id,
                                                )}
                                                className="size-9 shrink-0 cursor-pointer !p-0"
                                                aria-label={`Edit ${item.name}`}
                                                title="Edit apoteker"
                                            >
                                                <PencilSquareIcon
                                                    aria-hidden="true"
                                                    className="size-4"
                                                />
                                            </Button>
                                            <Button
                                                outline
                                                className="size-9 shrink-0 cursor-pointer !p-0 text-red-500"
                                                aria-label={`Hapus ${item.name}`}
                                                title="Hapus apoteker"
                                                onClick={() =>
                                                    setDeleteItem(item)
                                                }
                                            >
                                                <TrashIcon
                                                    aria-hidden="true"
                                                    className="size-4"
                                                />
                                            </Button>
                                        </div>
                                    </TableCell>
                                </TableRow>
                            );
                        })}
                    </TableBody>
                </Table>
            </AdminLayout>

            <Dialog
                open={deleteItem !== null}
                onClose={() => setDeleteItem(null)}
            >
                <DialogTitle>Hapus Apoteker?</DialogTitle>
                <DialogBody>
                    <p className="text-sm text-zinc-600 dark:text-zinc-300">
                        Yakin ingin menghapus apoteker <b>{deleteItem?.name}</b>
                        ? Tindakan ini tidak dapat dibatalkan. Jika hanya
                        berhenti bertugas, cukup nonaktifkan lewat Edit.
                    </p>
                </DialogBody>
                <DialogActions>
                    <Button
                        plain
                        className="cursor-pointer"
                        onClick={() => setDeleteItem(null)}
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
