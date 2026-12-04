import RequiredMark from '@/Components/RequiredMark';
import { Subheading } from '@/Components/Catalyst/heading';
import { Divider } from '@/Components/Catalyst/divider';
import { Input } from '@/Components/Catalyst/input';
import { Select } from '@/Components/Catalyst/select';
import { Text } from '@/Components/Catalyst/text';
import { Textarea } from '@/Components/Catalyst/textarea';
import { Button } from '@/Components/Catalyst/button';
import InputError from '@/Components/InputError';

/**
 * Fields shared by the create and edit pages of a drug category.
 */
export default function DrugCategoryForm({
    data,
    setData,
    errors,
    processing,
    onSubmit,
}) {
    return (
        <form method="post" className="mx-auto" onSubmit={onSubmit}>
            <section className="grid gap-x-8 gap-y-6 sm:grid-cols-2">
                <div className="space-y-1">
                    <Subheading>
                        Nama
                        <RequiredMark />
                    </Subheading>
                    <Text>Contoh: Antibiotik, Analgesik, Vitamin.</Text>
                </div>
                <div>
                    <Input
                        aria-label="Nama kategori obat"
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
                    <Subheading>Keterangan</Subheading>
                    <Text>
                        Penjelasan singkat obat apa saja yang masuk kategori
                        ini.
                    </Text>
                </div>
                <div>
                    <Textarea
                        aria-label="Keterangan kategori obat"
                        name="description"
                        rows={3}
                        maxLength={255}
                        value={data.description ?? ''}
                        onChange={(e) => setData('description', e.target.value)}
                    />
                    <InputError message={errors.description} className="mt-2" />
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
                        Angka kecil tampil lebih dulu di pilihan form produk.
                    </Text>
                </div>
                <div>
                    <Input
                        aria-label="Urutan kategori obat"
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
                        <RequiredMark />
                    </Subheading>
                    <Text>
                        Kategori yang nonaktif tidak muncul di form produk.
                        Produk yang sudah memakainya tetap menyimpan kategori
                        tersebut.
                    </Text>
                </div>
                <div>
                    <Select
                        aria-label="Status kategori obat"
                        name="is_active"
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
