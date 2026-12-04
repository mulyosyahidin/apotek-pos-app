import { Head, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import BackButton from '@/Components/BackButton';
import { Heading } from '@/Components/Catalyst/heading';
import { Divider } from '@/Components/Catalyst/divider';
import DrugClassForm from './Components/DrugClassForm';

export default function DrugClassesEdit({ drugClass, success }) {
    const { data, setData, put, processing, errors } = useForm({
        name: drugClass.name,
        description: drugClass.description ?? '',
        sort_order: drugClass.sort_order,
        is_active: drugClass.is_active,
    });

    const submit = (e) => {
        e.preventDefault();

        put(route('drug-classes.update', drugClass.id));
    };

    return (
        <>
            <Head title="Edit Golongan Obat" />

            <AdminLayout>
                <BackButton link={route('drug-classes.index')} />

                <div className="mt-10">
                    <Heading>Edit Golongan Obat</Heading>

                    {success && (
                        <div className="mt-2 text-sm font-medium text-green-600 dark:text-green-400">
                            {success}
                        </div>
                    )}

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
