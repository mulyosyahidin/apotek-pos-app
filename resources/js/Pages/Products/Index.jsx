import { Head, router, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import { Button } from '@/Components/Catalyst/button';
import { Heading } from '@/Components/Catalyst/heading';
import { Input } from '@/Components/Catalyst/input';
import { Select } from '@/Components/Catalyst/select';
import SupplierFilter from './Components/SupplierFilter';
import TypePrice from './Components/TypePrice';
import {
    EyeIcon,
    MagnifyingGlassIcon,
    PencilSquareIcon,
    TrashIcon,
    ExclamationTriangleIcon,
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
import {
    formatDate,
    formatRupiah,
    formatStockBreakdown,
    limitText,
} from '@/utils.js';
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

export default function ProductsIndex({
    items,
    meta,
    success,
    searchQuery,
    filters,
    statuses,
    suppliers,
    drugClasses,
    drugCategories,
    shelves,
    customerTypes,
}) {
    const { auth } = usePage().props;
    const isAdmin = auth.user.role === 'admin';

    const [search, setSearch] = useState(searchQuery ?? '');
    const perPage = meta.per_page;
    const queryParams = { ...filters, search: searchQuery, per_page: perPage };

    const performSearch = (changes = {}) => {
        router.get(
            route('products.index', {
                ...queryParams,
                search: search || undefined,
                ...changes,
            }),
        );
    };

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
        route('products.index', { ...queryParams, page });

    // delete action: start
    const [isDeleteDialogOpen, setIsDeleteDialogOpen] = useState(false);
    const [deleteId, setDeleteId] = useState(null);

    const handleOpenDeleteDialog = (id) => {
        setDeleteId(id);
        setIsDeleteDialogOpen(true);
    };

    const handleDelete = () => {
        router.delete(route('products.destroy', deleteId), {
            preserveScroll: true,
            onSuccess: () => {
                setIsDeleteDialogOpen(false);
            },
        });
    };
    // delete action: end

    return (
        <>
            <Head title="Produk" />

            <AdminLayout>
                <div className="flex items-center justify-between">
                    <div>
                        <Heading>Kelola Produk</Heading>
                    </div>
                    {isAdmin && (
                        <Button
                            href={route('products.create')}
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
                    className="mt-5 flex flex-col gap-3"
                    onSubmit={(event) => {
                        event.preventDefault();
                        performSearch();
                    }}
                >
                    <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                        <label className="min-w-0 text-sm text-zinc-600 dark:text-zinc-300">
                            Status Jual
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
                                {Object.entries(statuses).map(
                                    ([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ),
                                )}
                            </Select>
                        </label>
                        <label className="min-w-0 text-sm text-zinc-600 dark:text-zinc-300">
                            Stok
                            <Select
                                className="mt-1"
                                value={filters.stock ?? ''}
                                onChange={(event) =>
                                    performSearch({
                                        stock: event.target.value || undefined,
                                    })
                                }
                            >
                                <option value="">Semua stok</option>
                                <option value="available">Tersedia</option>
                                <option value="empty">Habis</option>
                            </Select>
                        </label>
                        <label className="col-span-2 min-w-0 text-sm text-zinc-600 dark:text-zinc-300 sm:col-span-1">
                            Tanggal Kedaluwarsa
                            <Select
                                className="mt-1"
                                value={filters.expiry ?? ''}
                                onChange={(event) =>
                                    performSearch({
                                        expiry: event.target.value || undefined,
                                    })
                                }
                            >
                                <option value="">Semua tanggal</option>
                                <option value="expired">
                                    Sudah kedaluwarsa
                                </option>
                                <option value="today">Hari ini</option>
                                <option value="soon">30 hari ke depan</option>
                                <option value="none">Tanpa tanggal</option>
                            </Select>
                        </label>
                        <label className="col-span-2 min-w-0 text-sm text-zinc-600 dark:text-zinc-300 sm:col-span-1">
                            Golongan Obat
                            <Select
                                className="mt-1"
                                value={filters.drug_class ?? ''}
                                onChange={(event) =>
                                    performSearch({
                                        drug_class:
                                            event.target.value || undefined,
                                    })
                                }
                            >
                                <option value="">Semua golongan</option>
                                <option value="none">
                                    Obat belum ada golongan
                                </option>
                                {drugClasses.map((drugClass) => (
                                    <option
                                        key={drugClass.id}
                                        value={drugClass.id}
                                    >
                                        {drugClass.name}
                                        {drugClass.is_active
                                            ? ''
                                            : ' (nonaktif)'}
                                    </option>
                                ))}
                            </Select>
                        </label>
                        <label className="col-span-2 min-w-0 text-sm text-zinc-600 dark:text-zinc-300 sm:col-span-1">
                            Kategori Obat
                            <Select
                                className="mt-1"
                                value={filters.drug_category ?? ''}
                                onChange={(event) =>
                                    performSearch({
                                        drug_category:
                                            event.target.value || undefined,
                                    })
                                }
                            >
                                <option value="">Semua kategori</option>
                                <option value="none">
                                    Obat belum ada kategori
                                </option>
                                {drugCategories.map((drugCategory) => (
                                    <option
                                        key={drugCategory.id}
                                        value={drugCategory.id}
                                    >
                                        {drugCategory.name}
                                        {drugCategory.is_active
                                            ? ''
                                            : ' (nonaktif)'}
                                    </option>
                                ))}
                            </Select>
                        </label>
                        <label className="col-span-2 min-w-0 text-sm text-zinc-600 dark:text-zinc-300 sm:col-span-1">
                            Etalase
                            <Select
                                className="mt-1"
                                value={filters.shelf ?? ''}
                                onChange={(event) =>
                                    performSearch({
                                        shelf: event.target.value || undefined,
                                    })
                                }
                            >
                                <option value="">Semua etalase</option>
                                <option value="none">Belum ada etalase</option>
                                {shelves.map((shelf) => (
                                    <option key={shelf.id} value={shelf.id}>
                                        {shelf.name}
                                        {shelf.is_active ? '' : ' (nonaktif)'}
                                    </option>
                                ))}
                            </Select>
                        </label>
                        <div className="col-span-2 min-w-0 sm:col-span-1">
                            <SupplierFilter
                                suppliers={suppliers}
                                value={filters.supplier}
                                onChange={(supplier) =>
                                    performSearch({
                                        supplier: supplier || undefined,
                                    })
                                }
                            />
                        </div>
                    </div>
                    <div className="contents sm:flex sm:items-end sm:gap-3">
                        <label className="order-last w-full shrink-0 text-sm text-zinc-600 dark:text-zinc-300 sm:order-none sm:w-24">
                            Per halaman
                            <Select
                                className="mt-1"
                                value={perPage}
                                onChange={(event) =>
                                    performSearch({
                                        per_page: event.target.value,
                                    })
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
                        <div className="order-first flex items-end gap-2 sm:order-none sm:min-w-0 sm:flex-1 sm:gap-3">
                            <label className="min-w-0 flex-1 text-sm text-zinc-600 dark:text-zinc-300">
                                Nama Produk
                                <Input
                                    className="mt-1"
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    placeholder="Cari produk"
                                    value={search}
                                />
                            </label>
                            <Button
                                type="submit"
                                aria-label="Cari produk"
                                className="cursor-pointer"
                            >
                                <MagnifyingGlassIcon className="size-5" />
                            </Button>
                        </div>
                    </div>
                </form>

                {items.length > 0 && (
                    <>
                        <Table className="mt-8 [--gutter:theme(spacing.6)] lg:[--gutter:theme(spacing.10)]">
                            <TableHead>
                                <TableRow>
                                    <TableHeader>#</TableHeader>
                                    <TableHeader>Nama</TableHeader>
                                    <TableHeader>Status</TableHeader>
                                    <TableHeader>Stock</TableHeader>
                                    {isAdmin && (
                                        <TableHeader>Harga Beli</TableHeader>
                                    )}
                                    <TableHeader>Harga Jual Umum</TableHeader>
                                    {customerTypes.map((type) => (
                                        <TableHeader key={type.id}>
                                            Harga Jual {type.name}
                                        </TableHeader>
                                    ))}
                                    <TableHeader>
                                        Tanggal Kedaluwarsa
                                    </TableHeader>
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
                                                {item.name
                                                    ? limitText(item.name, 20)
                                                    : ''}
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
                                            <TableCell className="text-zinc-500 dark:text-zinc-400">
                                                {item.stock} {item.unit?.name}
                                                {item.packages?.length > 0 && (
                                                    <span className="mt-1 block text-xs">
                                                        ={' '}
                                                        {formatStockBreakdown(
                                                            item.stock,
                                                            item.unit?.name,
                                                            item.packages.map(
                                                                (pkg) => ({
                                                                    unit: pkg
                                                                        .unit
                                                                        ?.name,
                                                                    factor: pkg.factor,
                                                                }),
                                                            ),
                                                        )}
                                                    </span>
                                                )}
                                            </TableCell>
                                            {isAdmin && (
                                                <TableCell className="text-zinc-500 dark:text-zinc-400">
                                                    {formatRupiah(
                                                        item.purchase_price,
                                                    )}
                                                </TableCell>
                                            )}
                                            <TableCell className="text-zinc-500 dark:text-zinc-400">
                                                {formatRupiah(
                                                    item.general_sell_price,
                                                )}
                                            </TableCell>
                                            {customerTypes.map((type) => (
                                                <TableCell
                                                    key={type.id}
                                                    className="text-zinc-500 dark:text-zinc-400"
                                                >
                                                    <TypePrice
                                                        product={item}
                                                        customerType={type}
                                                    />
                                                </TableCell>
                                            ))}
                                            <TableCell className="text-zinc-500 dark:text-zinc-400">
                                                {item.expire_date
                                                    ? formatDate(
                                                          item.expire_date,
                                                      )
                                                    : '-'}
                                            </TableCell>
                                            <TableCell className="w-px text-right align-middle">
                                                <div className="inline-flex items-center gap-2">
                                                    <Button
                                                        outline={true}
                                                        href={route(
                                                            'products.show',
                                                            item.id,
                                                        )}
                                                        aria-label="Lihat produk"
                                                        title="Lihat produk"
                                                        className="size-9 shrink-0 cursor-pointer !p-0"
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
                                                                'products.edit',
                                                                item.id,
                                                            )}
                                                            aria-label="Edit produk"
                                                            title="Edit produk"
                                                            className="size-9 shrink-0 cursor-pointer !p-0"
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
                                                            aria-label="Hapus produk"
                                                            title="Hapus produk"
                                                            className="size-9 shrink-0 cursor-pointer !p-0 text-red-500"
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
                                    {Object.values(filters).some(Boolean) ||
                                    searchQuery
                                        ? 'Tidak ada produk yang cocok dengan filter atau pencarian.'
                                        : 'Belum ada produk.'}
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
                <DialogTitle>Hapus Produk?</DialogTitle>
                <DialogBody>
                    <p className="text-sm text-zinc-600 dark:text-zinc-300">
                        Yakin ingin menghapus produk ini? Tindakan ini tidak
                        dapat dibatalkan!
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
