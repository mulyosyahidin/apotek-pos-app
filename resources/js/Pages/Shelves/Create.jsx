import { Head, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import BackButton from '@/Components/BackButton';
import { Heading } from '@/Components/Catalyst/heading';
import { Divider } from '@/Components/Catalyst/divider';
import ShelfForm from './Components/ShelfForm';

export default function ShelvesCreate({ nextSortOrder }) {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        description: '',
        sort_order: nextSortOrder,
        is_active: true,
    });

    const submit = (e) => {
        e.preventDefault();

        post(route('shelves.store'));
    };

    return (
        <>
            <Head title="Tambah Etalase" />

            <AdminLayout>
                <BackButton link={route('shelves.index')} />

                <div className="mt-10">
                    <Heading>Tambah Etalase</Heading>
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
