import { Head, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import BackButton from '@/Components/BackButton';
import { Heading } from '@/Components/Catalyst/heading';
import { Divider } from '@/Components/Catalyst/divider';
import UnitForm from './Components/UnitForm';

export default function UnitsCreate({ nextSortOrder }) {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        sort_order: nextSortOrder,
        is_active: true,
    });

    const submit = (e) => {
        e.preventDefault();

        post(route('units.store'));
    };

    return (
        <>
            <Head title="Tambah Satuan" />

            <AdminLayout>
                <BackButton link={route('units.index')} />

                <div className="mt-10">
                    <Heading>Tambah Satuan</Heading>
                    <Divider className="my-10 mt-6" />

                    <UnitForm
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
