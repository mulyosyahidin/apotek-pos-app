import { Link } from '@inertiajs/react';
import { Subheading } from '@/Components/Catalyst/heading';
import {
    Pagination,
    PaginationNext,
    PaginationPrevious,
} from '@/Components/Catalyst/pagination';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/Catalyst/table';
import { formatRupiah } from '@/utils.js';

export default function RelatedProducts({ title, emptyMessage, products }) {
    return (
        <section className="mt-6 min-w-0 rounded-xl border border-zinc-950/10 p-4 dark:border-white/10 sm:p-5">
            <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                <Subheading>{title}</Subheading>
                <p className="text-sm text-zinc-500 dark:text-zinc-400">
                    {products.total} produk
                </p>
            </div>
            {products.data.length > 0 ? (
                <Table className="mt-3 [--gutter:0px]" dense>
                    <TableHead>
                        <TableRow>
                            <TableHeader>Nama Produk</TableHeader>
                            <TableHeader>Status Jual</TableHeader>
                            <TableHeader>Stok</TableHeader>
                            <TableHeader className="text-right">
                                Harga Jual Umum
                            </TableHeader>
                        </TableRow>
                    </TableHead>
                    <TableBody>
                        {products.data.map((product) => (
                            <TableRow key={product.id}>
                                <TableCell className="whitespace-normal">
                                    <Link
                                        href={route(
                                            'products.show',
                                            product.id,
                                        )}
                                        className="font-medium text-blue-700 hover:underline dark:text-blue-400"
                                    >
                                        {product.name || 'Produk tanpa nama'}
                                    </Link>
                                </TableCell>
                                <TableCell>
                                    {product.status === 'active'
                                        ? 'Aktif'
                                        : 'Tidak Aktif'}
                                </TableCell>
                                <TableCell>
                                    {product.stock} {product.unit}
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {product.general_sell_price == null
                                        ? '—'
                                        : formatRupiah(
                                              product.general_sell_price,
                                          )}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            ) : (
                <p className="mt-3 text-sm text-zinc-500 dark:text-zinc-400">
                    {products.total === 0
                        ? emptyMessage
                        : 'Tidak ada produk di halaman ini.'}
                </p>
            )}

            {products.last_page > 1 && (
                <Pagination aria-label={title} className="mt-4 items-center">
                    <PaginationPrevious href={products.prev_page_url}>
                        Sebelumnya
                    </PaginationPrevious>
                    <span className="text-center text-sm text-zinc-500 dark:text-zinc-400">
                        {products.current_page} / {products.last_page}
                    </span>
                    <PaginationNext href={products.next_page_url}>
                        Berikutnya
                    </PaginationNext>
                </Pagination>
            )}
        </section>
    );
}
