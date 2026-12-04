import { Head, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import BackButton from '@/Components/BackButton';
import { Heading } from '@/Components/Catalyst/heading';
import { Divider } from '@/Components/Catalyst/divider';
import PharmacistForm from './Components/PharmacistForm';

export default function PharmacistsCreate({ responsibleName }) {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        license_number: '',
        license_expires_at: '',
        phone_number: '',
        // The first pharmacist becomes the responsible one by default.
        is_responsible: !responsibleName,
        is_active: true,
    });

    const submit = (e) => {
        e.preventDefault();

        post(route('pharmacists.store'));
    };

    return (
        <>
            <Head title="Tambah Apoteker" />

            <AdminLayout>
                <BackButton link={route('pharmacists.index')} />

                <div className="mt-10">
                    <Heading>Tambah Apoteker</Heading>
                    <Divider className="my-10 mt-6" />

                    <PharmacistForm
                        data={data}
                        setData={setData}
                        errors={errors}
                        processing={processing}
                        onSubmit={submit}
                        responsibleName={responsibleName}
                    />
                </div>
            </AdminLayout>
        </>
    );
}
