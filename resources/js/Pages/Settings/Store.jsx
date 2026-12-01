import { Head } from '@inertiajs/react';
import { Divider } from '@/Components/Catalyst/divider';
import { Input } from '@/Components/Catalyst/input';
import { Textarea } from '@/Components/Catalyst/textarea';
import InputError from '@/Components/InputError';
import {
    GroupHeader,
    ImageField,
    SettingRow,
} from '@/Components/Settings/Fields';
import SaveBar from '@/Components/Settings/SaveBar';
import SettingsShell from '@/Components/Settings/SettingsShell';
import useImageForm from '@/Components/Settings/useImageForm';

export default function StoreSettings({ settings, success }) {
    const { data, setData, processing, errors, imageProps, submit } =
        useImageForm({
            fields: {
                name: settings.name ?? '',
                address: settings.address ?? '',
            },
            imageKeys: ['web_logo', 'favicon'],
            settings,
            routeName: 'settings.store.update',
        });

    return (
        <>
            <Head title="Pengaturan Identitas Toko" />

            <SettingsShell success={success}>
                <form onSubmit={submit}>
                    <GroupHeader
                        title="Identitas Toko"
                        description="Nama, alamat, dan tampilan apotek di aplikasi."
                    />

                    <SettingRow
                        title="Nama Toko"
                        required
                        description="Nama apotek seperti yang ingin dibaca pelanggan di nota."
                    >
                        <Input
                            aria-label="Nama toko"
                            name="name"
                            maxLength={100}
                            value={data.name}
                            invalid={Boolean(errors.name)}
                            onChange={(e) => setData('name', e.target.value)}
                        />
                        <InputError message={errors.name} className="mt-2" />
                    </SettingRow>

                    <Divider className="my-10" soft />

                    <SettingRow
                        title="Alamat"
                        required
                        description="Alamat lengkap, boleh ditambah nomor telepon."
                    >
                        <Textarea
                            aria-label="Alamat toko"
                            name="address"
                            rows={3}
                            maxLength={255}
                            value={data.address}
                            invalid={Boolean(errors.address)}
                            onChange={(e) => setData('address', e.target.value)}
                        />
                        <InputError message={errors.address} className="mt-2" />
                    </SettingRow>

                    <Divider className="my-10" soft />

                    <SettingRow
                        title="Logo Aplikasi"
                        description="Opsional. Tampil di samping nama toko di sidebar. Pakai gambar persegi (misalnya 512 × 512 px). PNG, JPG, atau WEBP, maksimal 1 MB."
                    >
                        <ImageField
                            label="Logo aplikasi"
                            accept="image/png,image/jpeg,image/webp"
                            previewClassName="size-20 bg-zinc-50 dark:bg-white/5"
                            {...imageProps('web_logo')}
                        />
                    </SettingRow>

                    <Divider className="my-10" soft />

                    <SettingRow
                        title="Favicon"
                        description="Opsional. Ikon kecil di tab browser. Pakai gambar persegi (32 × 32 px atau lebih). PNG atau ICO, maksimal 512 KB."
                    >
                        <ImageField
                            label="Favicon"
                            accept="image/png,image/x-icon,image/vnd.microsoft.icon,.ico"
                            previewClassName="size-20 bg-zinc-50 dark:bg-white/5"
                            imageClassName="size-8 object-contain"
                            {...imageProps('favicon')}
                        />
                    </SettingRow>

                    <Divider className="my-10" soft />

                    <SaveBar processing={processing} />
                </form>
            </SettingsShell>
        </>
    );
}
