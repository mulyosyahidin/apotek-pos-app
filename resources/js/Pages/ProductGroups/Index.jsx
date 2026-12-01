import { Head, router, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Button } from '@/Components/Catalyst/button';
import { Heading } from '@/Components/Catalyst/heading';
import { Input } from '@/Components/Catalyst/input';
import { Select } from '@/Components/Catalyst/select';
import {
    MagnifyingGlassIcon,
    EyeIcon,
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
import { productGroupCategory } from '@/utils.js';

export default function ProductGroupsIndex({
    items,
    meta,
    success,
    searchQuery,
    filters,
    categories,
    statuses,
}) {
    const { auth } = usePage().props;
    const isAdmin = auth.user.role === 'admin';

    const [search, setSearch] = useState(searchQuery ?? '');
    const perPage = meta.per_page;
    const queryParams = {
        search: searchQuery,
        category: filters.category,
        status: filters.status,
        per_page: perPage,
    };

    const performSearch = (changes = {}) => {
        router.get(
            route('product-groups.index', {
                ...queryParams,
                search: search || undefined,
                ...changes,
            }),
        );
    };

    // pagination: start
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
        route('product-groups.index', { ...queryParams, page });
    // pagination: end

    // delete action: start
    const [isDeleteDialogOpen, setIsDeleteDialogOpen] = useState(false);
    const [deleteId, setDeleteId] = useState(null);

    const handleOpenDeleteDialog = (id) => {
        setDeleteId(id);
        setIsDeleteDialogOpen(true);
    };

    const handleDelete = () => {
        router.delete(route('product-groups.destroy', deleteId), {
            preserveScroll: true,
            onSuccess: () => {
                setIsDeleteDialogOpen(false);
            },
        });
    };
    // delete action: end

    return (
        <>
            <Head title="Grup Produk" />

            <AdminLayout>
                <div className="flex items-center justify-between">
                    <div>
                        <Heading>Kelola Grup Produk</Heading>
                    </div>
                    {isAdmin && (
                        <Button
                            href={route('product-groups.create')}
                            className="cursor-pointer"
                        >
                            Tambah
                        </Button>
                    )}
                </div>

                {success && (
                    <div className="mt-2 text-sm font-medium text-green-600 dark:text-green-400">
                        {success}
                    </div>
                )}

                <form
                    className="mt-5 grid grid-cols-2 items-end gap-3 sm:flex sm:flex-wrap"
                    onSubmit={(event) => {
                        event.preventDefault();
                        performSearch();
                    }}
                >
                    <label className="col-span-2 text-sm text-zinc-600 dark:text-zinc-300 sm:col-span-1 sm:w-24">
                        Per halaman
                        <Select
                            className="mt-1"
                            value={perPage}
                            onChange={(event) =>
                                performSearch({ per_page: event.target.value })
                            }
                        >
                            {[...new Set([10, 25, 50, 100, perPage])]
                                .sort((a, b) => a - b)
                                .map((size) => (
                                    <option key={size} value={size}>
                                        {size}
                                    </option>
                                ))}
                        </Select>
                    </label>
                    <label className="min-w-0 text-sm text-zinc-600 dark:text-zinc-300 sm:min-w-36">
                        Kategori
                        <Select
                            className="mt-1"
                            value={filters.category ?? ''}
                            onChange={(event) =>
                                performSearch({
                                    category: event.target.value || undefined,
                                })
                            }
                        >
                            <option value="">Semua kategori</option>
                            {categories.map((category) => (
                                <option key={category} value={category}>
                                    {productGroupCategory(category)}
                                </option>
                            ))}
                            <option value="none">Tanpa kategori</option>
                        </Select>
                    </label>
                    <label className="min-w-0 text-sm text-zinc-600 dark:text-zinc-300 sm:min-w-32">
                        Status
                        <Select
                            className="mt-1"
                            value={filters.status ?? ''}
                            onChange={(event) =>
                                performSearch({
                                    status: event.target.value || undefined,
                                })
                            }
                        >
                            <option value="">Semua status</option>
                            {statuses.map((status) => (
                                <option key={status} value={status}>
                                    {status === 'active'
                                        ? 'Aktif'
                                        : 'Tidak Aktif'}
                                </option>
                            ))}
                        </Select>
                    </label>
                    <div className="order-first col-span-2 flex items-end gap-2 sm:order-none sm:min-w-40 sm:flex-1">
                        <label className="min-w-0 flex-1 text-sm text-zinc-600 dark:text-zinc-300">
                            Nama grup
                            <Input
                                className="mt-1"
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="Cari grup produk"
                                value={search}
                            />
                        </label>
                        <Button
                            type="submit"
                            aria-label="Cari grup produk"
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
                                    <TableHeader>Kategori</TableHeader>
                                    <TableHeader>Status</TableHeader>
                                    <TableHeader></TableHeader>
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
                                                {productGroupCategory(
                                                    item.category,
                                                )}
                                            </TableCell>
                                            <TableCell className="text-zinc-500 dark:text-zinc-400">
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
                                                            'product-groups.show',
                                                            item.id,
                                                        )}
                                                        className="size-9 shrink-0 cursor-pointer !p-0"
                                                        aria-label="Lihat grup produk"
                                                        title="Lihat grup produk"
                                                    >
                                                        <EyeIcon
                                                            aria-hidden="true"
                                                            className="size-4"
                                                        />
                                                    </Button>
                                                    {isAdmin && (
                                                        <Button
                                                            outline={true}
                                                            href={route(
                                                                'product-groups.edit',
                                                                item.id,
                                                            )}
                                                            className="size-9 shrink-0 cursor-pointer !p-0"
                                                            aria-label="Edit grup produk"
                                                            title="Edit grup produk"
                                                        >
                                                            <PencilSquareIcon
                                                                aria-hidden="true"
                                                                className="size-4"
                                                            />
                                                        </Button>
                                                    )}
                                                    {isAdmin && (
                                                        <Button
                                                            outline={true}
                                                            className="size-9 shrink-0 cursor-pointer !p-0 text-red-500"
                                                            aria-label="Hapus grup produk"
                                                            title="Hapus grup produk"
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
                                                    )}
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
                                    {filters.category ||
                                    filters.status ||
                                    searchQuery
                                        ? 'Tidak ada grup produk yang cocok dengan filter atau pencarian.'
                                        : 'Belum ada grup produk.'}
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
                <DialogTitle>Hapus Grup Produk?</DialogTitle>
                <DialogBody>
                    <p className="text-sm text-zinc-600 dark:text-zinc-300">
                        Yakin ingin menghapus grup produk ini? Produk dalam grup
                        ini tidak ikut terhapus, tetapi akan tampil tanpa grup.
                        Tindakan ini tidak dapat dibatalkan!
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
