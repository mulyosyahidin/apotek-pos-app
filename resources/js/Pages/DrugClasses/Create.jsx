import { Head, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import BackButton from '@/Components/BackButton';
import { Heading } from '@/Components/Catalyst/heading';
import { Divider } from '@/Components/Catalyst/divider';
import DrugClassForm from './Components/DrugClassForm';

export default function DrugClassesCreate({ nextSortOrder }) {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        description: '',
        sort_order: nextSortOrder,
        is_active: true,
    });

    const submit = (e) => {
        e.preventDefault();

        post(route('drug-classes.store'));
    };

    return (
        <>
            <Head title="Tambah Golongan Obat" />

            <AdminLayout>
                <BackButton link={route('drug-classes.index')} />

                <div className="mt-10">
                    <Heading>Tambah Golongan Obat</Heading>
                    <Divider className="my-10 mt-6" />

                    <DrugClassForm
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
