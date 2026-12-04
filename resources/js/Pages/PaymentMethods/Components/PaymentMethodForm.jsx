import RequiredMark from '@/Components/RequiredMark';
import { Subheading } from '@/Components/Catalyst/heading';
import { Divider } from '@/Components/Catalyst/divider';
import { Input } from '@/Components/Catalyst/input';
import { Select } from '@/Components/Catalyst/select';
import { Text } from '@/Components/Catalyst/text';
import { Button } from '@/Components/Catalyst/button';
import InputError from '@/Components/InputError';

/**
 * Fields shared by the create and edit pages. There is always exactly one
 * default method: it moves by marking another one as default, so the
 * current default cannot be unmarked here. The default is always active.
 */
export default function PaymentMethodForm({
    data,
    setData,
    errors,
    processing,
    onSubmit,
    wasDefault = false,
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
                        Tercetak di nota, misalnya Tunai, QRIS, atau Transfer
                        BCA. Mengganti nama tidak mengubah transaksi lama.
                    </Text>
                </div>
                <div>
                    <Input
                        aria-label="Nama metode pembayaran"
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
                        Kembalian
                        <RequiredMark />
                    </Subheading>
                    <Text>
                        Pilih &quot;Ada kembalian&quot; untuk uang tunai: kasir
                        mengisi uang yang diterima. Untuk QRIS, transfer, atau
                        kartu, pembayaran selalu sama dengan total.
                    </Text>
                </div>
                <div>
                    <Select
                        aria-label="Kembalian"
                        name="gives_change"
                        value={data.gives_change ? '1' : '0'}
                        onChange={(e) =>
                            setData('gives_change', e.target.value === '1')
                        }
                    >
                        <option value="1">Ada kembalian (uang tunai)</option>
                        <option value="0">Tanpa kembalian (bayar pas)</option>
                    </Select>
                    <InputError
                        message={errors.gives_change}
                        className="mt-2"
                    />
                </div>
            </section>

            <Divider className="my-10" soft />

            <section className="grid gap-x-8 gap-y-6 sm:grid-cols-2">
                <div className="space-y-1">
                    <Subheading>
                        Default
                        {!wasDefault && <RequiredMark />}
                    </Subheading>
                    <Text>
                        {wasDefault
                            ? 'Metode ini terpilih otomatis di kasir. Untuk mengganti, jadikan metode lain sebagai default.'
                            : 'Metode default terpilih otomatis di kasir. Hanya ada satu default: memilih ini menggantikan default yang lama.'}
                    </Text>
                </div>
                <div>
                    <Select
                        aria-label="Default"
                        name="is_default"
                        disabled={wasDefault}
                        value={data.is_default ? '1' : '0'}
                        onChange={(e) => {
                            const isDefault = e.target.value === '1';

                            setData((current) => ({
                                ...current,
                                is_default: isDefault,
                                // The default is always active.
                                is_active: isDefault ? true : current.is_active,
                            }));
                        }}
                    >
                        <option value="1">Ya, jadikan default</option>
                        <option value="0">Bukan default</option>
                    </Select>
                    <InputError message={errors.is_default} className="mt-2" />
                </div>
            </section>

            <Divider className="my-10" soft />

            <section className="grid gap-x-8 gap-y-6 sm:grid-cols-2">
                <div className="space-y-1">
                    <Subheading>
                        Urutan
                        <RequiredMark />
                    </Subheading>
                    <Text>Angka kecil tampil lebih dulu di pilihan kasir.</Text>
                </div>
                <div>
                    <Input
                        aria-label="Urutan metode pembayaran"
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
                        {!data.is_default && <RequiredMark />}
                    </Subheading>
                    <Text>
                        {data.is_default
                            ? 'Metode default selalu aktif.'
                            : 'Metode yang nonaktif tidak muncul di kasir. Transaksi lama tetap tersimpan.'}
                    </Text>
                </div>
                <div>
                    <Select
                        aria-label="Status metode pembayaran"
                        name="is_active"
                        disabled={data.is_default}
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
