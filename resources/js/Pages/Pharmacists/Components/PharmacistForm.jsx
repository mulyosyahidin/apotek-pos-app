import RequiredMark from '@/Components/RequiredMark';
import { Subheading } from '@/Components/Catalyst/heading';
import { Divider } from '@/Components/Catalyst/divider';
import { Input } from '@/Components/Catalyst/input';
import { Select } from '@/Components/Catalyst/select';
import { Text } from '@/Components/Catalyst/text';
import { Button } from '@/Components/Catalyst/button';
import InputError from '@/Components/InputError';

function FormSection({ title, required = false, description, children }) {
    return (
        <section className="grid gap-x-8 gap-y-6 sm:grid-cols-2">
            <div className="space-y-1">
                <Subheading>
                    {title}
                    {required && <RequiredMark />}
                </Subheading>
                {description && <Text>{description}</Text>}
            </div>
            <div>{children}</div>
        </section>
    );
}

/**
 * Fields shared by the create and edit pages of a pharmacist.
 * responsibleName is the current responsible pharmacist other than this one.
 */
export default function PharmacistForm({
    data,
    setData,
    errors,
    processing,
    onSubmit,
    responsibleName = null,
}) {
    const setResponsible = (value) => {
        // The responsible pharmacist is always active.
        setData((prev) => ({
            ...prev,
            is_responsible: value,
            is_active: value ? true : prev.is_active,
        }));
    };

    return (
        <form method="post" className="mx-auto" onSubmit={onSubmit}>
            <FormSection title="Nama" required>
                <Input
                    aria-label="Nama apoteker"
                    name="name"
                    maxLength={100}
                    value={data.name}
                    onChange={(e) => setData('name', e.target.value)}
                />
                <InputError message={errors.name} className="mt-2" />
            </FormSection>

            <Divider className="my-10" soft />

            <FormSection
                title="Nomor SIPA"
                required
                description="Surat Izin Praktik Apoteker."
            >
                <Input
                    aria-label="Nomor SIPA"
                    name="license_number"
                    maxLength={64}
                    value={data.license_number}
                    onChange={(e) => setData('license_number', e.target.value)}
                />
                <InputError message={errors.license_number} className="mt-2" />
            </FormSection>

            <Divider className="my-10" soft />

            <FormSection
                title="SIPA Berlaku Sampai"
                description="Kosongkan jika belum diketahui. Daftar apoteker menandai SIPA yang sudah atau hampir habis."
            >
                <Input
                    aria-label="Tanggal berlaku SIPA"
                    name="license_expires_at"
                    type="date"
                    value={data.license_expires_at ?? ''}
                    onChange={(e) =>
                        setData('license_expires_at', e.target.value)
                    }
                />
                <InputError
                    message={errors.license_expires_at}
                    className="mt-2"
                />
            </FormSection>

            <Divider className="my-10" soft />

            <FormSection title="Nomor Telepon">
                <Input
                    aria-label="Nomor telepon apoteker"
                    name="phone_number"
                    type="tel"
                    maxLength={16}
                    value={data.phone_number ?? ''}
                    onChange={(e) => setData('phone_number', e.target.value)}
                />
                <InputError message={errors.phone_number} className="mt-2" />
            </FormSection>

            <Divider className="my-10" soft />

            <FormSection
                title="Peran"
                required
                description={
                    responsibleName
                        ? `Penanggung jawab saat ini: ${responsibleName}. Memilih apoteker ini sebagai penanggung jawab akan menggantikannya.`
                        : 'Apotek hanya punya satu Apoteker Penanggung Jawab.'
                }
            >
                <Select
                    aria-label="Peran apoteker"
                    name="is_responsible"
                    value={data.is_responsible ? '1' : '0'}
                    onChange={(e) => setResponsible(e.target.value === '1')}
                >
                    <option value="0">Apoteker Pendamping</option>
                    <option value="1">Apoteker Penanggung Jawab</option>
                </Select>
                <InputError message={errors.is_responsible} className="mt-2" />
            </FormSection>

            <Divider className="my-10" soft />

            <FormSection
                title="Status"
                required={!data.is_responsible}
                description={
                    data.is_responsible
                        ? 'Apoteker penanggung jawab selalu aktif.'
                        : 'Apoteker yang nonaktif tidak bisa dipilih lagi, tetapi datanya tetap tersimpan.'
                }
            >
                <Select
                    aria-label="Status apoteker"
                    name="is_active"
                    disabled={data.is_responsible}
                    value={data.is_active ? '1' : '0'}
                    onChange={(e) =>
                        setData('is_active', e.target.value === '1')
                    }
                >
                    <option value="1">Aktif</option>
                    <option value="0">Tidak Aktif</option>
                </Select>
                <InputError message={errors.is_active} className="mt-2" />
            </FormSection>

            <Divider className="my-10" soft />

            <div className="flex justify-end gap-4">
                <Button
                    type="submit"
                    className={
                        processing ? 'cursor-not-allowed' : 'cursor-pointer'
                    }
                    disabled={processing}
                >
                    Simpan
                </Button>
            </div>
        </form>
    );
}
