import { Head, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import BackButton from '@/Components/BackButton';
import { Heading } from '@/Components/Catalyst/heading';
import { Divider } from '@/Components/Catalyst/divider';
import CustomerTypeForm from './Components/CustomerTypeForm';

export default function CustomerTypesEdit({ customerType, success }) {
    const { data, setData, put, processing, errors } = useForm({
        name: customerType.name,
        sort_order: customerType.sort_order,
        is_active: customerType.is_active,
    });

    const submit = (e) => {
        e.preventDefault();

        put(route('customer-types.update', customerType.id));
    };

    return (
        <>
            <Head title="Edit Tipe Pembeli" />

            <AdminLayout>
                <BackButton link={route('customer-types.index')} />

                <div className="mt-10">
                    <Heading>Edit Tipe Pembeli</Heading>

                    {success && (
                        <div className="mt-2 text-sm font-medium text-green-600 dark:text-green-400">
                            {success}
                        </div>
                    )}

                    <Divider className="my-10 mt-6" />

                    <CustomerTypeForm
                        data={data}
                        setData={setData}
                        errors={errors}
                        processing={processing}
                        onSubmit={submit}
                        isDefault={customerType.is_default}
                    />
                </div>
            </AdminLayout>
        </>
    );
}
