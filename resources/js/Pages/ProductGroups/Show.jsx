import { Head, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AdminLayout from '@/Layouts/AdminLayout';
import BackButton from '@/Components/BackButton';
import { Button } from '@/Components/Catalyst/button';
import {
    Dialog,
    DialogActions,
    DialogBody,
    DialogTitle,
} from '@/Components/Catalyst/dialog';
import { Heading } from '@/Components/Catalyst/heading';
import RelatedProducts from '@/Pages/Products/Components/RelatedProducts';
import { productGroupCategory } from '@/utils.js';

export default function ProductGroupShow({ productGroup, products }) {
    const { auth } = usePage().props;
    const isAdmin = auth.user.role === 'admin';
    const isActive = productGroup.status === 'active';
    const [isDeleteDialogOpen, setIsDeleteDialogOpen] = useState(false);
    const { delete: destroy, processing } = useForm({ from_detail: true });

    const handleDelete = () => {
        destroy(route('product-groups.destroy', productGroup.id), {
            onSuccess: () => setIsDeleteDialogOpen(false),
        });
    };

    return (
        <>
            <Head title={productGroup.name} />
            <AdminLayout>
                <div className="mx-auto max-w-5xl">
                    <BackButton link={route('product-groups.index')} />

                    <div className="mt-5 flex flex-wrap items-start justify-between gap-4">
                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <Heading className="min-w-0 break-words">
                                    {productGroup.name}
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
                            <p className="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                                {productGroup.category
                                    ? productGroupCategory(
                                          productGroup.category,
                                      )
                                    : 'Tanpa kategori'}
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {isAdmin && (
                                <Button
                                    href={route(
                                        'product-groups.edit',
                                        productGroup.id,
                                    )}
                                >
                                    Edit Grup Produk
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

                    <RelatedProducts
                        title="Produk dalam Grup"
                        emptyMessage="Belum ada produk dalam grup ini."
                        products={products}
                    />
                </div>
            </AdminLayout>

            {isAdmin && (
                <Dialog
                    open={isDeleteDialogOpen}
                    onClose={() => setIsDeleteDialogOpen(false)}
                >
                    <DialogTitle>Hapus Grup Produk?</DialogTitle>
                    <DialogBody>
                        <p className="break-words text-sm text-zinc-600 dark:text-zinc-300">
                            Hapus grup <strong>{productGroup.name}</strong>?
                            Produk di dalamnya akan tampil tanpa grup.
                        </p>
                    </DialogBody>
                    <DialogActions>
                        <Button
                            plain
                            onClick={() => setIsDeleteDialogOpen(false)}
                        >
                            Batal
                        </Button>
                        <Button
                            color="rose"
                            onClick={handleDelete}
                            disabled={processing}
                        >
                            {processing ? 'Menghapus…' : 'Hapus Grup'}
                        </Button>
                    </DialogActions>
                </Dialog>
            )}
        </>
    );
}
