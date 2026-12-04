import { Head, router, useForm, usePage } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import BackButton from '@/Components/BackButton';
import { Heading, Subheading } from '@/Components/Catalyst/heading';
import { Select } from '@/Components/Catalyst/select';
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
    isExpired,
    productGroupCategory,
} from '@/utils.js';
import { Button } from '@/Components/Catalyst/button';
import TypePrice from '@/Pages/Products/Components/TypePrice';
import SplitBaseUnitDialog from '@/Pages/Products/Components/SplitBaseUnitDialog';
import { useMemo, useState } from 'react';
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

const detailCardClass =
    'min-w-0 rounded-xl border border-zinc-950/10 p-4 dark:border-white/10 sm:p-5';

function DetailValue({ label, children, prominent = false }) {
    return (
        <div className={prominent ? detailCardClass : 'min-w-0'}>
            <dt className="text-sm text-zinc-500 dark:text-zinc-400">
                {label}
            </dt>
            <dd
                className={`mt-1 break-words text-zinc-950 dark:text-white ${prominent ? 'text-lg font-semibold tabular-nums' : 'text-sm font-medium'}`}
            >
                {children}
            </dd>
        </div>
    );
}

function DetailSection({ title, children, layout = 'space-y-3' }) {
    return (
        <section className={detailCardClass}>
            <Subheading>{title}</Subheading>
            <dl className={`mt-4 ${layout}`}>{children}</dl>
        </section>
    );
}

function displayPrice(price) {
    return price != null && price !== '' ? formatRupiah(price) : '—';
}

export default function ProductShow({
    product,
    batches,
    stockHistories,
    stockType,
    stockTypes,
    customerTypes,
    stockBreakdown,
    splitUnits = [],
    openEvents = [],
    success,
}) {
    const { auth } = usePage().props;
    const isAdmin = auth.user.role === 'admin';
    const isActive = product.status === 'active';
    const expired = isExpired(product.expire_date);

    const { delete: destroy, processing } = useForm();
    const [isDeleteDialogOpen, setIsDeleteDialogOpen] = useState(false);
    const [isSplitDialogOpen, setIsSplitDialogOpen] = useState(false);
    const canViewStockHistories = Boolean(stockHistories);

    // Keep the type filter in the pagination links.
    const stockPageUrl = (page) => {
        const params = new URLSearchParams({ stock_page: page });

        if (stockType) {
            params.set('stock_type', stockType);
        }

        return `?${params.toString()}`;
    };

    const handleStockTypeChange = (e) => {
        const value = e.target.value;

        router.get(
            route('products.show', product.id),
            value ? { stock_type: value } : {},
            { preserveScroll: true, preserveState: true },
        );
    };

    const paginationPages = useMemo(() => {
        if (!stockHistories) {
            return [];
        }

        const totalPages = stockHistories.meta.total_pages;
        const currentPage = stockHistories.meta.current_page;
        const pages = [];

        const lowerBound = Math.max(1, currentPage - 3);
        const upperBound = Math.min(totalPages, currentPage + 3);

        for (let page = lowerBound; page <= upperBound; page++) {
            pages.push({
                page,
                isCurrent: currentPage === page,
            });
        }

        return pages;
    }, [stockHistories]);

    const handleDelete = () => {
        destroy(route('products.destroy', product.id), {
            onSuccess: () => {
                setIsDeleteDialogOpen(false);
            },
        });
    };

    return (
        <>
            <Head title={product.name} />

            <AdminLayout>
                <BackButton link={route('products.index')} />

                <div className="mt-5 flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-2">
                            <Heading className="min-w-0 break-words">
                                {product.name || 'Detail Produk'}
                            </Heading>
                            <span
                                className={`rounded-md px-2 py-1 text-xs font-medium ring-1 ring-inset ${
                                    isActive
                                        ? 'bg-green-50 text-green-700 ring-green-600/20 dark:bg-green-500/10 dark:text-green-300 dark:ring-green-500/30'
                                        : 'bg-yellow-50 text-yellow-800 ring-yellow-600/20 dark:bg-yellow-500/10 dark:text-yellow-200 dark:ring-yellow-500/30'
                                }`}
                            >
                                {isActive ? 'Aktif' : 'Tidak Aktif'}
                            </span>
                        </div>
                        {product.type && (
                            <p className="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                                {productGroupCategory(product.type)}
                                {product.type === 'obat' &&
                                    ` · ${product.drug_class?.name ?? 'Golongan belum ditentukan'} · ${product.drug_category?.name ?? 'Kategori belum ditentukan'}`}
                            </p>
                        )}
                    </div>

                    <div className="flex gap-2">
                        {isAdmin && (
                            <Button
                                href={route('products.edit', product.id)}
                                className="cursor-pointer"
                            >
                                Edit Produk
                            </Button>
                        )}
                        {isAdmin && (
                            <Button
                                outline
                                className="cursor-pointer"
                                onClick={() => setIsSplitDialogOpen(true)}
                            >
                                Pecah Satuan Dasar
                            </Button>
                        )}
                        {isAdmin && (
                            <Button
                                outline
                                className="!cursor-pointer !text-rose-700 dark:!text-rose-300"
                                onClick={() => setIsDeleteDialogOpen(true)}
                            >
                                Hapus
                            </Button>
                        )}
                    </div>
                </div>

                {success && (
                    <p
                        role="status"
                        className="mt-4 text-sm font-medium text-green-600 dark:text-green-400"
                    >
                        {success}
                    </p>
                )}

                <dl
                    className="mt-6 grid gap-4 sm:grid-cols-2"
                    aria-label="Ringkasan produk"
                >
                    <DetailValue label="Stok" prominent>
                        {product.stock}
                        {product.unit && ` ${product.unit.name}`}
                        {stockBreakdown && (
                            <span className="mt-1 block text-xs font-normal text-zinc-500 dark:text-zinc-400">
                                = {stockBreakdown}
                            </span>
                        )}
                    </DetailValue>
                    <DetailValue label="Tanggal Kedaluwarsa" prominent>
                        <span
                            className={
                                expired
                                    ? 'text-red-700 dark:text-red-400'
                                    : undefined
                            }
                        >
                            {product.expire_date
                                ? formatDate(product.expire_date)
                                : '—'}
                        </span>
                        {expired && (
                            <span className="mt-1 block text-xs font-medium text-red-700 dark:text-red-400">
                                Kedaluwarsa
                            </span>
                        )}
                    </DetailValue>
                </dl>

                <div className="mt-4 grid gap-4 lg:grid-cols-3">
                    <DetailSection
                        title="Harga"
                        layout="grid grid-cols-2 gap-x-4 gap-y-3 [&>div:first-child]:col-span-2"
                    >
                        {isAdmin && (
                            <DetailValue label="Harga Beli">
                                {displayPrice(product.purchase_price)}
                            </DetailValue>
                        )}
                        <DetailValue label="Harga Jual Umum">
                            {displayPrice(product.general_sell_price)}
                        </DetailValue>
                        {customerTypes.map((type) => (
                            <DetailValue
                                key={type.id}
                                label={`Harga Jual ${type.name}`}
                            >
                                <TypePrice
                                    product={product}
                                    customerType={type}
                                />
                            </DetailValue>
                        ))}
                    </DetailSection>
                    <DetailSection title="Grup Produk dan Supplier">
                        <DetailValue label="Grup Produk">
                            {product.product_group
                                ? `${product.product_group.name} (${productGroupCategory(product.product_group.category)})`
                                : '—'}
                        </DetailValue>
                        <DetailValue label="Supplier Utama">
                            {product.supplier?.name || '—'}
                        </DetailValue>
                        <DetailValue
                            label={`Semua Supplier (${product.suppliers.length})`}
                        >
                            {product.suppliers.length === 0 ? (
                                '—'
                            ) : (
                                <ul className="space-y-1">
                                    {product.suppliers.map((supplier) => (
                                        <li key={supplier.id}>
                                            {supplier.name}
                                            <span className="block text-xs font-normal text-zinc-500 dark:text-zinc-400">
                                                {supplier.pivot.last_received_at
                                                    ? `Terakhir menerima ${formatDate(supplier.pivot.last_received_at)}`
                                                    : 'Belum ada penerimaan'}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </DetailValue>
                    </DetailSection>
                    <DetailSection title="Lokasi">
                        <DetailValue label="Etalase">
                            {product.shelves.length === 0
                                ? 'Belum ditandai'
                                : product.shelves
                                      .map((shelf) => shelf.name)
                                      .join(', ')}
                        </DetailValue>
                    </DetailSection>
                    <DetailSection title="Kode Produk">
                        <DetailValue label="No. Batch Terakhir">
                            {product.batch_number || '—'}
                        </DetailValue>
                        <DetailValue label="No. PBF">
                            {product.pbf_number || '—'}
                        </DetailValue>
                        <DetailValue label="Barcode">
                            {product.barcode_content || '—'}
                        </DetailValue>
                    </DetailSection>
                </div>

                {product.packages.length > 0 && (
                    <section className={`mt-4 ${detailCardClass}`}>
                        <Subheading>
                            Kemasan ({product.packages.length})
                        </Subheading>
                        <p className="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                            Satuan lain untuk produk ini. Stok tetap dihitung
                            dalam satuan dasar ({product.unit?.name}).
                        </p>
                        <Table className="mt-4 [--gutter:theme(spacing.4)] sm:[--gutter:theme(spacing.5)]">
                            <TableHead>
                                <TableRow>
                                    <TableHeader>Satuan</TableHeader>
                                    <TableHeader className="text-right">
                                        Isi
                                    </TableHeader>
                                    <TableHeader className="text-right">
                                        Harga Jual Umum
                                    </TableHeader>
                                    {customerTypes.map((type) => (
                                        <TableHeader
                                            key={type.id}
                                            className="text-right"
                                        >
                                            Harga {type.name}
                                        </TableHeader>
                                    ))}
                                    <TableHeader>Status</TableHeader>
                                </TableRow>
                            </TableHead>
                            <TableBody>
                                {product.packages.map((pkg) => (
                                    <TableRow key={pkg.id}>
                                        <TableCell className="font-medium">
                                            {pkg.unit?.name}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {pkg.factor.toLocaleString('id-ID')}{' '}
                                            {product.unit?.name}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {displayPrice(
                                                pkg.general_sell_price,
                                            )}
                                        </TableCell>
                                        {customerTypes.map((type) => (
                                            <TableCell
                                                key={type.id}
                                                className="text-right tabular-nums"
                                            >
                                                <TypePrice
                                                    product={pkg}
                                                    customerType={type}
                                                />
                                            </TableCell>
                                        ))}
                                        <TableCell>
                                            {pkg.is_active
                                                ? 'Aktif'
                                                : 'Tidak Aktif'}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </section>
                )}

                <section className={`mt-4 ${detailCardClass}`}>
                    <Subheading>Batch ({batches.length})</Subheading>
                    <p className="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                        Urutan sesuai urutan penjualan (FEFO): yang paling cepat
                        kedaluwarsa terjual lebih dulu, batch yang sudah
                        kedaluwarsa dipakai terakhir. Batch dengan stok 0 tidak
                        ditampilkan.
                    </p>
                    {batches.length === 0 ? (
                        <p className="mt-4 text-sm text-zinc-500 dark:text-zinc-400">
                            Tidak ada batch yang berstok.
                        </p>
                    ) : (
                        <Table className="mt-4 [--gutter:theme(spacing.4)] sm:[--gutter:theme(spacing.5)]">
                            <TableHead>
                                <TableRow>
                                    <TableHeader>#</TableHeader>
                                    <TableHeader>No. Batch</TableHeader>
                                    <TableHeader>Kedaluwarsa</TableHeader>
                                    <TableHeader className="text-right">
                                        Stok
                                    </TableHeader>
                                    {isAdmin && (
                                        <TableHeader className="text-right">
                                            Harga Beli
                                        </TableHeader>
                                    )}
                                    <TableHeader>Masuk</TableHeader>
                                </TableRow>
                            </TableHead>
                            <TableBody>
                                {batches.map((batch, index) => {
                                    const batchExpired = isExpired(
                                        batch.expire_date,
                                    );

                                    return (
                                        <TableRow key={batch.id}>
                                            <TableCell className="text-zinc-500 dark:text-zinc-400">
                                                {index + 1}
                                            </TableCell>
                                            <TableCell className="font-medium">
                                                {batch.batch_number || '—'}
                                                {index === 0 && (
                                                    <span className="ml-2 inline-flex items-center rounded-md bg-blue-50 px-2 py-0.5 text-xs font-medium text-blue-700 ring-1 ring-inset ring-blue-600/20 dark:bg-blue-500/10 dark:text-blue-300 dark:ring-blue-500/30">
                                                        Terjual berikutnya
                                                    </span>
                                                )}
                                            </TableCell>
                                            <TableCell
                                                className={
                                                    batchExpired
                                                        ? 'font-medium text-red-700 dark:text-red-400'
                                                        : undefined
                                                }
                                            >
                                                {batch.expire_date
                                                    ? formatDate(
                                                          batch.expire_date,
                                                      )
                                                    : '—'}
                                                {batchExpired &&
                                                    ' (kedaluwarsa)'}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {batch.stock}
                                                {product.unit &&
                                                    ` ${product.unit.name}`}
                                            </TableCell>
                                            {isAdmin && (
                                                <TableCell className="text-right tabular-nums">
                                                    {displayPrice(
                                                        batch.purchase_price,
                                                    )}
                                                </TableCell>
                                            )}
                                            <TableCell className="text-zinc-500 dark:text-zinc-400">
                                                {formatDate(batch.created_at)}
                                            </TableCell>
                                        </TableRow>
                                    );
                                })}
                            </TableBody>
                        </Table>
                    )}
                </section>

                {canViewStockHistories && (
                    <>
                        <div className="mt-8 flex flex-wrap items-center justify-between gap-4">
                            <Heading level={2}>Riwayat Stok</Heading>
                            <div className="flex items-center gap-2">
                                <label
                                    htmlFor="stock-type"
                                    className="text-sm text-zinc-500 dark:text-zinc-400"
                                >
                                    Jenis
                                </label>
                                <Select
                                    id="stock-type"
                                    value={stockType ?? ''}
                                    onChange={handleStockTypeChange}
                                >
                                    <option value="">Semua</option>
                                    {Object.entries(stockTypes ?? {}).map(
                                        ([value, label]) => (
                                            <option key={value} value={value}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </Select>
                            </div>
                        </div>

                        <Table className="mt-8 [--gutter:theme(spacing.6)] lg:[--gutter:theme(spacing.10)]">
                            <TableHead>
                                <TableRow>
                                    <TableHeader>#</TableHeader>
                                    <TableHeader>Pengguna</TableHeader>
                                    <TableHeader>Stok Sebelumnya</TableHeader>
                                    <TableHeader>Stok Baru</TableHeader>
                                    <TableHeader>Perubahan</TableHeader>
                                    <TableHeader>Keterangan</TableHeader>
                                    <TableHeader>Tanggal</TableHeader>
                                </TableRow>
                            </TableHead>
                            <TableBody>
                                {stockHistories.items.length > 0 ? (
                                    stockHistories.items.map(
                                        (history, index) => (
                                            <TableRow key={history.id}>
                                                <TableCell>
                                                    {(stockHistories.meta
                                                        .current_page -
                                                        1) *
                                                        stockHistories.meta
                                                            .per_page +
                                                        index +
                                                        1}
                                                </TableCell>
                                                <TableCell>
                                                    {history.user.name}
                                                </TableCell>
                                                <TableCell>
                                                    {history.stock_before}
                                                </TableCell>
                                                <TableCell>
                                                    {history.stock_after}
                                                </TableCell>
                                                <TableCell
                                                    className={
                                                        history.stock_change > 0
                                                            ? 'font-medium text-green-600 dark:text-green-400'
                                                            : history.stock_change <
                                                                0
                                                              ? 'font-medium text-red-600 dark:text-red-400'
                                                              : undefined
                                                    }
                                                >
                                                    {history.stock_change > 0
                                                        ? `+${history.stock_change}`
                                                        : history.stock_change <
                                                            0
                                                          ? `−${Math.abs(history.stock_change)}`
                                                          : history.stock_change}
                                                </TableCell>
                                                <TableCell>
                                                    {history.description}
                                                </TableCell>
                                                <TableCell>
                                                    {formatDate(
                                                        history.created_at,
                                                    )}
                                                </TableCell>
                                            </TableRow>
                                        ),
                                    )
                                ) : (
                                    <TableRow>
                                        <TableCell
                                            colSpan={7}
                                            className="text-center"
                                        >
                                            Tidak ada riwayat stok
                                        </TableCell>
                                    </TableRow>
                                )}
                            </TableBody>
                        </Table>

                        {stockHistories.meta.total_items >
                            stockHistories.meta.per_page && (
                            <Pagination className="mt-6">
                                <PaginationPrevious
                                    href={
                                        stockHistories.meta.current_page > 1
                                            ? stockPageUrl(
                                                  stockHistories.meta
                                                      .current_page - 1,
                                              )
                                            : null
                                    }
                                />
                                <PaginationList>
                                    {paginationPages.map(
                                        ({ page, isCurrent }) => (
                                            <PaginationPage
                                                key={page}
                                                href={stockPageUrl(page)}
                                                current={isCurrent}
                                            >
                                                {page}
                                            </PaginationPage>
                                        ),
                                    )}
                                </PaginationList>
                                <PaginationNext
                                    href={
                                        stockHistories.meta.current_page <
                                        stockHistories.meta.total_pages
                                            ? stockPageUrl(
                                                  stockHistories.meta
                                                      .current_page + 1,
                                              )
                                            : null
                                    }
                                />
                            </Pagination>
                        )}
                    </>
                )}
            </AdminLayout>

            {isAdmin && (
                <SplitBaseUnitDialog
                    open={isSplitDialogOpen}
                    onClose={() => setIsSplitDialogOpen(false)}
                    product={product}
                    units={splitUnits}
                    openEvents={openEvents}
                />
            )}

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
                        disabled={processing}
                    >
                        Hapus
                    </Button>
                </DialogActions>
            </Dialog>
        </>
    );
}
