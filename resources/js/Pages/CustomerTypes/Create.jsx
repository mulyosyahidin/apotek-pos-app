import { Head, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import BackButton from '@/Components/BackButton';
import { Heading } from '@/Components/Catalyst/heading';
import { Divider } from '@/Components/Catalyst/divider';
import CustomerTypeForm from './Components/CustomerTypeForm';

export default function CustomerTypesCreate({ nextSortOrder }) {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        sort_order: nextSortOrder,
        is_active: true,
    });

    const submit = (e) => {
        e.preventDefault();

        post(route('customer-types.store'));
    };

    return (
        <>
            <Head title="Tambah Tipe Pembeli" />

            <AdminLayout>
                <BackButton link={route('customer-types.index')} />

                <div className="mt-10">
                    <Heading>Tambah Tipe Pembeli</Heading>
                    <Divider className="my-10 mt-6" />

                    <CustomerTypeForm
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
