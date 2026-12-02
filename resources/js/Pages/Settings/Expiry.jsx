import { Head, useForm } from '@inertiajs/react';
import { Divider } from '@/Components/Catalyst/divider';
import { Input } from '@/Components/Catalyst/input';
import InputError from '@/Components/InputError';
import { GroupHeader, SettingRow } from '@/Components/Settings/Fields';
import SaveBar from '@/Components/Settings/SaveBar';
import SettingsShell from '@/Components/Settings/SettingsShell';

export default function ExpirySettings({
    defaultReturnDays,
    maxReturnDays,
    success,
}) {
    const { data, setData, put, processing, errors } = useForm({
        default_return_days: defaultReturnDays,
    });

    const submit = (e) => {
        e.preventDefault();
        put(route('settings.expiry.update'), { preserveScroll: true });
    };

    return (
        <>
            <Head title="Pengaturan Kedaluwarsa" />

            <SettingsShell success={success}>
                <form onSubmit={submit}>
                    <GroupHeader
                        title="Kedaluwarsa"
                        description="Dipakai halaman Pantau Kedaluwarsa untuk menghitung batas retur ke PBF."
                    />

                    <SettingRow
                        title="Default Batas Retur (hari)"
                        required
                        description={`Berapa hari sebelum kedaluwarsa barang harus sudah diretur, 0 sampai ${maxReturnDays}. Berlaku untuk supplier yang isian Batas Retur-nya dikosongkan.`}
                    >
                        <Input
                            aria-label="Default batas retur dalam hari sebelum kedaluwarsa"
                            type="number"
                            min="0"
                            max={maxReturnDays}
                            required
                            value={data.default_return_days}
                            onChange={(e) =>
                                setData('default_return_days', e.target.value)
                            }
                        />
                        <InputError
                            message={errors.default_return_days}
                            className="mt-2"
                        />
                    </SettingRow>

                    <Divider className="my-10" soft />

                    <SaveBar processing={processing} />
                </form>
            </SettingsShell>
        </>
    );
}
