import { Head, useForm } from '@inertiajs/react';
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
import { Heading, Subheading } from '@/Components/Catalyst/heading';
import RelatedProducts from '@/Pages/Products/Components/RelatedProducts';

export default function SupplierShow({
    supplier,
    products,
    defaultReturnDays,
}) {
    const [isDeleteDialogOpen, setIsDeleteDialogOpen] = useState(false);
    const { delete: destroy, processing } = useForm();
    const isActive = supplier.status === 'active';
    const contactDetails = [
        { label: 'No. Telepon', value: supplier.phone_number },
        { label: 'Email', value: supplier.email },
        { label: 'Alamat', value: supplier.address },
        { label: 'Kabupaten/Kota', value: supplier.regency?.name },
        { label: 'Provinsi', value: supplier.province?.name },
        {
            label: 'Batas Retur',
            value: `${supplier.return_days_before_expiry ?? defaultReturnDays} hari sebelum kedaluwarsa${
                supplier.return_days_before_expiry === null ? ' (default)' : ''
            }`,
        },
    ];

    const handleDelete = () => {
        destroy(route('suppliers.destroy', supplier.id), {
            onSuccess: () => setIsDeleteDialogOpen(false),
        });
    };

    return (
        <>
            <Head title={supplier.name} />
            <AdminLayout>
                <div className="mx-auto max-w-5xl">
                    <BackButton link={route('suppliers.index')} />
                    <div className="mt-5 flex flex-wrap items-start justify-between gap-4">
                        <div className="flex min-w-0 flex-wrap items-center gap-2">
                            <Heading className="min-w-0 break-words">
                                {supplier.name}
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
                        <div className="flex flex-wrap gap-2">
                            <Button href={route('suppliers.edit', supplier.id)}>
                                Edit Supplier
                            </Button>
                            <Button
                                outline
                                className="!cursor-pointer !text-rose-700 dark:!text-rose-300"
                                onClick={() => setIsDeleteDialogOpen(true)}
                            >
                                Hapus
                            </Button>
                        </div>
                    </div>

                    <section className="mt-6 rounded-xl border border-zinc-950/10 p-4 dark:border-white/10 sm:p-5">
                        <Subheading>Kontak dan Alamat</Subheading>
                        <dl className="mt-4 grid gap-x-5 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
                            {contactDetails.map(({ label, value }) => (
                                <div key={label} className="min-w-0">
                                    <dt className="text-sm text-zinc-500 dark:text-zinc-400">
                                        {label}
                                    </dt>
                                    <dd className="mt-1 whitespace-pre-line break-words text-sm font-medium text-zinc-950 dark:text-white">
                                        {value || '—'}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </section>

                    <RelatedProducts
                        title="Produk dari Supplier"
                        emptyMessage="Belum ada produk dari supplier ini."
                        products={products}
                    />
                </div>
            </AdminLayout>

            <Dialog
                open={isDeleteDialogOpen}
                onClose={() => setIsDeleteDialogOpen(false)}
            >
                <DialogTitle>Hapus Supplier?</DialogTitle>
                <DialogBody>
                    <p className="break-words text-sm text-zinc-600 dark:text-zinc-300">
                        Hapus supplier <strong>{supplier.name}</strong>? Produk
                        dari supplier ini akan tampil tanpa supplier.
                    </p>
                </DialogBody>
                <DialogActions>
                    <Button plain onClick={() => setIsDeleteDialogOpen(false)}>
                        Batal
                    </Button>
                    <Button
                        color="rose"
                        onClick={handleDelete}
                        disabled={processing}
                    >
                        {processing ? 'Menghapus…' : 'Hapus Supplier'}
                    </Button>
                </DialogActions>
            </Dialog>
        </>
    );
}
