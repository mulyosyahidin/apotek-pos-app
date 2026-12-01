import { Head, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Button } from '@/Components/Catalyst/button';
import { Heading } from '@/Components/Catalyst/heading';
import { Input } from '@/Components/Catalyst/input';
import { Select } from '@/Components/Catalyst/select';
import {
    EyeIcon,
    MagnifyingGlassIcon,
    PencilSquareIcon,
    TrashIcon,
} from '@heroicons/react/24/outline/index.js';
import { useMemo, useState } from 'react';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/Catalyst/table';
import { ExclamationTriangleIcon } from '@heroicons/react/20/solid/index.js';
import { limitText } from '@/utils.js';
import {
    Dialog,
    DialogActions,
    DialogBody,
    DialogTitle,
} from '@/Components/Catalyst/dialog';
import {
    Pagination,
    PaginationList,
    PaginationNext,
    PaginationPage,
    PaginationPrevious,
} from '@/Components/Catalyst/pagination';

export default function SuppliersIndex({
    items,
    meta,
    success,
    searchQuery,
    status,
}) {
    const [search, setSearch] = useState(searchQuery ?? '');

    const performSearch = (selectedStatus = status) => {
        router.get(
            route('suppliers.index', {
                search: search || undefined,
                status: selectedStatus || undefined,
            }),
        );
    };

    // delete action: start
    const [isDeleteDialogOpen, setIsDeleteDialogOpen] = useState(false);
    const [deleteId, setDeleteId] = useState(null);

    const handleOpenDeleteDialog = (id) => {
        setDeleteId(id);
        setIsDeleteDialogOpen(true);
    };

    const handleDelete = () => {
        router.delete(route('suppliers.destroy', deleteId), {
            preserveScroll: true,
            onSuccess: () => {
                setIsDeleteDialogOpen(false);
            },
        });
    };
    // delete action: end

    const paginationPages = useMemo(() => {
        const totalPages = meta.total_pages;
        const currentPage = meta.current_page;
        const pages = [];

        const lowerBound = Math.max(1, currentPage - 3);
        const upperBound = Math.min(totalPages, currentPage + 3);

        for (let page = lowerBound; page <= upperBound; page++) {
            pages.push({
                page: page - 1,
                isCurrent: currentPage === page,
            });
        }

        return pages;
    }, [meta]);

    const pageHref = (page) =>
        route('suppliers.index', { page, search: searchQuery, status });

    return (
        <>
            <Head title="Suppliers" />

            <AdminLayout>
                <div className="flex items-center justify-between">
                    <div>
                        <Heading>Kelola Supplier</Heading>
                    </div>
                    <Button
                        href={route('suppliers.create')}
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

                <form
                    className="mt-5 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end"
                    onSubmit={(event) => {
                        event.preventDefault();
                        performSearch();
                    }}
                >
                    <label className="order-last text-sm text-zinc-600 dark:text-zinc-300 sm:order-none">
                        Status
                        <Select
                            className="mt-1"
                            value={status ?? ''}
                            onChange={(event) =>
                                performSearch(event.target.value)
                            }
                        >
                            <option value="">Semua status</option>
                            <option value="active">Aktif</option>
                            <option value="inactive">Tidak Aktif</option>
                        </Select>
                    </label>
                    <div className="order-first flex items-end gap-2 sm:order-none sm:min-w-40 sm:flex-1 sm:gap-3">
                        <label className="min-w-0 flex-1 text-sm text-zinc-600 dark:text-zinc-300">
                            Cari supplier
                            <Input
                                className="mt-1"
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="Nama, provinsi, atau kabupaten"
                                value={search}
                            />
                        </label>
                        <Button
                            type="submit"
                            aria-label="Cari supplier"
                            className="cursor-pointer"
                        >
                            <MagnifyingGlassIcon className="size-5" />
                        </Button>
                    </div>
                </form>

                {items.length > 0 && (
                    <>
                        <Table className="mt-8 [--gutter:theme(spacing.6)] lg:[--gutter:theme(spacing.10)]">
                            <TableHead>
                                <TableRow>
                                    <TableHeader>#</TableHeader>
                                    <TableHeader>Nama</TableHeader>
                                    <TableHeader>No. HP</TableHeader>
                                    <TableHeader>Email</TableHeader>
                                    <TableHeader>Alamat</TableHeader>
                                    <TableHeader>
                                        Provinsi / Kabupaten
                                    </TableHeader>
                                    <TableHeader>Status</TableHeader>
                                    <TableHeader className="w-px text-right">
                                        Aksi
                                    </TableHeader>
                                </TableRow>
                            </TableHead>
                            <TableBody>
                                {items.map((item, index) => {
                                    const itemsPerPage = meta.per_page;
                                    const startIndex =
                                        (meta.current_page - 1) * itemsPerPage;

                                    return (
                                        <TableRow key={item.id}>
                                            <TableCell>
                                                {startIndex + index + 1}
                                            </TableCell>
                                            <TableCell className="text-zinc-500 dark:text-zinc-400">
                                                {item.name}
                                            </TableCell>
                                            <TableCell className="text-zinc-500 dark:text-zinc-400">
                                                {item.phone_number ?? '-'}
                                            </TableCell>
                                            <TableCell className="text-zinc-500 dark:text-zinc-400">
                                                {item.email ?? '-'}
                                            </TableCell>
                                            <TableCell className="text-zinc-500 dark:text-zinc-400">
                                                {item.address
                                                    ? limitText(
                                                          item.address,
                                                          16,
                                                      )
                                                    : '-'}
                                            </TableCell>
                                            <TableCell className="text-zinc-500 dark:text-zinc-400">
                                                {item.province?.name ||
                                                item.regency?.name ? (
                                                    <>
                                                        {item.province?.name}{' '}
                                                        {item.province &&
                                                            item.regency &&
                                                            '/'}{' '}
                                                        {item.regency?.name}
                                                    </>
                                                ) : (
                                                    '-'
                                                )}
                                            </TableCell>
                                            <TableCell className="text-center text-zinc-500 dark:text-zinc-400">
                                                {item.status === 'active' ? (
                                                    <span className="inline-flex items-center rounded-md bg-green-50 px-2 py-1 text-xs font-medium text-green-700 ring-1 ring-inset ring-green-600/20 dark:bg-green-500/10 dark:text-green-300 dark:ring-green-500/30">
                                                        Aktif
                                                    </span>
                                                ) : (
                                                    <span className="inline-flex items-center rounded-md bg-yellow-50 px-2 py-1 text-xs font-medium text-yellow-800 ring-1 ring-inset ring-yellow-600/20 dark:bg-yellow-500/10 dark:text-yellow-200 dark:ring-yellow-500/30">
                                                        Tidak Aktif
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell className="w-px text-right align-middle">
                                                <div className="inline-flex items-center gap-2">
                                                    <Button
                                                        outline
                                                        href={route(
                                                            'suppliers.show',
                                                            item.id,
                                                        )}
                                                        className="size-9 shrink-0 cursor-pointer !p-0"
                                                        aria-label="Lihat supplier"
                                                        title="Lihat supplier"
                                                    >
                                                        <EyeIcon
                                                            aria-hidden="true"
                                                            className="size-4"
                                                        />
                                                    </Button>
                                                    <Button
                                                        outline
                                                        href={route(
                                                            'suppliers.edit',
                                                            item.id,
                                                        )}
                                                        className="size-9 shrink-0 cursor-pointer !p-0"
                                                        aria-label="Edit supplier"
                                                        title="Edit supplier"
                                                    >
                                                        <PencilSquareIcon
                                                            aria-hidden="true"
                                                            className="size-4"
                                                        />
                                                    </Button>
                                                    <Button
                                                        outline
                                                        className="size-9 shrink-0 cursor-pointer !p-0 text-red-500"
                                                        aria-label="Hapus supplier"
                                                        title="Hapus supplier"
                                                        onClick={() =>
                                                            handleOpenDeleteDialog(
                                                                item.id,
                                                            )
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

                        {meta.total_items > meta.per_page && (
                            <Pagination className="mt-6">
                                <PaginationPrevious
                                    href={
                                        meta.current_page > 1
                                            ? pageHref(meta.current_page - 1)
                                            : null
                                    }
                                />
                                <PaginationList>
                                    {paginationPages.map(
                                        ({ page, isCurrent }) => (
                                            <PaginationPage
                                                key={page}
                                                href={pageHref(page + 1)}
                                                current={isCurrent}
                                            >
                                                {page + 1}
                                            </PaginationPage>
                                        ),
                                    )}
                                </PaginationList>
                                <PaginationNext
                                    href={
                                        meta.current_page < meta.total_pages
                                            ? pageHref(meta.current_page + 1)
                                            : null
                                    }
                                />
                            </Pagination>
                        )}
                    </>
                )}

                {items.length === 0 && (
                    <div className="mt-20 border-l-4 border-yellow-400 bg-yellow-50 p-4 dark:bg-yellow-950/40">
                        <div className="flex">
                            <div className="flex-shrink-0">
                                <ExclamationTriangleIcon
                                    aria-hidden="true"
                                    className="h-5 w-5 text-yellow-400"
                                />
                            </div>
                            <div className="ml-3">
                                <p className="text-sm text-yellow-700 dark:text-yellow-200">
                                    {status || searchQuery
                                        ? 'Tidak ada supplier yang cocok dengan filter atau pencarian.'
                                        : 'Belum ada supplier.'}
                                </p>
                            </div>
                        </div>
                    </div>
                )}
            </AdminLayout>

            <Dialog
                open={isDeleteDialogOpen}
                onClose={() => setIsDeleteDialogOpen(false)}
            >
                <DialogTitle>Hapus Supplier?</DialogTitle>
                <DialogBody>
                    <p className="text-sm text-zinc-600 dark:text-zinc-300">
                        Yakin ingin menghapus supplier ini? Semua produk yang
                        berasal dari supplier ini akan ditandai sebagai "
                        <b>Tanpa Supplier</b>". Tindakan ini tidak dapat
                        dibatalkan!
                    </p>
                </DialogBody>
                <DialogActions>
                    <Button
                        plain
                        className="cursor-pointer"
                        onClick={() => setIsDeleteDialogOpen(false)}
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
