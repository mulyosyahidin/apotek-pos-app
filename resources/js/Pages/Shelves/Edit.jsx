import { Head, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import BackButton from '@/Components/BackButton';
import { Heading } from '@/Components/Catalyst/heading';
import { Divider } from '@/Components/Catalyst/divider';
import ShelfForm from './Components/ShelfForm';

export default function ShelvesEdit({ shelf, success }) {
    const { data, setData, put, processing, errors } = useForm({
        name: shelf.name,
        description: shelf.description ?? '',
        sort_order: shelf.sort_order,
        is_active: shelf.is_active,
    });

    const submit = (e) => {
        e.preventDefault();

        put(route('shelves.update', shelf.id));
    };

    return (
        <>
            <Head title="Edit Etalase" />

            <AdminLayout>
                <BackButton link={route('shelves.index')} />

                <div className="mt-10">
                    <Heading>Edit Etalase</Heading>

                    {success && (
                        <div className="mt-2 text-sm font-medium text-green-600 dark:text-green-400">
                            {success}
                        </div>
                    )}

                    <Divider className="my-10 mt-6" />

                    <ShelfForm
                        data={data}
                        setData={setData}
                        errors={errors}
                        processing={processing}
                        onSubmit={submit}
                    />
                </div>
            </AdminLayout>
        </>
    );
}
