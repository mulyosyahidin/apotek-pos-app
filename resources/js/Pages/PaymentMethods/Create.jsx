import { Head, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import BackButton from '@/Components/BackButton';
import { Heading } from '@/Components/Catalyst/heading';
import { Divider } from '@/Components/Catalyst/divider';
import PaymentMethodForm from './Components/PaymentMethodForm';

export default function PaymentMethodsCreate({ nextSortOrder }) {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        gives_change: false,
        is_default: false,
        sort_order: nextSortOrder,
        is_active: true,
    });

    const submit = (e) => {
        e.preventDefault();

        post(route('payment-methods.store'));
    };

    return (
        <>
            <Head title="Tambah Metode Pembayaran" />

            <AdminLayout>
                <BackButton link={route('payment-methods.index')} />

                <div className="mt-10">
                    <Heading>Tambah Metode Pembayaran</Heading>
                    <Divider className="my-10 mt-6" />

                    <PaymentMethodForm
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
