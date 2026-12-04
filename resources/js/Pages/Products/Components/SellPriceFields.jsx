import { Button } from '@/Components/Catalyst/button';
import { Select } from '@/Components/Catalyst/select';
import InputError from '@/Components/InputError';
import PriceInput from '@/Pages/Products/Components/PriceInput';
import { formatRupiah } from '@/utils.js';
import { PlusIcon, TrashIcon } from '@heroicons/react/16/solid';

/**
 * The sell prices: the general price (generalField, rendered first) and the
 * special prices as a dynamic list, one row { customer_type_id, price } per
 * customer type that does not sell at the general price. Each type can be
 * picked once; a type without a row uses the general price.
 */
export default function SellPriceFields({
    customerTypes,
    rows,
    onChange,
    errors,
    generalPrice,
    generalField,
    // Where the rows' errors are, e.g. "packages.0.prices" for a package.
    errorPrefix = 'prices',
    title = 'Harga Penjualan',
}) {
    const usedTypeIds = rows.map((row) => Number(row.customer_type_id));
    const unusedTypes = customerTypes.filter(
        (type) => !usedTypeIds.includes(type.id),
    );

    const updateRow = (index, changes) =>
        onChange(
            rows.map((row, i) => (i === index ? { ...row, ...changes } : row)),
        );

    const addRow = () =>
        onChange([...rows, { customer_type_id: unusedTypes[0].id, price: '' }]);

    const removeRow = (index) => onChange(rows.filter((_, i) => i !== index));

    return (
        <div className="mt-5 border-t border-zinc-950/5 pt-5 dark:border-white/5">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p className="text-sm font-medium text-zinc-900 dark:text-zinc-100">
                        {title}
                    </p>
                    <p className="text-sm text-zinc-500 dark:text-zinc-400">
                        Tipe pembeli tanpa harga khusus memakai harga Umum (
                        {formatRupiah(generalPrice || 0)}).
                    </p>
                </div>
                <Button
                    type="button"
                    outline
                    className="cursor-pointer"
                    disabled={unusedTypes.length === 0}
                    onClick={addRow}
                >
                    <PlusIcon />
                    Tambah harga
                </Button>
            </div>

            {generalField && (
                <div className="mt-4 grid gap-x-5 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
                    {generalField}
                </div>
            )}

            {rows.length > 0 && (
                <div className="mt-4 space-y-3">
                    {rows.map((row, index) => {
                        const typeError =
                            errors[`${errorPrefix}.${index}.customer_type_id`];
                        const priceError =
                            errors[`${errorPrefix}.${index}.price`];
                        // The row's own type plus the types no other row uses.
                        const options = customerTypes.filter(
                            (type) =>
                                type.id === Number(row.customer_type_id) ||
                                !usedTypeIds.includes(type.id),
                        );

                        return (
                            <div
                                key={index}
                                className="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] items-start gap-3"
                            >
                                <div className="min-w-0">
                                    <Select
                                        aria-label="Tipe pembeli"
                                        value={row.customer_type_id}
                                        onChange={(e) =>
                                            updateRow(index, {
                                                customer_type_id: Number(
                                                    e.target.value,
                                                ),
                                            })
                                        }
                                        aria-invalid={Boolean(typeError)}
                                    >
                                        {options.map((type) => (
                                            <option
                                                key={type.id}
                                                value={type.id}
                                            >
                                                {type.name}
                                            </option>
                                        ))}
                                    </Select>
                                    <InputError
                                        message={typeError}
                                        className="mt-2"
                                    />
                                </div>
                                <div className="min-w-0">
                                    <PriceInput
                                        aria-label="Harga jual"
                                        required
                                        value={row.price}
                                        onChange={(e) =>
                                            updateRow(index, {
                                                price: e.target.value,
                                            })
                                        }
                                        aria-invalid={Boolean(priceError)}
                                    />
                                    <InputError
                                        message={priceError}
                                        className="mt-2"
                                    />
                                </div>
                                <Button
                                    type="button"
                                    outline
                                    className="size-9 cursor-pointer !p-0 text-red-500"
                                    aria-label="Hapus harga"
                                    title="Hapus harga"
                                    onClick={() => removeRow(index)}
                                >
                                    <TrashIcon className="size-4" />
                                </Button>
                            </div>
                        );
                    })}
                </div>
            )}

            <InputError message={errors[errorPrefix]} className="mt-2" />
        </div>
    );
}
