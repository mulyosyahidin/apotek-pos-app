import { Head, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import BackButton from '@/Components/BackButton';
import { Heading } from '@/Components/Catalyst/heading';
import { Divider } from '@/Components/Catalyst/divider';
import DrugCategoryForm from './Components/DrugCategoryForm';

export default function DrugCategoriesCreate({ nextSortOrder }) {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        description: '',
        sort_order: nextSortOrder,
        is_active: true,
    });

    const submit = (e) => {
        e.preventDefault();

        post(route('drug-categories.store'));
    };

    return (
        <>
            <Head title="Tambah Kategori Obat" />

            <AdminLayout>
                <BackButton link={route('drug-categories.index')} />

                <div className="mt-10">
                    <Heading>Tambah Kategori Obat</Heading>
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
