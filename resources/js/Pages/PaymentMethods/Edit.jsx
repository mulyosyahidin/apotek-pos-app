import { Head, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import BackButton from '@/Components/BackButton';
import { Heading } from '@/Components/Catalyst/heading';
import { Divider } from '@/Components/Catalyst/divider';
import PaymentMethodForm from './Components/PaymentMethodForm';

export default function PaymentMethodsEdit({ paymentMethod, success }) {
    const { data, setData, put, processing, errors } = useForm({
        name: paymentMethod.name,
        gives_change: paymentMethod.gives_change,
        is_default: paymentMethod.is_default,
        sort_order: paymentMethod.sort_order,
        is_active: paymentMethod.is_active,
    });

    const submit = (e) => {
        e.preventDefault();

        put(route('payment-methods.update', paymentMethod.id));
    };

    return (
        <>
            <Head title="Edit Metode Pembayaran" />

            <AdminLayout>
                <BackButton link={route('payment-methods.index')} />

                <div className="mt-10">
                    <Heading>Edit Metode Pembayaran</Heading>

                    {success && (
                        <div className="mt-2 text-sm font-medium text-green-600 dark:text-green-400">
                            {success}
                        </div>
                    )}

                    <Divider className="my-10 mt-6" />

                    <PaymentMethodForm
                        data={data}
                        setData={setData}
                        errors={errors}
                        processing={processing}
                        onSubmit={submit}
                        wasDefault={paymentMethod.is_default}
                    />
                </div>
            </AdminLayout>
        </>
    );
}
