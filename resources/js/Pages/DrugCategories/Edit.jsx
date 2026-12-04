import { Head, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import BackButton from '@/Components/BackButton';
import { Heading } from '@/Components/Catalyst/heading';
import { Divider } from '@/Components/Catalyst/divider';
import DrugCategoryForm from './Components/DrugCategoryForm';

export default function DrugCategoriesEdit({ drugCategory, success }) {
    const { data, setData, put, processing, errors } = useForm({
        name: drugCategory.name,
        description: drugCategory.description ?? '',
        sort_order: drugCategory.sort_order,
        is_active: drugCategory.is_active,
    });

    const submit = (e) => {
        e.preventDefault();

        put(route('drug-categories.update', drugCategory.id));
    };

    return (
        <>
            <Head title="Edit Kategori Obat" />

            <AdminLayout>
                <BackButton link={route('drug-categories.index')} />

                <div className="mt-10">
                    <Heading>Edit Kategori Obat</Heading>

                    {success && (
                        <div className="mt-2 text-sm font-medium text-green-600 dark:text-green-400">
                            {success}
                        </div>
                    )}

                    <Divider className="my-10 mt-6" />

                    <DrugCategoryForm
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
