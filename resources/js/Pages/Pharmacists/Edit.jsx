import { Head, useForm } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import BackButton from '@/Components/BackButton';
import { Heading } from '@/Components/Catalyst/heading';
import { Divider } from '@/Components/Catalyst/divider';
import PharmacistForm from './Components/PharmacistForm';

export default function PharmacistsEdit({
    pharmacist,
    responsibleName,
    success,
}) {
    const { data, setData, put, processing, errors } = useForm({
        name: pharmacist.name,
        license_number: pharmacist.license_number,
        license_expires_at: pharmacist.license_expires_at ?? '',
        phone_number: pharmacist.phone_number ?? '',
        is_responsible: pharmacist.is_responsible,
        is_active: pharmacist.is_active,
    });

    const submit = (e) => {
        e.preventDefault();

        put(route('pharmacists.update', pharmacist.id));
    };

    return (
        <>
            <Head title="Edit Apoteker" />

            <AdminLayout>
                <BackButton link={route('pharmacists.index')} />

                <div className="mt-10">
                    <Heading>Edit Apoteker</Heading>

                    {success && (
                        <div className="mt-2 text-sm font-medium text-green-600 dark:text-green-400">
                            {success}
                        </div>
                    )}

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
