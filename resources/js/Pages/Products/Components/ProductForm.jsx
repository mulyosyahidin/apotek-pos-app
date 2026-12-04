import RequiredMark from '@/Components/RequiredMark';
import { Head } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import BackButton from '@/Components/BackButton';
import { Heading, Subheading } from '@/Components/Catalyst/heading';
import { Select } from '@/Components/Catalyst/select';
import { Input } from '@/Components/Catalyst/input';
import InputError from '@/Components/InputError';
import { Button } from '@/Components/Catalyst/button';
import { Checkbox, CheckboxField } from '@/Components/Catalyst/checkbox';
import { Label } from '@/Components/Catalyst/fieldset';
import ProductGroupSelect from '@/Pages/Products/Components/ProductGroupSelect';
import PriceInput from '@/Pages/Products/Components/PriceInput';
import SupplierSelect from '@/Pages/Products/Components/SupplierSelect';
import SellPriceFields from '@/Pages/Products/Components/SellPriceFields';
import PackageFields from '@/Pages/Products/Components/PackageFields';

// Options of a master data select (unit, drug class, drug category); a
// deactivated one is only listed when it is the product's current value.
function masterDataOptions(options, placeholder) {
    return (
        <>
            <option value="">{placeholder}</option>
            {options.map((option) => (
                <option key={option.id} value={option.id}>
                    {option.name}
                    {option.is_active ? '' : ' (nonaktif)'}
                </option>
            ))}
        </>
    );
}

function ProductSection({ title, children }) {
    return (
        <section className="rounded-xl border border-zinc-950/10 p-4 dark:border-white/10 sm:p-5">
            <Subheading className="mb-4">{title}</Subheading>
            {children}
        </section>
    );
}

function selectOptions(options, placeholder) {
    return (
        <>
            <option value="">{placeholder}</option>
            {Object.entries(options).map(([value, label]) => (
                <option key={value} value={value}>
                    {label}
                </option>
            ))}
        </>
    );
}

export default function ProductForm({
    title,
    product,
    units,
    shelves = [],
    productTypes,
    productStatuses,
    customerTypes,
    drugClasses = [],
    drugCategories = [],
    success,
    form: { data, setData, processing, errors },
    onSubmit,
    productGroupSelectRef,
    supplierSelectRef,
}) {
    const handleChange = (e) => {
        const { name, value } = e.target;

        setData((prevData) => ({
            ...prevData,
            [name]: value,
            // Only drugs have a drug class.
            ...(name === 'type' && value !== 'obat'
                ? { drug_class_id: '', drug_category_id: '' }
                : {}),
        }));
    };

    // A product with several batches keeps batch number, expiry and purchase
    // price per batch (goods receipts); the form shows them read-only.
    const multiBatch = (product?.batches_count ?? 0) > 1;
    const batchLocked = multiBatch
        ? {
              disabled: true,
              hint: 'Produk ini punya beberapa batch; nilainya diatur lewat Penerimaan Barang.',
          }
        : {};

    const field = (
        name,
        label,
        Control = Input,
        { hint, mark = false, ...props } = {},
    ) => (
        <div className="min-w-0">
            <label
                htmlFor={name}
                className="mb-2 block text-sm font-medium text-zinc-900 dark:text-zinc-100"
            >
                {label}
                {mark && <RequiredMark />}
            </label>
            <Control
                id={name}
                name={name}
                value={data[name] ?? ''}
                onChange={handleChange}
                aria-invalid={Boolean(errors[name])}
                aria-describedby={errors[name] ? `${name}-error` : undefined}
                {...props}
            />
            {hint && (
                <p className="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                    {hint}
                </p>
            )}
            <InputError
                id={`${name}-error`}
                message={errors[name]}
                className="mt-2"
            />
        </div>
    );

    const shelfIds = data.shelf_ids ?? [];
    const toggleShelf = (id, checked) =>
        setData(
            'shelf_ids',
            checked
                ? [...shelfIds, id]
                : shelfIds.filter((shelfId) => shelfId !== id),
        );
    const shelfError =
        errors.shelf_ids ??
        Object.entries(errors).find(([key]) =>
            key.startsWith('shelf_ids.'),
        )?.[1];

    return (
        <>
            <Head title={title} />

            <AdminLayout>
                <div className="mx-auto max-w-5xl">
                    <BackButton link={route('products.index')} />

                    <Heading className="mt-5">{title}</Heading>
                    {product?.name && (
                        <p className="mt-1 break-words text-sm text-zinc-600 dark:text-zinc-400">
                            {product.name}
                        </p>
                    )}

                    {success && (
                        <p
                            role="status"
                            className="mt-4 text-sm font-medium text-green-600 dark:text-green-400"
                        >
                            {success}
                        </p>
                    )}

                    <form onSubmit={onSubmit} className="mt-6 space-y-5">
                        <ProductSection title="Informasi Produk">
                            <div className="grid gap-x-5 gap-y-4 sm:grid-cols-2">
                                <div className="sm:col-span-2">
                                    {field('name', 'Nama Barang')}
                                </div>
                                {field('type', 'Jenis', Select, {
                                    mark: true,
                                    children: selectOptions(
                                        productTypes,
                                        'Pilih Jenis',
                                    ),
                                })}
                                {field('status', 'Status Jual', Select, {
                                    mark: true,
                                    children: selectOptions(
                                        productStatuses,
                                        'Pilih Status Jual',
                                    ),
                                })}
                                {data.type === 'obat' && (
                                    <>
                                        {field(
                                            'drug_class_id',
                                            'Golongan Obat',
                                            Select,
                                            {
                                                hint: 'Kosongkan jika belum diketahui.',
                                                children: masterDataOptions(
                                                    drugClasses,
                                                    'Belum ditentukan',
                                                ),
                                            },
                                        )}
                                        {field(
                                            'drug_category_id',
                                            'Kategori Obat',
                                            Select,
                                            {
                                                hint: 'Kosongkan jika belum diketahui.',
                                                children: masterDataOptions(
                                                    drugCategories,
                                                    'Belum ditentukan',
                                                ),
                                            },
                                        )}
                                    </>
                                )}
                            </div>
                        </ProductSection>

                        <ProductSection title="Stok dan Kedaluwarsa">
                            <div className="grid gap-x-5 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
                                {product ? (
                                    <div className="min-w-0">
                                        <label
                                            htmlFor="stock"
                                            className="mb-2 block text-sm font-medium text-zinc-900 dark:text-zinc-100"
                                        >
                                            Stok
                                        </label>
                                        <Input
                                            id="stock"
                                            name="stock"
                                            type="number"
                                            value={data.stock ?? ''}
                                            disabled
                                            readOnly
                                        />
                                        <p className="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                                            Stok hanya berubah lewat penjualan
                                            dan event stok.
                                        </p>
                                    </div>
                                ) : (
                                    field('stock', 'Stok', Input, {
                                        mark: true,
                                        type: 'number',
                                    })
                                )}
                                {field('unit_id', 'Satuan Dasar', Select, {
                                    mark: true,
                                    hint: 'Satuan terkecil yang dijual. Stok dihitung dalam satuan ini.',
                                    children: masterDataOptions(
                                        units,
                                        'Pilih Satuan',
                                    ),
                                })}
                                {field(
                                    'expire_date',
                                    multiBatch
                                        ? 'Kedaluwarsa (batch terjual berikutnya)'
                                        : 'Tanggal Kedaluwarsa',
                                    Input,
                                    { type: 'date', ...batchLocked },
                                )}
                            </div>
                        </ProductSection>

                        <ProductSection title="Kemasan">
                            <PackageFields
                                rows={data.packages}
                                onChange={(rows) => setData('packages', rows)}
                                errors={errors}
                                units={units}
                                baseUnitId={data.unit_id}
                                baseSellPrice={data.general_sell_price}
                                customerTypes={customerTypes}
                            />
                        </ProductSection>

                        <ProductSection title="Lokasi Etalase">
                            {shelves.length === 0 ? (
                                <p className="text-sm text-zinc-500 dark:text-zinc-400">
                                    Belum ada etalase. Admin bisa menambahkannya
                                    di menu Produk → Etalase.
                                </p>
                            ) : (
                                <>
                                    <p className="mb-4 text-xs text-zinc-500 dark:text-zinc-400">
                                        Opsional. Tandai semua etalase tempat
                                        produk ini dipajang, agar kasir mudah
                                        menemukannya.
                                    </p>
                                    <div className="grid gap-x-5 gap-y-3 sm:grid-cols-2 lg:grid-cols-3">
                                        {shelves.map((shelf) => (
                                            <CheckboxField key={shelf.id}>
                                                <Checkbox
                                                    name="shelf_ids"
                                                    value={String(shelf.id)}
                                                    checked={shelfIds.includes(
                                                        shelf.id,
                                                    )}
                                                    onChange={(checked) =>
                                                        toggleShelf(
                                                            shelf.id,
                                                            checked,
                                                        )
                                                    }
                                                />
                                                <Label>
                                                    {shelf.name}
                                                    {shelf.is_active
                                                        ? ''
                                                        : ' (nonaktif)'}
                                                </Label>
                                            </CheckboxField>
                                        ))}
                                    </div>
                                </>
                            )}
                            <InputError message={shelfError} className="mt-2" />
                        </ProductSection>

                        <ProductSection title="Harga">
                            <div className="grid gap-x-5 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
                                {field(
                                    'purchase_price',
                                    multiBatch
                                        ? 'Harga Beli Terakhir'
                                        : 'Harga Beli',
                                    PriceInput,
                                    { ...batchLocked, mark: !multiBatch },
                                )}
                            </div>
                            <SellPriceFields
                                customerTypes={customerTypes}
                                rows={data.prices}
                                onChange={(rows) => setData('prices', rows)}
                                errors={errors}
                                generalPrice={data.general_sell_price}
                                generalField={field(
                                    'general_sell_price',
                                    'Harga Jual Umum',
                                    PriceInput,
                                    { mark: true, required: true },
                                )}
                            />
                        </ProductSection>

                        <ProductSection title="Grup Produk dan Supplier">
                            <div className="grid gap-x-5 gap-y-4 sm:grid-cols-2">
                                <div className="min-w-0">
                                    <label
                                        htmlFor="product_group_id"
                                        className="mb-2 block text-sm font-medium text-zinc-900 dark:text-zinc-100"
                                    >
                                        Grup Produk
                                    </label>
                                    <p className="mb-2 text-xs text-zinc-500 dark:text-zinc-400">
                                        Opsional. Kosongkan jika tidak ada grup
                                        yang benar-benar cocok.
                                    </p>
                                    {product?.product_group?.name && (
                                        <p className="mb-2 break-words rounded-md bg-zinc-100 px-3 py-2 text-sm text-zinc-700 dark:bg-white/5 dark:text-zinc-300">
                                            {product.product_group.name}
                                        </p>
                                    )}
                                    <ProductGroupSelect
                                        key={product?.product_group_id}
                                        ref={productGroupSelectRef}
                                        id="product_group_id"
                                        placeholder={
                                            product?.product_group?.name
                                                ? 'Cari grup produk pengganti'
                                                : 'Cari grup produk'
                                        }
                                        onChange={(id) =>
                                            setData('product_group_id', id)
                                        }
                                    />
                                    <InputError
                                        message={errors.product_group_id}
                                        className="mt-2"
                                    />
                                </div>
                                <div className="min-w-0">
                                    <label
                                        htmlFor="supplier_id"
                                        className="mb-2 block text-sm font-medium text-zinc-900 dark:text-zinc-100"
                                    >
                                        Supplier
                                        {!product && <RequiredMark />}
                                    </label>
                                    {product?.supplier?.name && (
                                        <p className="mb-2 break-words rounded-md bg-zinc-100 px-3 py-2 text-sm text-zinc-700 dark:bg-white/5 dark:text-zinc-300">
                                            {product.supplier.name}
                                        </p>
                                    )}
                                    <SupplierSelect
                                        key={product?.supplier_id}
                                        ref={supplierSelectRef}
                                        id="supplier_id"
                                        placeholder={
                                            product?.supplier?.name
                                                ? 'Cari supplier pengganti'
                                                : 'Cari supplier'
                                        }
                                        onChange={(id) =>
                                            setData('supplier_id', id)
                                        }
                                    />
                                    <InputError
                                        message={errors.supplier_id}
                                        className="mt-2"
                                    />
                                </div>
                            </div>
                        </ProductSection>

                        <ProductSection title="Kode Produk">
                            <div className="grid gap-x-5 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
                                {field(
                                    'batch_number',
                                    multiBatch
                                        ? 'No. Batch Terakhir'
                                        : 'Nomor Batch',
                                    Input,
                                    { ...batchLocked, mark: !multiBatch },
                                )}
                                {field('pbf_number', 'Nomor PBF', Input, {
                                    mark: true,
                                })}
                                {field('barcode_content', 'Barcode')}
                            </div>
                        </ProductSection>

                        <div className="flex justify-end pt-1">
                            <Button type="submit" disabled={processing}>
                                {processing ? 'Menyimpan…' : 'Simpan'}
                            </Button>
                        </div>
                    </form>
                </div>
            </AdminLayout>
        </>
    );
}
