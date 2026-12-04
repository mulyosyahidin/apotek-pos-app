import RequiredMark from '@/Components/RequiredMark';
import { Subheading } from '@/Components/Catalyst/heading';
import { Divider } from '@/Components/Catalyst/divider';
import { Input } from '@/Components/Catalyst/input';
import { Select } from '@/Components/Catalyst/select';
import { Text } from '@/Components/Catalyst/text';
import { Button } from '@/Components/Catalyst/button';
import InputError from '@/Components/InputError';

/**
 * Fields shared by the create and edit pages. The default type ("Umum")
 * cannot be deactivated, so its status select is locked.
 */
export default function CustomerTypeForm({
    data,
    setData,
    errors,
    processing,
    onSubmit,
    isDefault = false,
}) {
    return (
        <form method="post" className="mx-auto" onSubmit={onSubmit}>
            <section className="grid gap-x-8 gap-y-6 sm:grid-cols-2">
                <div className="space-y-1">
                    <Subheading>
                        Nama
                        <RequiredMark />
                    </Subheading>
                    <Text>
                        Mengganti nama tidak mengubah transaksi lama: riwayat
                        tetap memakai nama saat transaksi terjadi.
                    </Text>
                </div>
                <div>
                    <Input
                        aria-label="Nama tipe pembeli"
                        name="name"
                        maxLength={50}
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                    />
                    <InputError message={errors.name} className="mt-2" />
                </div>
            </section>

            <Divider className="my-10" soft />

            <section className="grid gap-x-8 gap-y-6 sm:grid-cols-2">
                <div className="space-y-1">
                    <Subheading>
                        Urutan
                        <RequiredMark />
                    </Subheading>
                    <Text>
                        Angka kecil tampil lebih dulu di pilihan kasir dan form
                        produk.
                    </Text>
                </div>
                <div>
                    <Input
                        aria-label="Urutan tipe pembeli"
                        name="sort_order"
                        type="number"
                        min={0}
                        max={65535}
                        value={data.sort_order}
                        onChange={(e) => setData('sort_order', e.target.value)}
                    />
                    <InputError message={errors.sort_order} className="mt-2" />
                </div>
            </section>

            <Divider className="my-10" soft />

            <section className="grid gap-x-8 gap-y-6 sm:grid-cols-2">
                <div className="space-y-1">
                    <Subheading>
                        Status
                        {!isDefault && <RequiredMark />}
                    </Subheading>
                    <Text>
                        {isDefault
                            ? 'Tipe default selalu aktif, karena harganya menjadi harga dasar tipe lain.'
                            : 'Tipe yang nonaktif tidak muncul di kasir dan form produk. Harga produknya tetap tersimpan.'}
                    </Text>
                </div>
                <div>
                    <Select
                        aria-label="Status tipe pembeli"
                        name="is_active"
                        disabled={isDefault}
                        value={data.is_active ? '1' : '0'}
                        onChange={(e) =>
                            setData('is_active', e.target.value === '1')
                        }
                    >
                        <option value="1">Aktif</option>
                        <option value="0">Tidak Aktif</option>
                    </Select>
                    <InputError message={errors.is_active} className="mt-2" />
                </div>
            </section>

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
