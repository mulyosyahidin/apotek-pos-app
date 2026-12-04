import { Head, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import BackButton from '@/Components/BackButton';
import { Heading } from '@/Components/Catalyst/heading';
import { Divider } from '@/Components/Catalyst/divider';
import UnitForm from './Components/UnitForm';

export default function UnitsEdit({ unit, success }) {
    const { data, setData, put, processing, errors } = useForm({
        name: unit.name,
        sort_order: unit.sort_order,
        is_active: unit.is_active,
    });

    const submit = (e) => {
        e.preventDefault();

        put(route('units.update', unit.id));
    };

    return (
        <>
            <Head title="Edit Satuan" />

            <AdminLayout>
                <BackButton link={route('units.index')} />

                <div className="mt-10">
                    <Heading>Edit Satuan</Heading>

                    {success && (
                        <div className="mt-2 text-sm font-medium text-green-600 dark:text-green-400">
                            {success}
                        </div>
                    )}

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
